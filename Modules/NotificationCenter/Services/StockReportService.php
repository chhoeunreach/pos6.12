<?php

namespace Modules\NotificationCenter\Services;

use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationLog;
use Modules\NotificationCenter\Entities\NotificationRule;
use Modules\NotificationCenter\Entities\NotificationSetting;
use Modules\NotificationCenter\Entities\StockReportSchedule;

/**
 * Builds the per-branch stock report (purchases, sales, transfers, adjustments,
 * opening/closing stock, low stock) and sends it to the Telegram groups
 * configured in Notification Center for module types
 * `stock_report_daily` / `stock_report_weekly`.
 */
class StockReportService
{
    /** Reasons the current group's messages failed (filled by log(), read by send()). */
    protected array $deliveryErrors = [];

    public const MODULE_DAILY = 'stock_report_daily';

    public const MODULE_WEEKLY = 'stock_report_weekly';

    /** Telegram hard limit is 4096; keep a margin for safety. */
    protected const TEXT_LIMIT = 3900;

    /** Telegram caption limit for documents. */
    protected const CAPTION_LIMIT = 1000;

    public function __construct(
        protected TelegramService $telegram,
        protected PdfService $pdf,
        protected TransactionUtil $transactionUtil
    ) {
    }

    // ------------------------------------------------------------------
    // Settings
    // ------------------------------------------------------------------

    public static function settingDefaults(): array
    {
        return [
            'stock_report_daily_enabled' => '0',
            'stock_report_daily_time' => '07:30',
            'stock_report_weekly_enabled' => '0',
            'stock_report_weekly_day' => '1', // ISO: 1 = Monday ... 7 = Sunday
            'stock_report_weekly_time' => '08:00',
            'stock_report_low_stock_enabled' => '1',
            'stock_report_top_products' => '10',
            'stock_report_location_ids' => '', // comma separated, empty = all active
            'stock_report_skip_empty' => '1',
        ];
    }

    public static function settings(): array
    {
        $out = [];
        foreach (static::settingDefaults() as $key => $default) {
            $out[$key] = NotificationSetting::getValue($key, $default);
        }

        return $out;
    }

    public static function moduleFor(string $period): string
    {
        return $period === 'weekly' ? self::MODULE_WEEKLY : self::MODULE_DAILY;
    }

    /**
     * Resolve the date range covered by a report.
     * daily  : the given date (default yesterday)
     * weekly : the 7 days ending on the given date (default yesterday)
     */
    public static function resolveRange(string $period, ?string $date = null): array
    {
        $date = trim((string) $date);
        if ($date === '' || $date === 'yesterday') {
            $end = Carbon::yesterday();
        } elseif ($date === 'today') {
            $end = Carbon::today();
        } else {
            $end = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        }

        $start = $period === 'weekly' ? $end->copy()->subDays(6) : $end->copy();

        return [$start, $end];
    }

    // ------------------------------------------------------------------
    // Scheduler
    // ------------------------------------------------------------------

    /**
     * Called every minute by the scheduler. Sends the daily / weekly report
     * once per day when its configured time has passed.
     *
     * @return array<string, string> period => status text
     */
    public function runScheduled(?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $settings = static::settings();
        $today = $now->toDateString();
        $status = [];

        if ($settings['stock_report_daily_enabled'] === '1'
            && $this->timeReached($now, $settings['stock_report_daily_time'])
        ) {
            $status['daily'] = $this->runOncePerDay('daily', $today);
        }

        if ($settings['stock_report_weekly_enabled'] === '1'
            && (int) $now->dayOfWeekIso === (int) $settings['stock_report_weekly_day']
            && $this->timeReached($now, $settings['stock_report_weekly_time'])
        ) {
            $status['weekly'] = $this->runOncePerDay('weekly', $today);
        }

        try {
            $ruleStatus = $this->runRuleSchedules($now);
            if ($ruleStatus) {
                $status['rules'] = $ruleStatus;
            }
        } catch (\Throwable $e) {
            Log::error('StockReport rule schedules failed: '.$e->getMessage());
        }

        try {
            $customStatus = $this->runCustomSchedules($now);
            if ($customStatus) {
                $status['schedules'] = $customStatus;
            }
        } catch (\Throwable $e) {
            Log::error('StockReport custom schedules failed: '.$e->getMessage());
        }

        return array_filter($status);
    }

