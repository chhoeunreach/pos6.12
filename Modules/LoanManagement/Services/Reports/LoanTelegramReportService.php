<?php

namespace Modules\LoanManagement\Services\Reports;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Services\TelegramSettingsService;

/**
 * Sends the loan report (customers by branch) to Telegram groups through LoanManagement's own bot:
 * daily, weekly, monthly, yearly, and on the first day of the year the closed-accounts report of the year before.
 */
class LoanTelegramReportService
{
    public const TYPES = ['daily', 'weekly', 'monthly', 'yearly', 'closed_yearly'];

    /** How long after its time a missed report is still sent (the scheduler may have been down). */
    protected const GRACE_MINUTES = ['daily' => 360, 'weekly' => 2880, 'monthly' => 4320, 'yearly' => 10080, 'closed_yearly' => 10080];

    protected const MESSAGE_LIMIT = 4000; // Telegram allows 4096 characters

    /** Test hook: fn (string $method, array $payload, ?string $file): array{ok: bool, error: ?string}. */
    public static $transport = null;

    /** Report data and PDF files built during this run, shared by groups that cover the same branches. */
    protected array $dataCache = [];
    protected array $pdfCache = [];

    public function __construct(protected LoanPortfolioReportService $reports)
    {
    }

    public function __destruct()
    {
        $this->cleanup();
    }

