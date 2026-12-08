<?php

namespace Modules\NotificationCenter\Services;

/**
 * Registry of events that can be routed by rules. Modules register their own events
 * (usually in a service provider's boot()):
 *
 *   app(NotificationEventRegistry::class)->register('sale.large', [
 *       'label' => 'Large sale', 'module' => 'Sales',
 *       'conditions' => ['location_ids', 'min_amount'],
 *       'placeholders' => ['invoice_no', 'amount', 'location'],
 *   ]);
 *
 * Supported condition types (payload key they are matched against):
 *   location_ids      → payload location_id        (event happened at / report is for this branch)
 *   from_location_ids → payload from_location_id   (stock transfer source branch)
 *   to_location_ids   → payload to_location_id     (stock transfer destination branch)
 *   min_amount        → payload amount             (amount >= value)
 * A condition that is set but whose payload key is missing does NOT match (fail closed).
 */
class NotificationEventRegistry
{
    public const CONDITION_TYPES = [
        'location_ids' => ['payload' => 'location_id', 'type' => 'locations', 'label' => 'Branch'],
        'from_location_ids' => ['payload' => 'from_location_id', 'type' => 'locations', 'label' => 'From branch'],
        'to_location_ids' => ['payload' => 'to_location_id', 'type' => 'locations', 'label' => 'To branch'],
        'min_amount' => ['payload' => 'amount', 'type' => 'number', 'label' => 'Minimum amount'],
    ];

    /** @var array<string, array> */
    protected array $events = [];

    public function register(string $key, array $definition): void
    {
        $conditions = array_values(array_intersect((array) ($definition['conditions'] ?? []), array_keys(self::CONDITION_TYPES)));

        $this->events[$key] = [
            'key' => $key,
            'label' => (string) ($definition['label'] ?? $key),
            'module' => (string) ($definition['module'] ?? 'General'),
            'description' => (string) ($definition['description'] ?? ''),
            'conditions' => $conditions,
            'placeholders' => array_values((array) ($definition['placeholders'] ?? [])),
            'supports_pdf' => (bool) ($definition['supports_pdf'] ?? false),
            // 'daily' | 'weekly' | null: the rule may set its own send time (and weekday for weekly).
            'schedule' => in_array($definition['schedule'] ?? null, ['daily', 'weekly'], true) ? $definition['schedule'] : null,
            // The message comes from a Template (Templates tab), so a rule may pick its own template.
            'templates' => (bool) ($definition['templates'] ?? true),
            // How a rule with no branch condition behaves, shown in the UI.
            'empty_conditions_hint' => (string) ($definition['empty_conditions_hint'] ?? 'No conditions = every occurrence.'),
        ];
    }

    public function has(string $key): bool
    {
        return isset($this->events[$key]);
    }

    public function get(string $key): ?array
    {
        return $this->events[$key] ?? null;
    }

    /** @return array<string, array> */
    public function all(): array
    {
        $events = $this->events;
        uasort($events, fn ($a, $b) => [$a['module'], $a['label']] <=> [$b['module'], $b['label']]);

        return $events;
    }

    /**
     * Built-in events. Keys match the legacy notification_groups.module_type values
     * so legacy rows map 1:1.
     */
    public function registerDefaults(): void
    {
        $this->register('stock_transfer', [
            'label' => 'Stock Transfer',
            'module' => 'Inventory',
            'description' => 'A stock transfer is created or its status changes. Source and destination branch can be targeted separately.',
            'conditions' => ['from_location_ids', 'to_location_ids'],
            'placeholders' => ['ref_no', 'from_location', 'to_location', 'date', 'status', 'total_qty', 'user'],
            'supports_pdf' => true,
            'empty_conditions_hint' => 'No branch selected = every transfer of this business.',
        ]);

        $this->register('stock_report_daily', [
            'label' => 'Stock Report – Daily',
            'module' => 'Reports',
            'description' => 'Daily stock report (purchases, sales, transfers, stock) at the time set in Settings, or at the rule\'s own time.',
            'schedule' => 'daily',
            'templates' => false,
            'conditions' => ['location_ids'],
            'supports_pdf' => true,
            'empty_conditions_hint' => 'No branch selected = full report of all branches (for the boss).',
        ]);

        $this->register('stock_report_weekly', [
            'label' => 'Stock Report – Weekly',
            'module' => 'Reports',
            'description' => 'Weekly stock report (last 7 days) on the day/time set in Settings, or on the rule\'s own day/time.',
            'schedule' => 'weekly',
            'templates' => false,
            'conditions' => ['location_ids'],
            'supports_pdf' => true,
            'empty_conditions_hint' => 'No branch selected = full report of all branches (for the boss).',
        ]);

        $this->register('loan_payment', [
            'label' => 'Loan Payment',
            'module' => 'Loan',
            'description' => 'A loan payment is received.',
            'conditions' => ['location_ids', 'min_amount'],
        ]);

        $this->register('loan_installment', [
            'label' => 'Loan Installment',
            'module' => 'Loan',
            'description' => 'Loan installment reminders / status.',
            'conditions' => ['location_ids'],
        ]);
    }
}