    /**
     * Phase 5a: stock-report rules with their own time, for businesses that send the report with Rules.
     * Each rule is claimed for the day with an atomic update before sending (never twice a day);
     * when nothing could be sent the claim is released so a later tick retries (max 3 a day).
     */
    public function runRuleSchedules(?Carbon $now = null): ?string
    {
        $now = $now ?: Carbon::now();
        $today = $now->toDateString();
        $settings = static::settings();
        $routing = app(RoutingService::class);
        $lines = [];

        foreach (['daily', 'weekly'] as $period) {
            $eventKey = static::moduleFor($period);
            $businesses = $routing->rulesBusinesses($eventKey);
            if (! $businesses) {
                continue;
            }

            $rules = NotificationRule::query()->whereIn('business_id', $businesses)->active()->forEvent($eventKey)
                ->whereNotNull('schedule_time')
                ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<>', $today))
                ->orderBy('id')->get();

            foreach ($rules as $rule) {
                if ($period === 'weekly'
                    && (int) $now->dayOfWeekIso !== (int) ($rule->schedule_weekday ?: $settings['stock_report_weekly_day'])) {
                    continue;
                }
                if (! $this->timeReached($now, $rule->schedule_time)) {
                    continue;
                }

                [$attemptDay, $attempts] = array_pad(explode('|', (string) $rule->schedule_attempts), 2, 0);
                $attempts = $attemptDay === $today ? (int) $attempts : 0;
                if ($attempts >= self::MAX_DAILY_ATTEMPTS) {
                    continue;
                }

                $claimed = NotificationRule::where('id', $rule->id)
                    ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<>', $today))
                    ->where(fn ($q) => $rule->schedule_attempts === null
                        ? $q->whereNull('schedule_attempts')
                        : $q->where('schedule_attempts', $rule->schedule_attempts))
                    ->update(['last_sent_on' => $today, 'schedule_attempts' => $today.'|'.($attempts + 1)]);
                if ($claimed !== 1) {
                    continue; // another tick took it
                }

                try {
                    $targets = app(RuleService::class)->reportTargets($eventKey, (int) $rule->business_id, (int) $rule->id);
                    $result = $this->send($period, [
                        'business_id' => (int) $rule->business_id,
                        'targets' => $targets,
                        'date' => $now->copy()->subDay()->toDateString(), // same clock as the claim
                    ]);
                } catch (\Throwable $e) {
                    $result = ['sent' => 0, 'failed' => 1, 'errors' => [$e->getMessage()]];
                    Log::error("StockReport rule #{$rule->id} failed: ".$e->getMessage());
                }

                if (($result['sent'] ?? 0) === 0 && ($result['failed'] ?? 0) > 0) {
                    NotificationRule::where('id', $rule->id)->update(['last_sent_on' => null]); // retry later
                }
                $lines[] = "rule#{$rule->id} ".$this->summarize($result);
            }
        }

        return $lines ? implode('; ', $lines) : null;
    }

    /**
     * Per-location / per-Telegram-group schedules configured in Notification Center > Settings.
     */
    public function runCustomSchedules(?Carbon $now = null): ?string
    {
        $now = $now ?: Carbon::now();
        $today = $now->toDateString();
        $settings = static::settings();
        $lines = [];

        $schedules = StockReportSchedule::query()
            ->active()
            ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<>', $today))
            ->orderBy('id')
            ->get();

        foreach ($schedules as $schedule) {
            $period = $schedule->period === 'weekly' ? 'weekly' : 'daily';
            if ($period === 'weekly'
                && (int) $now->dayOfWeekIso !== (int) ($schedule->schedule_weekday ?: $settings['stock_report_weekly_day'])) {
                continue;
            }
            if (! $this->timeReached($now, $schedule->schedule_time)) {
                continue;
            }

            [$attemptDay, $attempts] = array_pad(explode('|', (string) $schedule->schedule_attempts), 2, 0);
            $attempts = $attemptDay === $today ? (int) $attempts : 0;
            if ($attempts >= self::MAX_DAILY_ATTEMPTS) {
                continue;
            }

            $claimed = StockReportSchedule::where('id', $schedule->id)
                ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<>', $today))
                ->where(fn ($q) => $schedule->schedule_attempts === null
                    ? $q->whereNull('schedule_attempts')
                    : $q->where('schedule_attempts', $schedule->schedule_attempts))
                ->update(['last_sent_on' => $today, 'schedule_attempts' => $today.'|'.($attempts + 1)]);
            if ($claimed !== 1) {
                continue;
            }

            try {
                $result = $this->send($period, [
                    'business_id' => $schedule->business_id,
                    'targets' => [$schedule->toTarget()],
                    'date' => $now->copy()->subDay()->toDateString(),
                ]);
            } catch (\Throwable $e) {
                $result = ['sent' => 0, 'failed' => 1, 'errors' => [$e->getMessage()]];
                Log::error("StockReport schedule #{$schedule->id} failed: ".$e->getMessage());
            }

            if (($result['sent'] ?? 0) === 0 && ($result['failed'] ?? 0) > 0) {
                StockReportSchedule::where('id', $schedule->id)->update(['last_sent_on' => null]);
            }
            $lines[] = "schedule#{$schedule->id} ".$this->summarize($result);
        }

        return $lines ? implode('; ', $lines) : null;
    }

    /** Max scheduled attempts per day when nothing could be sent (e.g. DB / network down). */
    protected const MAX_DAILY_ATTEMPTS = 3;

    /**
     * Send once per day. "last_run" is written before sending so a slow run is
     * never duplicated by the next minute's scheduler tick; when nothing at all
     * was sent it is cleared again so the next tick retries (max 3 times/day).
     */
    protected function runOncePerDay(string $period, string $today): ?string
    {
        $lastKey = "stock_report_{$period}_last_run";
        $attemptKey = "stock_report_{$period}_attempts";

        if (NotificationSetting::getValue($lastKey) === $today) {
            return null;
        }

        [$attemptDay, $attempts] = array_pad(explode('|', (string) NotificationSetting::getValue($attemptKey, '')), 2, 0);
        $attempts = $attemptDay === $today ? (int) $attempts : 0;
        if ($attempts >= self::MAX_DAILY_ATTEMPTS) {
            return null;
        }
        NotificationSetting::setValue($attemptKey, $today.'|'.($attempts + 1));
        NotificationSetting::setValue($lastKey, $today);

        try {
            $result = $this->send($period, ['scheduled' => true]);
        } catch (\Throwable $e) {
            $result = ['groups' => 0, 'sent' => 0, 'failed' => 1, 'errors' => [$e->getMessage()]];
            Log::error("StockReport scheduled $period failed: ".$e->getMessage());
        }

        if (($result['sent'] ?? 0) === 0 && ($result['failed'] ?? 0) > 0) {
            NotificationSetting::setValue($lastKey, ''); // retry on a later tick
        }

        return $this->summarize($result);
    }

