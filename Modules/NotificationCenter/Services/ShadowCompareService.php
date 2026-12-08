<?php

namespace Modules\NotificationCenter\Services;

use Illuminate\Support\Facades\Log;
use Modules\NotificationCenter\Entities\NotificationDestination;
use Modules\NotificationCenter\Entities\NotificationRule;
use Modules\NotificationCenter\Entities\NotificationSetting;
use Modules\NotificationCenter\Entities\NotificationShadowLog;

/**
 * Phase 3: "shadow" compare. Each time the legacy Groups send something, record where the
 * rules WOULD send it. Nothing is sent here, and no error here may break the real send.
 *
 * A target key is "chat_id#thread" (event notifications) or "chat_id#thread@branch|all"
 * (stock reports, where the same chat can get the full report and/or a branch report).
 */
class ShadowCompareService
{
    public const SETTING_ENABLED = 'shadow_compare_enabled';

    public const KEEP_DAYS = 30;

    public function __construct(
        protected RuleService $rules,
        protected NotificationEventRegistry $events
    ) {
    }

    public static function enabled(): bool
    {
        return (string) NotificationSetting::getValue(self::SETTING_ENABLED, '1') === '1';
    }

    /**
     * Event notifications (NotificationService::send).
     *
     * @param  array  $data  resolved payload (business_id, from_location_id, to_location_id, amount, ref_no ...)
     * @param  array  $legacyRecipients  output of NotificationService::resolveRecipients()
     */
    public function compareEvent(string $eventKey, array $data, array $legacyRecipients, array $options = []): ?NotificationShadowLog
    {
        return $this->guard(function () use ($eventKey, $data, $legacyRecipients, $options) {
            $businessId = (int) ($data['business_id'] ?? $options['business_id'] ?? 0);
            if ($businessId <= 0 || ! $this->events->has($eventKey)) {
                return null;
            }

            $payload = array_filter([
                'location_id' => $options['location_id'] ?? $data['location_id'] ?? null,
                'from_location_id' => $data['from_location_id'] ?? null,
                'to_location_id' => $data['to_location_id'] ?? null,
                'amount' => $data['amount'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $legacy = [];
            foreach ($legacyRecipients as $r) {
                $this->addTarget($legacy, (string) ($r['chat_id'] ?? ''), 0, false,
                    (bool) ($r['send_text'] ?? true), (bool) ($r['send_pdf'] ?? true), 'group_ids', $r['group_id'] ?? null);
            }

            $rules = [];
            foreach ($this->rules->match($eventKey, $businessId, $payload)['destinations'] as $d) {
                foreach ($d['rule_ids'] as $ruleId) {
                    $this->addTarget($rules, (string) $d['chat_id'], (int) ($d['message_thread_id'] ?? 0), false,
                        (bool) $d['send_text'], (bool) $d['send_pdf'], 'rule_ids', $ruleId);
                }
            }

            return $this->record($businessId, $eventKey, $data['reference_no'] ?? $data['ref_no'] ?? null, $payload, $legacy, $rules);
        });
    }

    /**
     * Scheduled stock report (StockReportService::send). One record per business.
     *
     * @param  iterable  $legacyGroups  the NotificationGroup rows the report is sent to
     */
    public function compareStockReport(string $eventKey, iterable $legacyGroups, string $refNo, ?int $defaultBusinessId = null): array
    {
        return (array) $this->guard(function () use ($eventKey, $legacyGroups, $refNo, $defaultBusinessId) {
            $byBusiness = [];
            foreach ($legacyGroups as $g) {
                $bid = (int) ($g->business_id ?: ($defaultBusinessId ?? 1));
                $byBusiness[$bid][] = $g;
            }
            // Businesses that have rules for this event but no legacy group must be checked too.
            foreach (NotificationRule::active()->forEvent($eventKey)->distinct()->pluck('business_id') as $bid) {
                $byBusiness[(int) $bid] = $byBusiness[(int) $bid] ?? [];
            }

            $logs = [];
            foreach ($byBusiness as $businessId => $groups) {
                $legacy = [];
                foreach ($groups as $g) {
                    $this->addTarget($legacy, (string) $g->chat_id, 0, $g->location_id ? (int) $g->location_id : null,
                        (bool) $g->send_text, (bool) $g->send_pdf, 'group_ids', $g->id);
                }

                $rules = [];
                $ruleRows = NotificationRule::forBusiness($businessId)->active()->forEvent($eventKey)
                    ->with(['destinations' => fn ($q) => $q->where('nc_destinations.business_id', $businessId)->where('is_active', true)])
                    ->orderBy('id')->get();
                foreach ($ruleRows as $rule) {
                    $locations = array_map('intval', (array) (((array) $rule->conditions)['location_ids'] ?? []));
                    foreach ($rule->destinations as $d) {
                        /** @var NotificationDestination $d */
                        foreach ($locations ?: [null] as $loc) {
                            $this->addTarget($rules, (string) $d->chat_id, (int) $d->threadId(), $loc,
                                (bool) $rule->send_text, (bool) $rule->send_pdf, 'rule_ids', $rule->id);
                        }
                    }
                }

                $log = $this->record($businessId, $eventKey, $refNo, [], $legacy, $rules);
                if ($log) {
                    $logs[] = $log;
                }
            }

            return $logs;
        }) ?? [];
    }

    /** Summary for the page: counts per event over the last $days days. */
    public function summary(int $businessId, int $days = 7): array
    {
        $rows = NotificationShadowLog::forBusiness($businessId)
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('event_key, COUNT(*) AS total, SUM(is_match = 1) AS matched, MAX(created_at) AS last_at')
            ->groupBy('event_key')
            ->get();

        $out = ['days' => $days, 'total' => 0, 'matched' => 0, 'mismatched' => 0, 'events' => []];
        foreach ($rows as $r) {
            $event = $this->events->get($r->event_key);
            $total = (int) $r->total;
            $matched = (int) $r->matched;
            $out['total'] += $total;
            $out['matched'] += $matched;
            $out['mismatched'] += $total - $matched;
            $out['events'][] = [
                'event_key' => $r->event_key,
                'event_label' => $event['label'] ?? $r->event_key,
                'total' => $total,
                'matched' => $matched,
                'mismatched' => $total - $matched,
                'last_at' => $r->last_at ? (string) $r->last_at : null,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------

    /** $location: false = event (no branch in key); null = full report; int = branch report. */
    protected function addTarget(array &$targets, string $chatId, int $thread, $location, bool $text, bool $pdf, string $idField, $id): void
    {
        $chat = trim($chatId);
        if ($chat === '') {
            return;
        }
        $key = mb_strtolower($chat).'#'.max(0, $thread);
        if ($location !== false) {
            $key .= '@'.($location ?: 'all');
        }

        $targets[$key] = $targets[$key] ?? [
            'key' => $key, 'chat_id' => $chat, 'thread' => max(0, $thread), 'location_id' => $location === false ? null : $location,
            'send_text' => false, 'send_pdf' => false, $idField => [], 'deliveries' => 0,
        ];
        // Legacy sends once per matching group (e.g. From and To group in the same chat = 2 messages);
        // rules send once per chat. Shown as information, not as a mismatch.
        $targets[$key]['deliveries']++;
        $targets[$key]['send_text'] = $targets[$key]['send_text'] || $text;
        $targets[$key]['send_pdf'] = $targets[$key]['send_pdf'] || $pdf;
        if ($id !== null && ! in_array($id, $targets[$key][$idField], true)) {
            $targets[$key][$idField][] = $id;
        }
    }

    protected function record(int $businessId, string $eventKey, ?string $refNo, array $payload, array $legacy, array $rules): ?NotificationShadowLog
    {
        $onlyLegacy = array_values(array_diff(array_keys($legacy), array_keys($rules)));
        $onlyRules = array_values(array_diff(array_keys($rules), array_keys($legacy)));
        $format = [];
        foreach (array_intersect_key($legacy, $rules) as $key => $l) {
            if ($l['send_text'] !== $rules[$key]['send_text'] || $l['send_pdf'] !== $rules[$key]['send_pdf']) {
                $format[] = $key;
            }
        }

        $log = NotificationShadowLog::create([
            'business_id' => $businessId,
            'event_key' => $eventKey,
            'reference_no' => $refNo !== null ? mb_substr((string) $refNo, 0, 190) : null,
            'payload' => $payload,
            'legacy_targets' => array_values($legacy),
            'rule_targets' => array_values($rules),
            'diff' => ['only_legacy' => $onlyLegacy, 'only_rules' => $onlyRules, 'format' => $format],
            'is_match' => ! $onlyLegacy && ! $onlyRules && ! $format,
            'created_at' => now(),
        ]);

        $this->maybePrune();

        return $log;
    }

    protected function maybePrune(): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }
        NotificationShadowLog::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->limit(5000)->delete();
    }

    /** Shadow work must never break or slow down a real send with an exception. */
    protected function guard(callable $fn)
    {
        if (! static::enabled()) {
            return null;
        }
        try {
            return $fn();
        } catch (\Throwable $e) {
            try {
                Log::warning('NotificationCenter shadow compare failed: '.$e->getMessage());
            } catch (\Throwable $ignored) {
            }

            return null;
        }
    }
}
