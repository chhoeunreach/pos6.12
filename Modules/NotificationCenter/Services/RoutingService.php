<?php

namespace Modules\NotificationCenter\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NotificationCenter\Entities\NotificationRule;

/**
 * Phase 4: per business and per event, who sends — the legacy Groups ("legacy", default) or
 * the Rules ("rules"). Switching back to "legacy" is the rollback and takes effect on the next send.
 *
 * Only events whose legacy sender is wired to the Groups can be switched (SWITCHABLE).
 */
class RoutingService
{
    public const LEGACY = 'legacy';

    public const RULES = 'rules';

    public const SWITCHABLE = ['stock_transfer', 'stock_report_daily', 'stock_report_weekly'];

    /** @var array<string, string> per-request cache "business:event" => mode */
    protected array $cache = [];

    public function __construct(
        protected RuleService $rules,
        protected NotificationEventRegistry $events
    ) {
    }

    public function isSwitchable(string $eventKey): bool
    {
        return in_array($eventKey, self::SWITCHABLE, true) && $this->events->has($eventKey);
    }

    public function mode(int $businessId, string $eventKey): string
    {
        if ($businessId <= 0 || ! $this->isSwitchable($eventKey)) {
            return self::LEGACY;
        }
        $key = $businessId.':'.$eventKey;
        if (! isset($this->cache[$key])) {
            $mode = DB::table('nc_event_routing')->where('business_id', $businessId)->where('event_key', $eventKey)->value('mode');
            $this->cache[$key] = $mode === self::RULES ? self::RULES : self::LEGACY;
        }

        return $this->cache[$key];
    }

    /** Business ids that switched this event to rules. */
    public function rulesBusinesses(string $eventKey): array
    {
        return DB::table('nc_event_routing')->where('event_key', $eventKey)->where('mode', self::RULES)
            ->pluck('business_id')->map(fn ($id) => (int) $id)->all();
    }

    public function setMode(int $businessId, string $eventKey, string $mode, ?int $userId = null): void
    {
        $mode = $mode === self::RULES ? self::RULES : self::LEGACY;
        DB::table('nc_event_routing')->updateOrInsert(
            ['business_id' => $businessId, 'event_key' => $eventKey],
            ['mode' => $mode, 'switched_by' => $userId, 'switched_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
        unset($this->cache[$businessId.':'.$eventKey]);

        // Switching a report to Rules after the Groups already sent it today: rules with their own
        // time start tomorrow, so the same report is not sent twice today.
        if ($mode === self::RULES && in_array($eventKey, ['stock_report_daily', 'stock_report_weekly'], true)) {
            $period = $eventKey === 'stock_report_weekly' ? 'weekly' : 'daily';
            $today = now()->toDateString();
            if (\Modules\NotificationCenter\Entities\NotificationSetting::getValue("stock_report_{$period}_last_run") === $today) {
                NotificationRule::forBusiness($businessId)->forEvent($eventKey)->whereNotNull('schedule_time')
                    ->update(['last_sent_on' => $today]);
            }
        }
        Log::info('NotificationCenter routing switched', compact('businessId', 'eventKey', 'mode', 'userId'));
    }

    /** Overview for the switch panel. */
    public function overview(int $businessId): array
    {
        $rows = DB::table('nc_event_routing')->where('business_id', $businessId)->get()->keyBy('event_key');
        $since = now()->subDays(7);
        $stats = DB::table('nc_shadow_logs')->where('business_id', $businessId)->where('created_at', '>=', $since)
            ->selectRaw('event_key, COUNT(*) AS total, SUM(is_match = 0) AS mismatched')
            ->groupBy('event_key')->get()->keyBy('event_key');

        $out = [];
        foreach (self::SWITCHABLE as $eventKey) {
            $event = $this->events->get($eventKey);
            if (! $event) {
                continue;
            }
            $row = $rows[$eventKey] ?? null;
            $out[] = [
                'event_key' => $eventKey,
                'event_label' => $event['label'],
                'mode' => ($row->mode ?? null) === self::RULES ? self::RULES : self::LEGACY,
                'switched_at' => $row->switched_at ?? null,
                'switched_by' => $row && $row->switched_by
                    ? trim((string) DB::table('users')->where('id', $row->switched_by)->selectRaw("CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) AS n")->value('n'))
                    : null,
                'sending_rules' => $this->sendingRuleCount($businessId, $eventKey),
                'compared_7d' => (int) ($stats[$eventKey]->total ?? 0),
                'mismatched_7d' => (int) ($stats[$eventKey]->mismatched ?? 0),
            ];
        }

        return $out;
    }

    /** Active rules of the event that have at least one active destination. */
    public function sendingRuleCount(int $businessId, string $eventKey): int
    {
        return NotificationRule::forBusiness($businessId)->active()->forEvent($eventKey)
            ->whereHas('destinations', fn ($q) => $q->where('nc_destinations.business_id', $businessId)->where('is_active', true))
            ->count();
    }

    /**
     * Recipients for NotificationService (same shape as resolveRecipients(), plus destination/thread).
     */
    public function eventRecipients(string $eventKey, int $businessId, array $payload): array
    {
        return array_map(fn ($d) => [
            'group_id' => null,
            'destination_id' => $d['destination_id'],
            'business_id' => $businessId,
            'chat_id' => $d['chat_id'],
            'message_thread_id' => $d['message_thread_id'] ?: null,
            'send_text' => (bool) $d['send_text'],
            'send_pdf' => (bool) $d['send_pdf'],
            'template_id' => $d['template_id'] ?? null,
            'bot_id' => $d['bot_id'] ?? null,
        ], $this->rules->match($eventKey, $businessId, $payload)['destinations']);
    }
}
