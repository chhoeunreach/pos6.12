<?php

namespace App\Services;

use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Writes quick edits to the Activity Log report and the activity list inside each document.
 * Call it in the same database transaction as the change, so neither is saved without the other.
 */
class DocumentActivityLog
{
    /** @param object $before the transaction row as it was before the change */
    public static function edited($before, $user, array $notes): void
    {
        $after = Transaction::findOrFail($before->id);
        $fields = ['final_total', 'payment_status'];
        $activity = new Activity;
        $activity->log_name = config('activitylog.default_log_name', 'default');
        $activity->description = 'edited';
        $activity->subject_type = $after->getMorphClass();
        $activity->subject_id = $after->id;
        $activity->causer_type = (new User)->getMorphClass();
        $activity->causer_id = $user->id;
        $activity->business_id = $after->business_id;
        $activity->properties = [
            'update_note' => implode('; ', array_filter($notes)),
            'old' => collect($fields)->mapWithKeys(fn ($field) => [$field => $before->$field ?? null])->all(),
            'attributes' => $after->only($fields),
        ];
        $activity->save();
    }

    /** Text such as "Sell Price · SKU-1 · Lot 123: 460.00 → 467.00". */
    public static function price(string $column, $variation, $lot, $old, $new): string
    {
        return self::line(__('localcashierreport::report.finance_lot_'.$column), $variation, $lot).': '.self::number($old).' → '.self::number($new);
    }

    public static function line(string $label, $variation, $lot): string
    {
        $sku = $variation ? DB::table('variations')->where('id', $variation)->value('sub_sku') : null;

        return implode(' · ', array_filter([$label, $sku, $lot], fn ($part) => $part !== null && $part !== ''));
    }

    public static function number($value): string
    {
        $value = (float) $value;

        return number_format($value, abs($value - round($value, 2)) > .00001 ? 4 : 2);
    }
}
