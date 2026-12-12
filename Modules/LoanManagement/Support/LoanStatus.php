<?php

namespace Modules\LoanManagement\Support;

/**
 * Single source of truth for the loan lifecycle status.
 *
 * loans.status answers one question only: where is this loan in its life?
 * Lateness lives in overdue_bucket (automatic) and collection work in collection_status (people).
 *
 * Legacy values are read as their canonical status and are never rewritten:
 *   closed, paid_off, settled, paid  -> completed
 *   confirmed, approved, overdue, defaulted -> active (lateness is not a lifecycle status)
 *   canceled -> cancelled
 */
final class LoanStatus
{
    public const DRAFT = 'draft';
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const COMPLETED = 'completed';
    public const WRITTEN_OFF = 'written_off';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    /** Canonical statuses in lifecycle order. */
    public const ALL = [
        self::DRAFT, self::PENDING, self::ACTIVE, self::COMPLETED,
        self::WRITTEN_OFF, self::REJECTED, self::CANCELLED,
    ];

    /** Raw values stored in the database that mean each canonical status. */
    public const RAW = [
        self::DRAFT => ['draft'],
        self::PENDING => ['pending'],
        self::ACTIVE => ['active', 'confirmed', 'approved', 'overdue', 'defaulted'],
        self::COMPLETED => ['completed', 'closed', 'paid_off', 'settled', 'paid'],
        self::WRITTEN_OFF => ['written_off'],
        self::REJECTED => ['rejected'],
        self::CANCELLED => ['cancelled', 'canceled'],
    ];

    public const LABELS = [
        self::DRAFT => ['km' => 'ព្រាង', 'en' => 'Draft', 'color' => 'default'],
        self::PENDING => ['km' => 'រង់ចាំអនុម័ត', 'en' => 'Pending approval', 'color' => 'warning'],
        self::ACTIVE => ['km' => 'កំពុងបង់', 'en' => 'Active', 'color' => 'primary'],
        self::COMPLETED => ['km' => 'បានបិទ', 'en' => 'Completed', 'color' => 'success'],
        self::WRITTEN_OFF => ['km' => 'បិទខាត', 'en' => 'Written off', 'color' => 'danger'],
        self::REJECTED => ['km' => 'មិនអនុម័ត', 'en' => 'Rejected', 'color' => 'danger'],
        self::CANCELLED => ['km' => 'បោះបង់', 'en' => 'Cancelled', 'color' => 'default'],
    ];

    /**
     * Manual changes from the status menu. Closing through payment, pay-off, settlement
     * and write-off happen in their own audited actions, never from this menu.
     * active -> completed is only for a loan whose balance is already zero;
     * active -> cancelled only corrects a loan entered by mistake (no payments, reason required).
     */
    public const MANUAL_TRANSITIONS = [
        self::DRAFT => [self::PENDING, self::CANCELLED],
        self::PENDING => [self::ACTIVE, self::REJECTED, self::DRAFT, self::CANCELLED],
        self::ACTIVE => [self::COMPLETED, self::CANCELLED],
        self::COMPLETED => [],
        self::WRITTEN_OFF => [],
        self::REJECTED => [],
        self::CANCELLED => [],
    ];

    /** Unified overdue buckets (days past due). */
    public const BUCKETS = [
        'current' => ['km' => 'មិនទាន់ដល់ថ្ងៃ', 'en' => 'Current', 'max' => 0],
        '1_7' => ['km' => 'យឺត 1-7 ថ្ងៃ', 'en' => '1-7 days', 'max' => 7],
        '8_30' => ['km' => 'យឺត 8-30 ថ្ងៃ', 'en' => '8-30 days', 'max' => 30],
        '31_60' => ['km' => 'យឺត 31-60 ថ្ងៃ', 'en' => '31-60 days', 'max' => 60],
        '61_90' => ['km' => 'យឺត 61-90 ថ្ងៃ', 'en' => '61-90 days', 'max' => 90],
        '91_180' => ['km' => 'យឺត 91-180 ថ្ងៃ', 'en' => '91-180 days', 'max' => 180],
        '181_360' => ['km' => 'យឺត 181-360 ថ្ងៃ', 'en' => '181-360 days', 'max' => 360],
        '360_plus' => ['km' => 'យឺតលើស 360 ថ្ងៃ', 'en' => '360+ days', 'max' => PHP_INT_MAX],
    ];

