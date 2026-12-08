<?php

namespace Modules\NotificationCenter\Services;

use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationSetting;

/**
 * The "Group" options shown on Notification Center groups (stored in the
 * notification_groups.direction column, max 10 chars).
 *
 * `from` / `to` are built-in: stock transfer routing depends on them, so they
 * can be renamed but not deleted. Any other option is user-defined.
 * The list is kept as JSON in notification_settings (key below) — no migration needed.
 */
class GroupDirectionService
{
    protected const SETTING_KEY = 'group_directions';

    protected const SYSTEM = [
        'from' => 'From Channel',
        'to' => 'To Channel',
    ];

    /**
     * @return array<string, array{code:string, name:string, system:bool}> keyed by code, in display order
     */
    public static function all(): array
    {
        $stored = json_decode((string) NotificationSetting::getValue(self::SETTING_KEY, '[]'), true);
        $stored = is_array($stored) ? $stored : [];

        $out = [];
        foreach (self::SYSTEM as $code => $name) {
            $out[$code] = ['code' => $code, 'name' => $name, 'system' => true];
        }
        foreach ($stored as $row) {
            $code = (string) ($row['code'] ?? '');
            $name = trim((string) ($row['name'] ?? ''));
            if ($code === '' || $name === '') {
                continue;
            }
            $out[$code] = ['code' => $code, 'name' => $name, 'system' => isset(self::SYSTEM[$code])];
        }

        return $out;
    }

    /** @return array<string, string> code => name */
    public static function options(): array
    {
        return array_map(fn ($r) => $r['name'], static::all());
    }

    public static function codes(): array
    {
        return array_keys(static::all());
    }

    public static function name(?string $code): ?string
    {
        return $code === null || $code === '' ? null : (static::options()[$code] ?? $code);
    }

    /**
     * Find a code by code or by name (case-insensitive); used by Excel import.
     */
    public static function resolve(string $value): ?string
    {
        $value = mb_strtolower(trim($value));
        if ($value === '') {
            return null;
        }
        foreach (static::all() as $code => $row) {
            if ($code === $value || mb_strtolower($row['name']) === $value) {
                return $code;
            }
        }

        return null;
    }

    public static function add(string $name): string
    {
        $all = static::all();
        $max = 0;
        foreach (array_keys($all) as $code) {
            if (preg_match('/^g(\d+)$/', $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        $code = 'g'.($max + 1);
        $all[$code] = ['code' => $code, 'name' => trim($name), 'system' => false];
        static::save($all);

        return $code;
    }

    public static function rename(string $code, string $name): bool
    {
        $all = static::all();
        if (! isset($all[$code])) {
            return false;
        }
        $all[$code]['name'] = trim($name);
        static::save($all);

        return true;
    }

    /**
     * Delete a user-defined option. Groups using it are moved to "Both / All" (null).
     *
     * @return int|false number of groups updated, false when not allowed
     */
    public static function delete(string $code)
    {
        $all = static::all();
        if (! isset($all[$code]) || $all[$code]['system']) {
            return false;
        }
        unset($all[$code]);
        static::save($all);

        return NotificationGroup::where('direction', $code)->update(['direction' => null]);
    }

    public static function usage(): array
    {
        return NotificationGroup::whereNotNull('direction')
            ->groupBy('direction')
            ->selectRaw('direction, COUNT(*) as c')
            ->pluck('c', 'direction')
            ->toArray();
    }

    protected static function save(array $all): void
    {
        $rows = [];
        foreach ($all as $code => $row) {
            // Built-ins are only stored when renamed.
            if (isset(self::SYSTEM[$code]) && $row['name'] === self::SYSTEM[$code]) {
                continue;
            }
            $rows[] = ['code' => $code, 'name' => $row['name']];
        }
        NotificationSetting::setValue(self::SETTING_KEY, json_encode($rows, JSON_UNESCAPED_UNICODE));
    }
}