    protected function timeReached(Carbon $now, ?string $hhmm): bool
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) $hhmm), $m)) {
            return false;
        }

        return $now->gte($now->copy()->setTime((int) $m[1], (int) $m[2]));
    }

    protected function summarize(array $result): string
    {
        return sprintf('groups=%d sent=%d failed=%d', $result['groups'] ?? 0, $result['sent'] ?? 0, $result['failed'] ?? 0);
    }

    // ------------------------------------------------------------------
    // Sending
    // ------------------------------------------------------------------

    /**
     * Build and send the report to every active group of the module type.
     *
     * Group with no location  => full report (all branches + PDF).
     * Group with a location   => that branch only.
     *
     * @param  array  $options  date, chat_id (override: send full report to this chat only), dry_run
     */
    public function send(string $period, array $options = []): array
    {
        $period = $period === 'weekly' ? 'weekly' : 'daily';
        $moduleType = static::moduleFor($period);
        [$start, $end] = static::resolveRange($period, $options['date'] ?? null);

        if (isset($options['targets'])) {
            // Per-rule schedule: the targets of one rule, already resolved (no Groups, no compare).
            $groups = collect($options['targets']);
        } elseif (! empty($options['chat_id'])) {
            $groups = collect([(object) [
                'id' => null,
                'chat_id' => $options['chat_id'],
                'business_id' => $options['business_id'] ?? null,
                'location_id' => null,
                'send_text' => true,
                'send_pdf' => true,
            ]]);
        } else {
            $scope = ! empty($options['business_id']) ? (int) $options['business_id'] : null;
            $groups = NotificationGroup::active()->forModule($moduleType)
                ->when($scope, fn ($q) => $q->where(fn ($w) => $w->where('business_id', $scope)->orWhereNull('business_id')))
                ->get();

            // Phase 3: record where the rules would send this report (nothing is sent; never throws).
            if (empty($options['dry_run'])) {
                try {
                    app(ShadowCompareService::class)->compareStockReport(
                        $moduleType, $groups, $period.' '.$start->toDateString().' – '.$end->toDateString(), $options['business_id'] ?? null
                    );
                } catch (\Throwable $e) {
                    try {
                        Log::warning('StockReport shadow compare skipped: '.$e->getMessage());
                    } catch (\Throwable $ignored) {
                    }
                }
            }

            // Phase 4: businesses that switched this report to Rules get the rule targets instead
            // of their Groups. Any error keeps the Groups so the report is never lost.
            try {
                $groups = $this->applyRulesRouting($moduleType, $groups, $options);
            } catch (\Throwable $e) {
                try {
                    Log::error('StockReport rules routing failed, using Groups: '.$e->getMessage());
                } catch (\Throwable $ignored) {
                }
            }
        }

        $result = ['period' => $period, 'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'groups' => $groups->count(), 'sent' => 0, 'failed' => 0, 'errors' => [], 'messages' => []];

        if ($groups->isEmpty()) {
            Log::warning('StockReport: no active Notification Center groups', ['module_type' => $moduleType]);
            $result['errors'][] = 'No active groups for '.$moduleType;

            return $result;
        }

        // Build once per business and reuse for all groups of that business.
        $reports = [];
        $pdfs = [];

        foreach ($groups as $group) {
            $businessId = (int) ($group->business_id ?: ($options['business_id'] ?? 1));

            try {
                if (! isset($reports[$businessId])) {
                    $reports[$businessId] = $this->build($businessId, $period, $start, $end);
                }
                $report = $reports[$businessId];

                $locationId = $group->location_id ? (int) $group->location_id : null;
                $message = $this->buildMessage($report, $locationId);

                $pdfPath = null;
                if ($group->send_pdf) {
                    $pdfKey = $businessId.'-'.($locationId ?: 'all');
                    if (! array_key_exists($pdfKey, $pdfs)) {
                        $pdfs[$pdfKey] = empty($options['dry_run']) || ! empty($options['with_pdf'])
                            ? $this->buildPdf($report, $locationId)
                            : null;
                    }
                    $pdfPath = $pdfs[$pdfKey];
                }

                if (! empty($options['dry_run'])) {
                    $result['messages'][] = ['chat_id' => $group->chat_id, 'text' => $message, 'pdf' => $pdfPath];

                    continue;
                }

                $this->deliveryErrors = [];
                $ok = $this->deliver($group, $moduleType, $report, $locationId, $message, $pdfPath);
                $ok ? $result['sent']++ : $result['failed']++;
                // Say why it failed (the same text is in Logs), not only how many failed.
                foreach (array_unique($this->deliveryErrors) as $why) {
                    $result['errors'][] = ($group->name ?? ('#'.($group->id ?? '?'))).': '.$why;
                }
            } catch (\Throwable $e) {
                $result['failed']++;
                $result['errors'][] = $e->getMessage();
                Log::error('StockReport send failed', [
                    'group_id' => $group->id ?? null,
                    'chat_id' => $group->chat_id ?? null,
                    'error' => $e->getMessage(),
                    'trace' => Str::limit($e->getTraceAsString(), 2000),
                ]);
            }
        }

        return $result;
    }

    /**
     * Replace the Groups of businesses switched to Rules with their rule targets.
     */
    protected function applyRulesRouting(string $moduleType, $groups, array $options)
    {
        $routing = app(RoutingService::class);
        $switched = $routing->rulesBusinesses($moduleType);
        if (! empty($options['business_id'])) {
            $switched = array_values(array_intersect($switched, [(int) $options['business_id']]));
        }
        if (! $switched) {
            return $groups;
        }
        $default = (int) ($options['business_id'] ?? 1);
        $kept = $groups->reject(fn ($g) => in_array((int) ($g->business_id ?: $default), $switched, true));

        $ruleTargets = collect();
        foreach ($switched as $businessId) {
            // Settings-time scheduler: rules with their own time are sent by runRuleSchedules().
            // Send now / CLI: every active rule.
            $scheduled = ! empty($options['scheduled']);
            $targets = app(RuleService::class)->reportTargets($moduleType, $businessId, null, ! $scheduled);
            if ($scheduled && empty($options['dry_run'])) {
                // #1: rules sent now count as sent today, so giving one its own time later today
                // does not send the same report again.
                NotificationRule::forBusiness($businessId)->active()->forEvent($moduleType)->whereNull('schedule_time')
                    ->update(['last_sent_on' => now()->toDateString()]);
            }
            foreach ($targets as $t) {
                $ruleTargets->push($t);
            }
        }

        return $kept->values()->concat($ruleTargets);
    }

    /**
     * Send text (split into chunks if needed) then the PDF. Each Telegram call
     * is logged as its own NotificationLog row so "Retry" in Logs works.
     */
    protected function deliver(object $group, string $moduleType, array $report, ?int $locationId, string $message, ?string $pdfPath): bool
    {
        $refNo = $this->referenceNo($report, $locationId);
        $allOk = true;
        $thread = ! empty($group->message_thread_id) ? (int) $group->message_thread_id : null;
        $telegram = $this->telegram->forBot(! empty($group->bot_id) ? (int) $group->bot_id : null, (int) ($group->business_id ?? 0));

        if ($group->send_text) {
            foreach ($this->splitMessage($message) as $chunk) {
                $res = $telegram->sendText($group->chat_id, $chunk, $thread);
                $this->log($group, $moduleType, $refNo, $chunk, null, $res);
                $allOk = $allOk && ! empty($res['success']);
            }
        }

        if ($group->send_pdf && (! $pdfPath || ! file_exists($pdfPath))) {
            // Make a missing PDF visible in Logs instead of silently skipping it.
            $this->log($group, $moduleType, $refNo, 'PDF generation failed', null,
                ['success' => false, 'status' => 'failed', 'error' => 'PDF could not be generated (check wkhtmltopdf / storage/logs)']);
            $allOk = false;
        }

        if ($group->send_pdf && $pdfPath && file_exists($pdfPath)) {
            $caption = $group->send_text
                ? '📎 '.e($refNo)
                : Str::limit(strip_tags($message), self::CAPTION_LIMIT, '…');
            $res = $telegram->sendDocument($group->chat_id, $pdfPath, $caption, $this->safeFilename($refNo).'.pdf', $thread);
            $this->log($group, $moduleType, $refNo, $caption, $pdfPath, $res);
            $allOk = $allOk && ! empty($res['success']);
        } elseif (! $group->send_text) {
            // PDF requested but could not be produced: fall back to text so nothing is lost.
            foreach ($this->splitMessage($message) as $chunk) {
                $res = $telegram->sendText($group->chat_id, $chunk, $thread);
                $this->log($group, $moduleType, $refNo, $chunk, null, $res);
                $allOk = $allOk && ! empty($res['success']);
            }
        }

        return $allOk;
    }

    protected function log(object $group, string $moduleType, string $refNo, string $message, ?string $pdfPath, array $res): void
    {
        if (empty($res['success'])) {
            $this->deliveryErrors[] = trim((string) ($res['error'] ?? '')) ?: 'Telegram did not accept the message';
        }
        try {
            NotificationLog::create([
                'module_type' => $moduleType,
                'reference_type' => 'stock_report',
                'reference_id' => null,
                'reference_no' => $refNo,
                'group_id' => $group->id,
                'destination_id' => $group->destination_id ?? null,
                'bot_id' => ! empty($group->bot_id) ? (int) $group->bot_id : null,
                'message_thread_id' => ! empty($group->message_thread_id) ? (int) $group->message_thread_id : null,
                'business_id' => $group->business_id ?? null,
                'message' => $message,
                'pdf_path' => $pdfPath,
                'status' => ! empty($res['success']) ? 'sent' : 'failed',
                'response' => json_encode($res, JSON_UNESCAPED_UNICODE),
                'attempts' => 1,
                'sent_at' => ! empty($res['success']) ? now() : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('StockReport: could not write notification log: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    /**
     * Collect all figures for every branch of a business.
     */
    public function build(int $businessId, string $period, Carbon $start, Carbon $end): array
    {
        $settings = static::settings();
        $from = $start->copy()->startOfDay()->toDateTimeString();
        $to = $end->copy()->endOfDay()->toDateTimeString();

        $locationQuery = DB::table('business_locations')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->where('is_active', 1)
            ->orderBy('id');

        $onlyIds = array_filter(array_map('intval', explode(',', (string) $settings['stock_report_location_ids'])));
        if (! empty($onlyIds)) {
            $locationQuery->whereIn('id', $onlyIds);
        }
        $locations = $locationQuery->pluck('name', 'id')->toArray();
        $locationIds = array_keys($locations);

        $purchase = $this->transactionTotals($businessId, 'purchase', ['received'], $from, $to);
        $purchaseQty = $this->purchaseLineQty($businessId, 'purchase', ['received'], $from, $to);
        $sell = $this->transactionTotals($businessId, 'sell', ['final'], $from, $to);
        $sellQty = $this->sellLineQty($businessId, 'sell', ['final'], $from, $to);
        $sellReturn = $this->transactionTotals($businessId, 'sell_return', ['final'], $from, $to);
        $transferIn = $this->purchaseLineQty($businessId, 'purchase_transfer', ['received'], $from, $to);
        $transferOut = $this->sellLineQty($businessId, 'sell_transfer', ['final'], $from, $to);
        $adjust = $this->transactionTotals($businessId, 'stock_adjustment', null, $from, $to);
        $adjustQty = $this->adjustmentQty($businessId, $from, $to);
        $closing = $this->stockAt($businessId, $end->toDateString());
        $opening = $this->stockAt($businessId, $start->copy()->subDay()->toDateString());
        $lowStock = $settings['stock_report_low_stock_enabled'] === '1'
            ? $this->lowStock($businessId, $locationIds)
            : [];

        // Previous period, for comparison in the weekly report.
        $prevSell = [];
        if ($period === 'weekly') {
            $prevFrom = $start->copy()->subDays(7)->startOfDay()->toDateTimeString();
            $prevTo = $start->copy()->subDay()->endOfDay()->toDateTimeString();
            $prevSell = $this->transactionTotals($businessId, 'sell', ['final'], $prevFrom, $prevTo);
        }

        $branches = [];
        foreach ($locations as $id => $name) {
            $profit = 0.0;
            if (($sell[$id]['count'] ?? 0) > 0) {
                $profit = (float) $this->transactionUtil->getGrossProfit($businessId, $start->toDateString(), $end->toDateString(), $id);
            }

            $row = [
                'id' => $id,
                'name' => $name,
                'purchase_count' => (int) ($purchase[$id]['count'] ?? 0),
                'purchase_total' => (float) ($purchase[$id]['total'] ?? 0),
                'purchase_qty' => (float) ($purchaseQty[$id] ?? 0),
                'sell_count' => (int) ($sell[$id]['count'] ?? 0),
                'sell_total' => (float) ($sell[$id]['total'] ?? 0),
                'sell_qty' => (float) ($sellQty[$id] ?? 0),
                'sell_return_total' => (float) ($sellReturn[$id]['total'] ?? 0),
                'gross_profit' => $profit,
                'transfer_in_qty' => (float) ($transferIn[$id] ?? 0),
                'transfer_out_qty' => (float) ($transferOut[$id] ?? 0),
                'adjust_count' => (int) ($adjust[$id]['count'] ?? 0),
                'adjust_total' => (float) ($adjust[$id]['total'] ?? 0),
                'adjust_qty' => (float) ($adjustQty[$id] ?? 0),
                'opening_qty' => (float) ($opening[$id]['qty'] ?? 0),
                'opening_value' => (float) ($opening[$id]['value'] ?? 0),
                'closing_qty' => (float) ($closing[$id]['qty'] ?? 0),
                'closing_value' => (float) ($closing[$id]['value'] ?? 0),
                'low_stock' => $lowStock[$id] ?? [],
                'prev_sell_total' => (float) ($prevSell[$id]['total'] ?? 0),
            ];

            $hasActivity = $row['purchase_count'] || $row['sell_count'] || $row['transfer_in_qty']
                || $row['transfer_out_qty'] || $row['adjust_count'] || abs($row['closing_qty']) > 0.0001;

            if ($settings['stock_report_skip_empty'] === '1' && ! $hasActivity) {
                continue;
            }

            $branches[$id] = $row;
        }

        $sumKeys = ['purchase_count', 'purchase_total', 'purchase_qty', 'sell_count', 'sell_total', 'sell_qty',
            'sell_return_total', 'gross_profit', 'transfer_in_qty', 'transfer_out_qty', 'adjust_count',
            'adjust_total', 'adjust_qty', 'opening_qty', 'opening_value', 'closing_qty', 'closing_value', 'prev_sell_total'];
        $totals = array_fill_keys($sumKeys, 0);
        $totals['low_stock_count'] = 0;
        foreach ($branches as $b) {
            foreach ($sumKeys as $k) {
                $totals[$k] += $b[$k];
            }
            $totals['low_stock_count'] += count($b['low_stock']);
        }

        $topLimit = max(0, (int) $settings['stock_report_top_products']);

        return [
            'business_id' => $businessId,
            'business_name' => (string) DB::table('business')->where('id', $businessId)->value('name'),
            'currency' => $this->currencySymbol($businessId),
            'period' => $period,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'generated_at' => Carbon::now()->format('d/m/Y H:i'),
            'branches' => $branches,
            'totals' => $totals,
            'top_products' => $topLimit > 0 ? $this->topProducts($businessId, $from, $to, $topLimit) : [],
            'adjustments' => $this->adjustmentList($businessId, $from, $to, array_keys($branches)),
        ];
    }

    /** @return array<int, array{count:int,total:float}> keyed by location_id */
    protected function transactionTotals(int $businessId, string $type, ?array $statuses, string $from, string $to): array
    {
        $q = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', $type)
            ->whereBetween('transaction_date', [$from, $to]);
        if ($statuses) {
            $q->whereIn('status', $statuses);
        }

        return $q->groupBy('location_id')
            ->select('location_id', DB::raw('COUNT(*) as cnt'), DB::raw('COALESCE(SUM(final_total),0) as total'))
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->location_id => ['count' => (int) $r->cnt, 'total' => (float) $r->total]])
            ->toArray();
    }

    protected function purchaseLineQty(int $businessId, string $type, array $statuses, string $from, string $to): array
    {
        return DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', $type)
            ->whereIn('t.status', $statuses)
            ->whereBetween('t.transaction_date', [$from, $to])
            ->groupBy('t.location_id')
            ->select('t.location_id', DB::raw('COALESCE(SUM(pl.quantity),0) as qty'))
            ->pluck('qty', 'location_id')
            ->toArray();
    }

    protected function sellLineQty(int $businessId, string $type, array $statuses, string $from, string $to): array
    {
        return DB::table('transaction_sell_lines as sl')
            ->join('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', $type)
            ->whereIn('t.status', $statuses)
            ->whereNull('sl.parent_sell_line_id')
            ->whereBetween('t.transaction_date', [$from, $to])
            ->groupBy('t.location_id')
            ->select('t.location_id', DB::raw('COALESCE(SUM(sl.quantity),0) as qty'))
            ->pluck('qty', 'location_id')
            ->toArray();
    }

    protected function adjustmentQty(int $businessId, string $from, string $to): array
    {
        return DB::table('stock_adjustment_lines as al')
            ->join('transactions as t', 't.id', '=', 'al.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'stock_adjustment')
            ->whereBetween('t.transaction_date', [$from, $to])
            ->groupBy('t.location_id')
            ->select('t.location_id', DB::raw('COALESCE(SUM(al.quantity),0) as qty'))
            ->pluck('qty', 'location_id')
            ->toArray();
    }

    /**
     * Stock quantity and value per location at the end of $date.
     *
     * Starts from the live stock (variation_location_details, the same figure the
     * POS shows) and rolls back every stock movement dated after $date. Value is
     * quantity × the variation's default purchase price (inc. tax).
     *
     * (TransactionUtil::getOpeningClosingStock was not used: its FIFO mapping does
     * not match the live stock for several branches in this database.)
     *
     * @return array<int, array{qty: float, value: float}>
     */
    protected function stockAt(int $businessId, string $date): array
    {
        $after = $date.' 23:59:59';

        // Net movement (+ in / - out) per location & variation after the date.
        $in = DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)
            ->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'])
            ->where('t.status', 'received')
            ->where('t.transaction_date', '>', $after)
            ->select('t.location_id', 'pl.variation_id', DB::raw('pl.quantity as qty'));

        $out = DB::table('transaction_sell_lines as sl')
            ->join('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->where('t.business_id', $businessId)
            ->whereIn('t.type', ['sell', 'sell_transfer', 'production_sell'])
            ->where('t.status', 'final')
            ->where('t.transaction_date', '>', $after)
            ->select('t.location_id', 'sl.variation_id', DB::raw('-sl.quantity as qty'));

        $adjust = DB::table('stock_adjustment_lines as al')
            ->join('transactions as t', 't.id', '=', 'al.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'stock_adjustment')
            ->where('t.transaction_date', '>', $after)
            ->select('t.location_id', 'al.variation_id', DB::raw('-al.quantity as qty'));

        // Sell return: quantities live on the parent sale's lines.
        $sellReturn = DB::table('transactions as r')
            ->join('transaction_sell_lines as sl', 'sl.transaction_id', '=', 'r.return_parent_id')
            ->where('r.business_id', $businessId)
            ->where('r.type', 'sell_return')
            ->where('r.status', 'final')
            ->where('r.transaction_date', '>', $after)
            ->select('r.location_id', 'sl.variation_id', DB::raw('sl.quantity_returned as qty'));

        // Purchase return: on the parent purchase's lines, or on its own lines.
        $purchaseReturn = DB::table('transactions as r')
            ->join('purchase_lines as pl', function ($j) {
                $j->on('pl.transaction_id', '=', 'r.return_parent_id')
                    ->orOn('pl.transaction_id', '=', 'r.id');
            })
            ->where('r.business_id', $businessId)
            ->where('r.type', 'purchase_return')
            ->where('r.transaction_date', '>', $after)
            ->select('r.location_id', 'pl.variation_id', DB::raw('-pl.quantity_returned as qty'));

        $movements = $in->unionAll($out)->unionAll($adjust)->unionAll($sellReturn)->unionAll($purchaseReturn);

        $net = DB::query()->fromSub($movements, 'm')
            ->groupBy('m.location_id', 'm.variation_id')
            ->select('m.location_id', 'm.variation_id', DB::raw('SUM(m.qty) as qty'));

        // Live stock per location & variation.
        $live = DB::table('variation_location_details as vld')
            ->join('products as p', 'p.id', '=', 'vld.product_id')
            ->where('p.business_id', $businessId)
            ->where('p.enable_stock', 1)
            ->select('vld.location_id', 'vld.variation_id', 'vld.qty_available as qty');

        // Union live (+) with movements after the date (-), so variations that only
        // moved after the date are still rolled back correctly.
        $rollback = DB::query()->fromSub($net, 'n')->select('n.location_id', 'n.variation_id', DB::raw('-n.qty as qty'));
        $combined = $live->unionAll($rollback);

        return DB::query()->fromSub($combined, 'c')
            ->join('variations as v', 'v.id', '=', 'c.variation_id')
            ->join('products as sp', 'sp.id', '=', 'v.product_id')
            ->where('sp.enable_stock', 1)
            ->groupBy('c.location_id')
            ->select(
                'c.location_id',
                DB::raw('COALESCE(SUM(c.qty),0) as qty'),
                DB::raw('COALESCE(SUM(c.qty * COALESCE(v.dpp_inc_tax,0)),0) as value')
            )
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->location_id => ['qty' => (float) $r->qty, 'value' => (float) $r->value]])
            ->toArray();
    }

    /**
     * Products at or below their alert quantity (current stock).
     *
     * @return array<int, array<int, array{name:string, sku:string, qty:float, alert:float}>>
     */
    protected function lowStock(int $businessId, array $locationIds): array
    {
        if (empty($locationIds)) {
            return [];
        }

        $rows = DB::table('variation_location_details as vld')
            ->join('products as p', 'p.id', '=', 'vld.product_id')
            ->join('variations as v', 'v.id', '=', 'vld.variation_id')
            ->where('p.business_id', $businessId)
            ->where('p.enable_stock', 1)
            ->where('p.is_inactive', 0)
            ->whereNotNull('p.alert_quantity')
            ->where('p.alert_quantity', '>', 0)
            ->whereNull('v.deleted_at')
            ->whereIn('vld.location_id', $locationIds)
            ->whereRaw('vld.qty_available <= p.alert_quantity')
            ->orderBy('vld.qty_available')
            ->select(
                'vld.location_id',
                DB::raw("CONCAT(p.name, IF(p.type = 'variable', CONCAT(' - ', v.name), '')) as name"),
                'v.sub_sku as sku',
                'vld.qty_available as qty',
                'p.alert_quantity as alert'
            )
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->location_id][] = [
                'name' => (string) $r->name,
                'sku' => (string) $r->sku,
                'qty' => (float) $r->qty,
                'alert' => (float) $r->alert,
            ];
        }

        return $out;
    }

    protected function topProducts(int $businessId, string $from, string $to, int $limit): array
    {
        return DB::table('transaction_sell_lines as sl')
            ->join('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->join('products as p', 'p.id', '=', 'sl.product_id')
            ->join('variations as v', 'v.id', '=', 'sl.variation_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'sell')
            ->where('t.status', 'final')
            ->whereNull('sl.parent_sell_line_id')
            ->whereBetween('t.transaction_date', [$from, $to])
            ->groupBy('sl.variation_id', 'p.name', 'p.type', 'v.name', 'v.sub_sku')
            ->select(
                DB::raw("CONCAT(p.name, IF(p.type = 'variable', CONCAT(' - ', v.name), '')) as name"),
                'v.sub_sku as sku',
                // Gross, like the branch "sold" figure; returns are reported separately.
                DB::raw('SUM(sl.quantity) as qty'),
                DB::raw('SUM(sl.quantity * sl.unit_price_inc_tax) as amount')
            )
            ->orderByDesc('qty')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['name' => (string) $r->name, 'sku' => (string) $r->sku, 'qty' => (float) $r->qty, 'amount' => (float) $r->amount])
            ->toArray();
    }

    protected function adjustmentList(int $businessId, string $from, string $to, array $locationIds): array
    {
        if (empty($locationIds)) {
            return [];
        }

        return DB::table('transactions as t')
            ->leftJoin('users as u', 'u.id', '=', 't.created_by')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'stock_adjustment')
            ->whereIn('t.location_id', $locationIds)
            ->whereBetween('t.transaction_date', [$from, $to])
            ->orderBy('t.transaction_date')
            ->limit(100)
            ->select('t.location_id', 't.ref_no', 't.transaction_date', 't.final_total', 't.additional_notes',
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) as user"))
            ->get()
            ->map(fn ($r) => (array) $r)
            ->toArray();
    }

    protected function currencySymbol(int $businessId): string
    {
        $symbol = DB::table('business as b')
            ->leftJoin('currencies as c', 'c.id', '=', 'b.currency_id')
            ->where('b.id', $businessId)
            ->value('c.symbol');

        return $symbol ?: '$';
    }

    // ------------------------------------------------------------------
    // Output
    // ------------------------------------------------------------------

    public function buildMessage(array $report, ?int $locationId = null): string
    {
        $isWeekly = $report['period'] === 'weekly';
        $cur = $report['currency'];
        $range = $isWeekly
            ? $this->d($report['start']).' – '.$this->d($report['end'])
            : $this->d($report['end']);

        $lines = [];
        $lines[] = ($isWeekly ? '📊 របាយការណ៍ស្តុកប្រចាំសប្តាហ៍' : '📊 របាយការណ៍ស្តុកប្រចាំថ្ងៃ');
        $lines[] = '🗓 '.$range;
        $lines[] = '━━━━━━━━━━━━━━';

        $branches = $locationId ? array_filter($report['branches'], fn ($b) => $b['id'] === $locationId) : $report['branches'];

        if (empty($branches)) {
            $lines[] = 'គ្មានប្រតិបត្តិការ';
        }

        foreach ($branches as $b) {
            $lines[] = '🏪 <b>'.e($b['name']).'</b>';
            if ($b['purchase_count']) {
                $lines[] = '  📥 ទិញចូល: '.$this->q($b['purchase_qty']).' | '.$this->m($b['purchase_total'], $cur).' ('.$b['purchase_count'].' វិក្កយបត្រ)';
            }
            if ($b['sell_count']) {
                $line = '  📤 លក់ចេញ: '.$this->q($b['sell_qty']).' | '.$this->m($b['sell_total'], $cur).' ('.$b['sell_count'].' វិក្កយបត្រ)';
                $lines[] = $line;
                $lines[] = '  💵 ចំណេញដុល: '.$this->m($b['gross_profit'], $cur);
            }
            if ($b['sell_return_total'] > 0) {
                $lines[] = '  ↩️ ទំនិញត្រឡប់: '.$this->m($b['sell_return_total'], $cur);
            }
            if ($b['transfer_in_qty'] || $b['transfer_out_qty']) {
                $lines[] = '  🔄 ផ្ទេរចូល/ចេញ: +'.$this->q($b['transfer_in_qty']).' / -'.$this->q($b['transfer_out_qty']);
            }
            if ($b['adjust_count']) {
                $lines[] = '  🛠 កែតម្រូវស្តុក: -'.$this->q($b['adjust_qty']).' | '.$this->m($b['adjust_total'], $cur).' ('.$b['adjust_count'].' ដង)';
            }
            if ($isWeekly) {
                $lines[] = '  📦 ស្តុកដើមគ្រា: '.$this->q($b['opening_qty']).' | '.$this->m($b['opening_value'], $cur);
            }
            $lines[] = '  📦 ស្តុកនៅសល់: '.$this->q($b['closing_qty']).' | '.$this->m($b['closing_value'], $cur);
            if ($isWeekly) {
                $lines[] = '  📈 លក់ធៀបសប្តាហ៍មុន: '.$this->pct($b['sell_total'], $b['prev_sell_total']);
            }
            if (! empty($b['low_stock'])) {
                $lines[] = '  ⚠️ ទំនិញជិតអស់: '.count($b['low_stock']).' មុខ';
            }
            $lines[] = '';
        }

        if (! $locationId && count($branches) > 1) {
            $t = $report['totals'];
            $lines[] = '━━━━━━━━━━━━━━';
            $lines[] = '💰 <b>សរុបគ្រប់សាខា</b>';
            $lines[] = '  📥 ទិញ: '.$this->m($t['purchase_total'], $cur);
            $lines[] = '  📤 លក់: '.$this->m($t['sell_total'], $cur).' | ចំណេញដុល '.$this->m($t['gross_profit'], $cur);
            if ($isWeekly) {
                $lines[] = '  📈 លក់ធៀបសប្តាហ៍មុន: '.$this->pct($t['sell_total'], $t['prev_sell_total']);
            }
            $lines[] = '  📦 ស្តុកសល់: '.$this->q($t['closing_qty']).' | '.$this->m($t['closing_value'], $cur);
            if ($t['low_stock_count']) {
                $lines[] = '  ⚠️ ទំនិញជិតអស់សរុប: '.$t['low_stock_count'].' មុខ';
            }
        }

        if ($isWeekly && ! $locationId && ! empty($report['top_products'])) {
            $lines[] = '';
            $lines[] = '🏆 <b>ទំនិញលក់ដាច់ជាងគេ</b>';
            foreach (array_slice($report['top_products'], 0, 5) as $i => $p) {
                $lines[] = '  '.($i + 1).'. '.e(Str::limit($p['name'], 40)).' — '.$this->q($p['qty']);
            }
        }

        $lines[] = '';
        $lines[] = '🕒 '.$report['generated_at'];

        return implode("\n", $lines);
    }

    public function buildPdf(array $report, ?int $locationId = null): ?string
    {
        if ($locationId) {
            $report['branches'] = array_filter($report['branches'], fn ($b) => $b['id'] === $locationId);
            $report['adjustments'] = array_values(array_filter($report['adjustments'], fn ($a) => (int) $a['location_id'] === $locationId));
            $report['top_products'] = [];
        }

        $prefix = 'stock-report-'.$report['period'].'-'.$report['end'].'-'.($locationId ?: 'all').'-'.Str::random(6);

        return $this->pdf->generate('notificationcenter::pdf.stock_report', ['report' => $report, 'single' => (bool) $locationId], $prefix);
    }

    /**
     * Split a long Telegram message on blank lines so each part stays below the limit.
     */
    protected function splitMessage(string $message): array
    {
        if (mb_strlen($message) <= self::TEXT_LIMIT) {
            return [$message];
        }

        $parts = [];
        $current = '';
        foreach (preg_split("/\n\n/", $message) as $block) {
            $candidate = $current === '' ? $block : $current."\n\n".$block;
            if (mb_strlen($candidate) > self::TEXT_LIMIT && $current !== '') {
                $parts[] = $current;
                $current = $block;
            } else {
                $current = $candidate;
            }
        }
        if ($current !== '') {
            $parts[] = $current;
        }

        // A single block may still be too long: hard split.
        $final = [];
        foreach ($parts as $p) {
            while (mb_strlen($p) > self::TEXT_LIMIT) {
                $final[] = mb_substr($p, 0, self::TEXT_LIMIT);
                $p = mb_substr($p, self::TEXT_LIMIT);
            }
            $final[] = $p;
        }

        return $final;
    }

    protected function referenceNo(array $report, ?int $locationId): string
    {
        $name = $report['period'] === 'weekly'
            ? 'Stock-Weekly-'.$report['start'].'_'.$report['end']
            : 'Stock-Daily-'.$report['end'];

        if ($locationId && isset($report['branches'][$locationId])) {
            $name .= '-'.$report['branches'][$locationId]['name'];
        }

        return $name;
    }

    protected function safeFilename(string $name): string
    {
        $name = preg_replace('/[\\\\\/:*?"<>|]+/', '-', $name);

        return trim(preg_replace('/\s+/', ' ', $name)) ?: 'stock-report';
    }

    protected function d(string $date): string
    {
        return Carbon::parse($date)->format('d/m/Y');
    }

    protected function q(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.');
    }

    protected function m(float $v, string $cur): string
    {
        return ($v < 0 ? '-' : '').$cur.number_format(abs($v), 2);
    }

    protected function pct(float $now, float $prev): string
    {
        if ($prev <= 0) {
            return $now > 0 ? '🆕' : '—';
        }
        $p = ($now - $prev) / $prev * 100;

        return ($p >= 0 ? '🔺 +' : '🔻 ').number_format($p, 1).'%';
    }
}