    /** Deletes the PDF files built in this run. */
    public function cleanup(): void
    {
        foreach ($this->pdfCache as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->pdfCache = [];
        $this->dataCache = [];
    }

    protected function db()
    {
        return DB::connection('mysql_loan');
    }

    public function ready(): bool
    {
        try {
            return Schema::connection('mysql_loan')->hasTable('loan_report_telegram_groups');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function typeLabel(string $type, bool $km = true): string
    {
        $labels = [
            'daily' => ['Daily report', 'របាយការណ៍ប្រចាំថ្ងៃ'],
            'weekly' => ['Weekly report', 'របាយការណ៍ប្រចាំសប្តាហ៍'],
            'monthly' => ['Monthly report', 'របាយការណ៍ប្រចាំខែ'],
            'yearly' => ['Yearly report', 'របាយការណ៍ប្រចាំឆ្នាំ'],
            'closed_yearly' => ['Closed accounts of the year', 'គណនីបិទប្រចាំឆ្នាំ'],
        ];

        return $labels[$type][$km ? 1 : 0] ?? $type;
    }

    // ------------------------------------------------------------------
    // Groups and schedules
    // ------------------------------------------------------------------

    public function groups(): array
    {
        return $this->db()->table('loan_report_telegram_groups')->orderBy('name')->get()
            ->map(fn ($g) => $this->decodeGroup($g))->all();
    }

    public function group(int $id): ?object
    {
        $g = $this->db()->table('loan_report_telegram_groups')->where('id', $id)->first();

        return $g ? $this->decodeGroup($g) : null;
    }

    protected function decodeGroup(object $g): object
    {
        $branches = json_decode((string) $g->branch_ids, true);
        $types = json_decode((string) $g->report_types, true);
        $g->branch_ids = is_array($branches) ? array_values(array_map('intval', $branches)) : null;
        $g->report_types = is_array($types) ? array_values(array_intersect(self::TYPES, $types)) : [];

        return $g;
    }

    public function schedules(): array
    {
        $rows = $this->db()->table('loan_report_telegram_schedules')->get()->keyBy('report_type');
        $out = [];
        foreach (self::TYPES as $type) {
            $out[$type] = $rows[$type] ?? (object) [
                'report_type' => $type, 'is_enabled' => 0, 'send_time' => '08:00', 'weekday' => $type === 'weekly' ? 1 : null,
                'day_of_month' => $type === 'monthly' ? 1 : null, 'covers' => $type === 'daily' ? 'today' : null,
                'last_period_key' => null, 'last_run_at' => null,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Periods
    // ------------------------------------------------------------------

    /**
     * The period a scheduled report covers when it runs at $now, its key, and the moment it is due.
     *
     * @return array{range: array, key: string, due_at: Carbon}
     */
    public function scheduledPeriod(object $schedule, Carbon $now): array
    {
        [$h, $m] = $this->time((string) $schedule->send_time);
        $type = (string) $schedule->report_type;

        switch ($type) {
            case 'weekly':
                $weekday = min(7, max(1, (int) ($schedule->weekday ?: 1)));
                $dueAt = $now->copy()->startOfWeek(Carbon::MONDAY)->addDays($weekday - 1)->setTime($h, $m);
                $day = $now->copy()->startOfWeek(Carbon::MONDAY)->subWeek();
                if ($now->lt($dueAt)) { // this week's send is still ahead: last week's send is the latest one
                    $dueAt->subWeek();
                    $day->subWeek();
                }
                $range = $this->reports->range('weekly', $day->toDateString());

                return ['range' => $range, 'key' => 'W'.$range['from']->toDateString(), 'due_at' => $dueAt];

            case 'monthly':
                $dom = min(28, max(1, (int) ($schedule->day_of_month ?: 1)));
                $dueAt = $now->copy()->startOfMonth()->addDays($dom - 1)->setTime($h, $m);
                $month = $now->copy()->startOfMonth()->subMonthNoOverflow();
                if ($now->lt($dueAt)) {
                    $dueAt = $now->copy()->startOfMonth()->subMonthNoOverflow()->addDays($dom - 1)->setTime($h, $m);
                    $month->subMonthNoOverflow();
                }
                $range = $this->reports->range('monthly', $month->format('Y-m'));

                return ['range' => $range, 'key' => 'M'.$month->format('Y-m'), 'due_at' => $dueAt];

            case 'yearly':
            case 'closed_yearly':
                $dueAt = $now->copy()->startOfYear()->setTime($h, $m);
                $year = $now->year - 1;
                if ($now->lt($dueAt)) {
                    $dueAt->subYear();
                    $year--;
                }
                $range = $this->reports->range('yearly', (string) $year);

                return ['range' => $range, 'key' => 'Y'.$year, 'due_at' => $dueAt];

            default: // daily
                $dueAt = $now->copy()->setTime($h, $m);
                if ($now->lt($dueAt)) {
                    $dueAt->subDay();
                }
                $day = $dueAt->copy()->startOfDay();
                if (($schedule->covers ?? 'today') === 'yesterday') {
                    $day->subDay();
                }
                $range = $this->reports->range('daily', $day->toDateString());

                return ['range' => $range, 'key' => 'D'.$day->toDateString(), 'due_at' => $dueAt];
        }
    }

    /**
     * The range a manual send covers: $date is a day (daily, weekly), a month YYYY-MM (monthly) or a year YYYY.
     *
     * @throws \InvalidArgumentException when the date is not a real date of that form
     */
    public function manualRange(string $type, ?string $date): array
    {
        $period = $type === 'closed_yearly' ? 'yearly' : $type;
        $date = $date !== null ? trim($date) : null;
        if ($date !== null && $date !== '' && ! $this->validDate($period, $date)) {
            throw new \InvalidArgumentException(match ($period) {
                'monthly' => 'Choose a month as YYYY-MM.',
                'yearly' => 'Choose a year as YYYY.',
                default => 'Choose a real date as YYYY-MM-DD.',
            });
        }

        return $this->reports->range($period, $date ?: null);
    }

    public function validDate(string $period, string $date): bool
    {
        if ($period === 'yearly') {
            return (bool) preg_match('/^(19|20|21)\d{2}$/', $date);
        }
        if ($period === 'monthly') {
            return (bool) preg_match('/^(\d{4})-(\d{2})$/', $date, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12;
        }

        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    protected function time(string $value): array
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
            return [(int) $m[1], (int) $m[2]];
        }

        return [8, 0];
    }

    // ------------------------------------------------------------------
    // Scheduled run
    // ------------------------------------------------------------------

    /** Failed scheduled sends to one group are retried on later runs, at most this many times per period. */
    protected const MAX_ATTEMPTS = 3;

    /**
     * Sends every report whose time has come, to each group that has not received it yet for that period.
     * A delivery is recorded per group and period, so a group that failed is retried and none gets it twice.
     *
     * @return array<int, array{type: string, key: string, groups: int, sent: int, failed: int}>
     */
    public function runDue(?Carbon $now = null, bool $dryRun = false): array
    {
        $now = $now ?: Carbon::now();
        $lock = $dryRun ? null : Cache::lock('loan-management:telegram-reports', 1800);
        if ($lock && ! $lock->get()) {
            return []; // another run is sending
        }

        $done = [];
        try {
            foreach ($this->schedules() as $type => $schedule) {
                if (! (int) $schedule->is_enabled || ! isset($schedule->id)) {
                    continue;
                }
                $p = $this->scheduledPeriod($schedule, $now);
                if ($now->lt($p['due_at']) || $p['due_at']->diffInMinutes($now) > (self::GRACE_MINUTES[$type] ?? 360)) {
                    continue; // not yet, or too late: the next period will go out on time
                }

                $groups = array_filter($this->groups(), fn ($g) => (int) $g->is_active && in_array($type, $g->report_types, true));
                $pending = $this->pendingGroups($groups, $type, $p['key']);
                if (! $pending) {
                    continue;
                }
                $result = ['type' => $type, 'key' => $p['key'], 'groups' => count($pending), 'sent' => 0, 'failed' => 0];
                if (! $dryRun) {
                    foreach ($pending as $group) {
                        $r = $this->sendToGroup($group, $type, $p['range'], 'schedule', null, $p['key']);
                        $r['ok'] ? $result['sent']++ : $result['failed']++;
                    }
                    $this->db()->table('loan_report_telegram_schedules')->where('id', $schedule->id)
                        ->update(['last_period_key' => $p['key'], 'last_run_at' => now(), 'updated_at' => now()]);
                }
                $done[] = $result;
            }
        } finally {
            $this->cleanup();
            $lock?->release();
        }

        return $done;
    }

    /** Groups that have not received this period yet (a partial send counts as received) and have attempts left. */
    protected function pendingGroups(array $groups, string $type, string $key): array
    {
        if (! $groups) {
            return [];
        }
        $history = $this->db()->table('loan_report_telegram_logs')
            ->where('report_type', $type)->where('period_key', $key)
            ->whereIn('group_id', array_map(fn ($g) => (int) $g->id, $groups))
            ->selectRaw("group_id, SUM(CASE WHEN status IN ('sent', 'partial') THEN 1 ELSE 0 END) delivered, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) failed")
            ->groupBy('group_id')->get()->keyBy('group_id');

        return array_values(array_filter($groups, function ($g) use ($history) {
            $h = $history[(int) $g->id] ?? null;

            return ! $h || ((int) $h->delivered === 0 && (int) $h->failed < self::MAX_ATTEMPTS);
        }));
    }

    // ------------------------------------------------------------------
    // Sending
    // ------------------------------------------------------------------

    /**
     * Builds and sends one report to one group, and logs it.
     *
     * @return array{ok: bool, error: ?string}
     */
    public function sendToGroup(object $group, string $type, array $range, string $trigger = 'manual', ?int $userId = null, ?string $periodKey = null): array
    {
        $branchIds = $this->groupBranchIds($group);
        $message = '';
        $error = null;
        $textSent = false;
        $cacheKey = $type.'|'.$range['from']->toDateString().'|'.$range['to']->toDateString().'|'.implode(',', $branchIds);
        try {
            $data = $this->dataCache[$cacheKey] ??= $this->reportData($type, $range, $branchIds);
            $message = $this->message($type, $data, $branchIds);
            $res = $this->call('sendMessage', [
                'chat_id' => $group->chat_id, 'text' => $message, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true,
            ]);
            $textSent = $res['ok'];
            if ($res['ok'] && (int) $group->send_pdf) {
                $pdf = $this->pdfCache[$cacheKey] ??= $this->pdfWithRetry($type, $data, $branchIds);
                $res = $this->call('sendDocument', [
                    'chat_id' => $group->chat_id,
                    'caption' => self::typeLabel($type).' · '.$range['label'],
                ], $pdf, $this->pdfName($type, $range));
                if (! $res['ok']) {
                    $res['error'] = 'The message was sent but the PDF failed: '.$res['error'];
                }
            }
            $error = $res['ok'] ? null : $res['error'];
        } catch (\Throwable $e) {
            Log::warning('Loan Telegram report failed', ['group' => $group->id ?? null, 'type' => $type, 'error' => $this->redact($e->getMessage())]);
            $error = ($textSent ? 'The message was sent but the PDF failed: ' : '').$this->redact($e->getMessage());
        }

        $status = $error === null ? 'sent' : ($textSent ? 'partial' : 'failed');
        $this->log($group, $type, $range, $trigger, $status, $message, $error, $status === 'sent' && (bool) (int) $group->send_pdf, $userId, $branchIds, $periodKey);

        return ['ok' => $error === null, 'error' => $error];
    }

    /** A short message to check that the bot can post in the chat. */
    public function sendTest(object $group, ?int $userId = null): array
    {
        $branches = $this->reports->branches($group->branch_ids);
        $names = implode(', ', array_slice($branches, 0, 25));
        $names = mb_strlen($names) > 1500 ? mb_substr($names, 0, 1500).'…' : $names;
        if (count($branches) > 25) {
            $names .= ' (+'.(count($branches) - 25).')';
        }
        $text = "✅ <b>តេស្តការភ្ជាប់ Telegram</b>\n"
            .'ក្រុម: '.e(mb_substr((string) $group->name, 0, 150))."\n"
            .'សាខា: '.e($group->branch_ids === null ? 'គ្រប់សាខា' : $names)."\n"
            .'របាយការណ៍: '.e(implode(', ', array_map(fn ($t) => self::typeLabel($t), $group->report_types)) ?: '-')."\n"
            .'⏱ '.now()->format('d/m/Y H:i');
        $res = $this->call('sendMessage', ['chat_id' => $group->chat_id, 'text' => $text, 'parse_mode' => 'HTML']);
        $range = $this->reports->range('daily');
        $this->log($group, 'test', $range, 'test', $res['ok'] ? 'sent' : 'failed', $text, $res['error'], false, $userId, $this->groupBranchIds($group));

        return $res;
    }

    public function groupBranchIds(object $group): array
    {
        return array_keys($this->reports->branches($group->branch_ids));
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    protected function call(string $method, array $payload, ?string $file = null, ?string $fileName = null): array
    {
        if (is_callable(self::$transport)) {
            return (self::$transport)($method, $payload, $file);
        }

        $token = TelegramSettingsService::botToken();
        if ($token === '') {
            return ['ok' => false, 'error' => 'The Loan Telegram bot token is not set (Settings → Telegram).'];
        }
        if (trim((string) ($payload['chat_id'] ?? '')) === '') {
            return ['ok' => false, 'error' => 'The group has no chat ID.'];
        }

        try {
            $request = Http::timeout(60);
            $url = "https://api.telegram.org/bot{$token}/{$method}";
            if ($file !== null) {
                $response = $request->attach('document', fopen($file, 'r'), $fileName ?: basename($file))->post($url, $payload);
            } else {
                $response = $request->asForm()->post($url, $payload);
            }
            $json = $response->json();
            if ($response->successful() && ($json['ok'] ?? false)) {
                return ['ok' => true, 'error' => null];
            }

            return ['ok' => false, 'error' => $this->explain((int) $response->status(), (string) ($json['description'] ?? $response->body()))];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Telegram could not be reached: '.$this->redact($e->getMessage())];
        }
    }

    /** Removes the bot token from any text that may be shown or stored (an HTTP error can quote the URL). */
    protected function redact(string $text): string
    {
        $token = TelegramSettingsService::botToken();
        if ($token !== '') {
            $text = str_replace($token, '***', $text);
        }

        return (string) preg_replace('~bot\d+:[A-Za-z0-9_-]{20,}~', 'bot***', $text);
    }

    /** Telegram's error, in words a user can act on. The bot token is never included. */
    protected function explain(int $status, string $description): string
    {
        $d = $this->redact(mb_substr(trim($description), 0, 300));
        if ($status === 401) {
            return 'The bot token is wrong or was revoked (401). Update it in Telegram settings.';
        }
        if (stripos($d, 'chat not found') !== false) {
            $bot = TelegramSettingsService::botUsername();
            $bot = $bot !== '' ? '@'.ltrim($bot, '@') : 'the loan bot';

            return "Chat not found: {$bot} is not a member of this group. Add {$bot} to the group (the POS bot being there is not enough), then test again. "
                .'/ រកមិនឃើញក្រុម៖ សូមបញ្ចូល '.$bot.' ទៅក្នុងក្រុមនេះ រួចចុចតេស្តម្តងទៀត។';
        }
        if (stripos($d, 'bot was kicked') !== false || stripos($d, 'not a member') !== false) {
            return 'The bot is not in this group any more: add it again. ('.$d.')';
        }
        if (stripos($d, 'not enough rights') !== false) {
            return 'The bot may not post in this group: make it able to send messages. ('.$d.')';
        }

        return "Telegram error {$status}: {$d}";
    }

    protected function log(object $group, string $type, array $range, string $trigger, string $status, string $message, ?string $error, bool $withPdf, ?int $userId, array $branchIds = [], ?string $periodKey = null): void
    {
        try {
            $this->db()->table('loan_report_telegram_logs')->insert([
                'group_id' => $group->id ?? null,
                'group_name' => $group->name ?? null,
                'report_type' => $type,
                'period_key' => $periodKey,
                'branch_ids' => json_encode(array_values(array_map('intval', $branchIds))),
                'period_from' => $range['from']->toDateString(),
                'period_to' => $range['to']->toDateString(),
                'trigger' => $trigger,
                'status' => $status,
                'message' => mb_substr($message, 0, 4000),
                'error' => $error !== null ? mb_substr($error, 0, 1000) : null,
                'with_pdf' => $withPdf,
                'user_id' => $userId,
                'created_at' => now(),
            ]);
            if (! empty($group->id)) {
                $this->db()->table('loan_report_telegram_groups')->where('id', $group->id)->update([
                    'last_sent_at' => now(), 'last_status' => $status, 'last_error' => $error !== null ? mb_substr($error, 0, 1000) : null,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Loan Telegram report log failed', ['error' => $e->getMessage()]);
        }
    }

    // ------------------------------------------------------------------
    // Content
    // ------------------------------------------------------------------

    public function reportData(string $type, array $range, array $branchIds): array
    {
        $data = ['type' => $type, 'range' => $range, 'report' => $this->reports->build($range, $branchIds), 'lists' => []];
        if ($type === 'closed_yearly') {
            $data['lists']['closed'] = $this->reports->customers('closed', $range, $branchIds, '', 100000)['all'];
        } elseif ($type === 'daily') {
            $data['lists']['new'] = $this->reports->customers('new', $range, $branchIds, '', 1000)['all'];
            $data['lists']['repaid'] = $this->reports->customers('repaid', $range, $branchIds, '', 1000)['all'];
        }

        return $data;
    }

    public function message(string $type, array $data, array $branchIds): string
    {
        $report = $data['report'];
        $range = $data['range'];
        $t = $report['total'];
        $money = fn ($v) => '$'.number_format((float) $v, 2);
        $num = fn ($v) => number_format((int) $v);
        $branchNames = array_column($report['rows'], 'branch');

        $lines = [];
        $lines[] = ($type === 'closed_yearly' ? '📁' : '📊').' <b>'.e(self::typeLabel($type)).'</b> · '.e($range['label']);
        $lines[] = '🏢 '.e(count($branchIds) === 1 ? ($branchNames[0] ?? '') : 'សាខា '.count($branchIds));
        $lines[] = '━━━━━━━━━━━━';

        if ($type === 'closed_yearly') {
            $closed = $data['lists']['closed'] ?? [];
            $payoff = count(array_filter($closed, fn ($r) => ($r['kind'] ?? '') === 'payoff'));
            $lines[] = '✅ គណនីបិទក្នុងឆ្នាំ: <b>'.$num(count($closed)).'</b>';
            $lines[] = '   • សងគ្រប់តាមកាលវិភាគ: '.$num(count($closed) - $payoff);
            $lines[] = '   • បង់ផ្តាច់មុនកាលកំណត់: '.$num($payoff);
            $lines[] = '💰 ទឹកប្រាក់កិច្ចសន្យាសរុប: '.$money(array_sum(array_column($closed, 'total')));
            $lines[] = '🟢 ភ្ញៀវនៅដំណើរការ (ដើមឆ្នាំថ្មី): '.$num($t['active_count']).' · ជំពាក់ '.$money($t['outstanding']);
        } else {
            $lines[] = '🆕 ភ្ញៀវរំលស់ថ្មី: <b>'.$num($t['new_count']).'</b> · ដើម '.$money($t['new_principal']).' · កក់ '.$money($t['new_down']);
            $rate = $t['collection_rate'] !== null ? ' · ប្រមូលបាន '.$t['collection_rate'].'%' : '';
            $lines[] = '💵 ភ្ញៀវសងប្រាក់: <b>'.$num($t['repay_customers']).'</b> នាក់ ('.$num($t['repay_count']).' ដង) · '.$money($t['repay_amount']).$rate;
            if ($t['due_amount'] > 0) {
                $lines[] = '📅 ត្រូវបង់ក្នុងរយៈពេល: '.$num($t['due_count']).' · '.$money($t['due_amount']);
            }
            $lines[] = '✅ សងគ្រប់ / បង់ផ្តាច់: <b>'.$num($t['closed_count']).'</b> (បង់ផ្តាច់ '.$num($t['payoff_count']).')';
            $lines[] = '🟢 ភ្ញៀវកំពុងដំណើរការ: <b>'.$num($t['active_count']).'</b> · ជំពាក់ '.$money($t['outstanding']);
            $lines[] = '🟡 យឺត 1–'.$report['late_days'].' ថ្ងៃ: '.$num($t['late1_count']).' · '.$money($t['late1_arrears']);
            $lines[] = '🟠 យឺត '.($report['late_days'] + 1).'–'.$report['bad_days'].' ថ្ងៃ: '.$num($t['late_count']).' · '.$money($t['late_arrears']);
            $lines[] = '🔴 ភ្ញៀវខូច / គេចវេស (>'.$report['bad_days'].' ថ្ងៃ): <b>'.$num($t['bad_count']).'</b> · '.$money($t['bad_arrears'])
                .($t['par_rate'] !== null ? ' · PAR '.$t['par_rate'].'%' : '');
            if ($report['method_totals']) {
                $parts = [];
                foreach (array_slice($report['method_totals'], 0, 6, true) as $method => $amount) {
                    $parts[] = e($method).' '.$money($amount);
                }
                $lines[] = '💳 '.implode(' · ', $parts);
            }
        }

        // Customer grades (from the nightly grading), for the group's branches.
        $grades = app(LoanCustomerGradeService::class)->branchCounts($branchIds)['total'] ?? [];
        if (array_sum($grades) > 0) {
            $lines[] = '🏷 ថ្នាក់ភ្ញៀវ: 🟢A ល្អ '.$num($grades['A']).' · 🟡B មធ្យម '.$num($grades['B'])
                .' · 🟠C ហានិភ័យ '.$num($grades['C']).' · 🔴D ខូច '.$num($grades['D']).' · ⚪N ថ្មី '.$num($grades['N']);
        }

        // Per branch, only branches with something to say.
        if (count($report['rows']) > 1) {
            $branchLines = [];
            foreach ($report['rows'] as $row) {
                if ($type === 'closed_yearly') {
                    $n = count(array_filter($data['lists']['closed'] ?? [], fn ($r) => (int) $r['branch_id'] === (int) $row['branch_id']));
                    if ($n) {
                        $branchLines[] = '• '.e($row['branch']).': បិទ '.$num($n);
                    }
                    continue;
                }
                if (! $row['new_count'] && ! $row['repay_count'] && ! $row['active_count'] && ! $row['closed_count']) {
                    continue;
                }
                $branchLines[] = '• <b>'.e($row['branch']).'</b>: ថ្មី '.$num($row['new_count'])
                    .' · សង '.$money($row['repay_amount']).' ('.$num($row['repay_count']).')'
                    .' · បិទ '.$num($row['closed_count'])
                    .' · យឺត '.$num($row['late1_count'] + $row['late_count'])
                    .' · ខូច '.$num($row['bad_count']);
            }
            if ($branchLines) {
                $lines[] = '━━━━━━━━━━━━';
                $lines[] = '<b>តាមសាខា</b>';
                array_push($lines, ...$branchLines);
            }
        }
        $lines[] = '⏱ '.now()->format('d/m/Y H:i');

        return $this->fit($lines);
    }

    /** Keeps the message under Telegram's limit, dropping branch lines from the end if needed. */
    protected function fit(array $lines): string
    {
        $text = implode("\n", $lines);
        if (mb_strlen($text) <= self::MESSAGE_LIMIT) {
            return $text;
        }
        $footer = array_pop($lines);
        $dropped = 0;
        while ($lines && mb_strlen(implode("\n", $lines)."\n…\n".$footer) > self::MESSAGE_LIMIT) {
            array_pop($lines);
            $dropped++;
        }

        return implode("\n", $lines)."\n… (+{$dropped} មើលក្នុង PDF)\n".$footer;
    }

    /** mPDF can fail once while it builds its Khmer font cache; the second try works. */
    protected function pdfWithRetry(string $type, array $data, array $branchIds): string
    {
        try {
            return $this->pdf($type, $data, $branchIds);
        } catch (\Throwable $e) {
            Log::info('Loan Telegram report PDF retried', ['type' => $type, 'error' => $e->getMessage()]);

            return $this->pdf($type, $data, $branchIds);
        }
    }

    /** Renders the report as a PDF file and returns its path. */
    public function pdf(string $type, array $data, array $branchIds): string
    {
        $html = view('loanmanagement::reports.telegram_pdf', [
            'type' => $type,
            'title' => self::typeLabel($type),
            'data' => $data,
            'report' => $data['report'],
            'range' => $data['range'],
        ])->render();

        $dir = storage_path('app/temp/mpdf');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $mpdf = new \Mpdf\Mpdf([
            'tempDir' => $dir,
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'useSubstitutions' => true,
            'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 10, 'margin_bottom' => 10,
        ]);
        $mpdf->SetTitle(self::typeLabel($type, false).' '.$data['range']['label']);
        $mpdf->WriteHTML($html);

        $path = $dir.DIRECTORY_SEPARATOR.'loan-report-'.uniqid('', true).'.pdf';
        try {
            $mpdf->Output($path, \Mpdf\Output\Destination::FILE);
        } catch (\Throwable $e) {
            if (is_file($path)) {
                @unlink($path);
            }
            throw $e;
        }

        return $path;
    }

    public function pdfName(string $type, array $range): string
    {
        return 'loan-'.str_replace('_', '-', $type).'-'.$range['from']->toDateString().($range['from']->eq($range['to']) ? '' : '_'.$range['to']->toDateString()).'.pdf';
    }

    // ------------------------------------------------------------------
    // Log
    // ------------------------------------------------------------------

    /**
     * The latest sends. $allowed: branch ids the reader may see (null = all); a restricted reader only sees
     * sends whose report covered nothing but their branches.
     */
    public function logs(int $limit = 50, ?array $allowed = null): array
    {
        $out = [];
        $this->db()->table('loan_report_telegram_logs')->orderByDesc('id')
            ->chunk(500, function ($rows) use (&$out, $allowed, $limit) {
                foreach ($rows as $row) {
                    $covered = json_decode((string) $row->branch_ids, true);
                    if ($allowed !== null && (! is_array($covered) || ! $covered || array_diff(array_map('intval', $covered), $allowed))) {
                        continue;
                    }
                    unset($row->branch_ids);
                    $out[] = $row;
                    if (count($out) >= $limit) {
                        return false;
                    }
                }
            });

        return $out;
    }
}