    /** Old bucket names still in the database until the daily jobs rewrite them. */
    public const LEGACY_BUCKETS = [
        '1_30' => ['1_7', '8_30'],
        '90_plus' => ['91_180', '181_360', '360_plus', '180_plus'],
        '180_plus' => ['181_360', '360_plus'],
    ];

    /** Canonical status for any stored value; empty reads as pending. Unknown values also return pending here, but isKnown() is false so they are locked and labelled Unknown. */
    public static function normalize(?string $raw): string
    {
        $value = strtolower(trim((string) $raw));
        if ($value === '') {
            return self::PENDING;
        }

        foreach (self::RAW as $canonical => $values) {
            if (in_array($value, $values, true)) {
                return $canonical;
            }
        }

        return self::PENDING;
    }

    /** Stored values to use in whereIn() for one or more canonical statuses. */
    public static function rawValues(string ...$canonical): array
    {
        $values = [];
        foreach ($canonical as $status) {
            $values = array_merge($values, self::RAW[$status] ?? [$status]);
        }

        return array_values(array_unique($values));
    }

    /** Loans still being collected. */
    public static function openValues(): array
    {
        return self::rawValues(self::ACTIVE);
    }

    /** Loans that ended after handover: nothing more to collect. */
    public static function closedValues(): array
    {
        return self::rawValues(self::COMPLETED, self::WRITTEN_OFF);
    }

    /** Loans that never started. */
    public static function notStartedValues(): array
    {
        return self::rawValues(self::DRAFT, self::PENDING, self::REJECTED, self::CANCELLED);
    }

    /** True for empty (read as pending) or any value listed in RAW. */
    public static function isKnown(?string $raw): bool
    {
        $value = strtolower(trim((string) $raw));

        return $value === '' || in_array($value, array_merge(...array_values(self::RAW)), true);
    }

    /** An unknown stored value is locked (fail closed) until someone maps it in RAW. */
    public static function isTerminal(?string $raw): bool
    {
        return ! self::isKnown($raw) || self::MANUAL_TRANSITIONS[self::normalize($raw)] === [];
    }

    public static function canManuallyChange(?string $from, string $to): bool
    {
        return self::isKnown($from) && in_array($to, self::MANUAL_TRANSITIONS[self::normalize($from)] ?? [], true);
    }

    /** @return array<string,string> canonical => "Khmer / English" for the statuses the menu may offer. */
    public static function manualOptions(?string $from): array
    {
        $current = self::normalize($from);
        $options = [$current => self::label($from)];
        if (! self::isKnown($from)) {
            return $options;
        }
        foreach (self::MANUAL_TRANSITIONS[$current] as $to) {
            $options[$to] = self::label($to);
        }

        return $options;
    }

    public static function label(?string $raw, bool $withEnglish = true): string
    {
        if (! self::isKnown($raw)) {
            return 'មិនស្គាល់ / Unknown ('.trim((string) $raw).')';
        }
        $info = self::LABELS[self::normalize($raw)];

        return $withEnglish ? $info['km'].' / '.$info['en'] : $info['km'];
    }

    public static function color(?string $raw): string
    {
        return self::LABELS[self::normalize($raw)]['color'];
    }

    public static function bucket(int $daysPastDue): string
    {
        foreach (self::BUCKETS as $key => $info) {
            if ($daysPastDue <= $info['max']) {
                return $key;
            }
        }

        return '360_plus';
    }

    /**
     * Stored bucket values that match a filter. A legacy name (old link or bookmark) also matches
     * the new buckets it covers; a new bucket never matches a broader legacy one, which would be
     * imprecise (a stored '1_30' may be 8-30 days). The daily jobs rewrite legacy values.
     */
    public static function bucketFilterValues(string $bucket): array
    {
        return array_values(array_unique(array_merge([$bucket], self::LEGACY_BUCKETS[$bucket] ?? [])));
    }

    /** @return array<string,string> bucket => "Khmer / English" */
    public static function bucketOptions(): array
    {
        $options = [];
        foreach (self::BUCKETS as $key => $info) {
            $options[$key] = $info['km'].' / '.$info['en'];
        }

        return $options;
    }
}
