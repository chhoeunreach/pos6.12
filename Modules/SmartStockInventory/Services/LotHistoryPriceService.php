<?php

namespace Modules\SmartStockInventory\Services;

use App\Events\StockAdjustmentCreatedOrModified;
use App\Events\StockTransferCreatedOrModified;
use App\Services\DocumentActivityLog;
use App\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\SmartStockInventory\Models\SmartStockActionLog;

/**
 * Corrects one price shown in Lot History and keeps its document total in step.
 * Quantities, lots and stock balances are never changed here.
 */
class LotHistoryPriceService
{
    public const PURCHASE_TYPES = ['purchase', 'opening_stock', 'production_purchase'];

    /** Any one of the listed permissions allows the edit. */
    private const PERMISSIONS = [
        'sell' => ['sell.update'],
        'sell_transfer' => ['stock_transfer.update'],
        'purchase_transfer' => ['stock_transfer.update'],
        'sell_return' => ['access_sell_return', 'access_own_sell_return'],
        'stock_adjustment' => ['stock_adjustment.update'],
    ];

    public function __construct(private SkuSalePriceService $sales)
    {
    }

    public static function allows($user, string $type): bool
    {
        if (!$user || !$user->can('stock_inventory.view')) return false;
        if (in_array($type, self::PURCHASE_TYPES, true)) return $user->can('view_purchase_price') && $user->can('purchase.update');
        foreach (self::PERMISSIONS[$type] ?? [] as $permission) {
            if ($user->can($permission)) return true;
        }

        return false;
    }

    /** Edit button for a Lot History price, or an empty string when the user may not change it. */
    public static function button($user, string $type, $line, $price, ?string $language = null): string
    {
        if (!$line || $price === null || !self::allows($user, $type)) return '';
        $note = in_array($type, ['sell_transfer', 'purchase_transfer'], true) ? 'finance_lot_price_transfer_note'
            : (in_array($type, self::PURCHASE_TYPES, true) ? 'finance_cost_shared_lot' : null);
        $label = __('localcashierreport::report.finance_lot_price_edit', [], $language);

        return '<button type="button" class="lot-price-edit" data-url="'.e(ssi_route('ssi.lot.price.update', ['type' => $type, 'line' => (int) $line]))
            .'" data-price="'.(float) $price.'" data-note="'.e($note ? __('localcashierreport::report.'.$note, [], $language) : '')
            .'" title="'.e($label).'" aria-label="'.e($label).'"></button>';
    }

    public static function assertCurrent($current, $shown): void
    {
        abort_if(abs((float) $current - (float) $shown) > .00005, 409, __('localcashierreport::report.finance_lot_price_stale'));
    }

    public function update(int $business, string $type, int $line, array $locations, $user, float $shown, float $price, string $ip): void
    {
        abort_unless(isset(self::PERMISSIONS[$type]) && self::allows($user, $type), 403);
        $price = round($price, 4);
        match ($type) {
            'sell' => $this->updateSale($business, $line, $locations, $user, $shown, $price, $ip),
            'sell_return' => $this->updateReturn($business, $line, $locations, $user, $shown, $price, $ip),
            'stock_adjustment' => $this->updateAdjustment($business, $line, $locations, $user, $shown, $price, $ip),
            default => $this->updateTransfer($business, $type, $line, $locations, $user, $shown, $price, $ip),
        };
    }

    private function updateSale(int $business, int $line, array $locations, $user, float $shown, float $price, string $ip): void
    {
        $row = DB::table('transaction_sell_lines')->where('id', $line)->first(['transaction_id', 'variation_id']);
        abort_unless($row, 404);
        [$sale, $lines] = $this->sales->context($business, (int) $row->variation_id, (int) $row->transaction_id, $locations, $user);
        $target = $lines->firstWhere('id', $line);
        abort_unless($target, 404);
        self::assertCurrent($target->unit_price_inc_tax, $shown);
        // The sale editor works on prices before discount and tax; its version check covers the gap until it locks.
        $prices = $lines->map(fn ($item) => ['id' => $item->id,
            'unit_price' => (int) $item->id === $line ? $this->split($business, $item, $price)['unit_price_before_discount'] : $item->unit_price_before_discount])->all();
        $this->sales->update($business, (int) $row->variation_id, (int) $row->transaction_id, $locations, $user,
            ['cost_version' => $this->sales->version($sale, $lines), 'prices' => $prices], $ip);
    }

    private function updateReturn(int $business, int $line, array $locations, $user, float $shown, float $price, string $ip): void
    {
        DB::transaction(function () use ($business, $line, $locations, $user, $shown, $price, $ip) {
            $return = $this->document($business, 'sell_return', 'transaction_sell_lines', $line, $locations,
                $user->can('access_sell_return') ? null : $user->id)->lockForUpdate()->first();
            abort_unless($return, 404);
            abort_if(($return->zatca_status ?? '') === 'success', 422, 'This invoice has been synced and cannot be edited.');
            $this->assertEditPeriod($return);
            $row = DB::table('transaction_sell_lines')->where('id', $line)->lockForUpdate()->first();
            abort_if($row->parent_sell_line_id === null, 422, __('localcashierreport::report.finance_lot_price_open_document'));
            self::assertCurrent($row->unit_price_inc_tax, $shown);
            DB::table('transaction_sell_lines')->where('id', $line)->update($this->split($business, $row, $price) + ['updated_at' => now()]);
            $delta = (float) $row->quantity * ($price - (float) $row->unit_price_inc_tax);
            $totals = $this->sales->totalsAfterLineChange($business, $return, $delta, false);
            DB::table('transactions')->where('id', $return->id)->update($totals);
            $this->log($return, $user, $ip, 'sell_return', $row, $price, $totals);
            DocumentActivityLog::edited($return, $user, [DocumentActivityLog::price('return_price', $row->variation_id, $this->lotNumber($row->lot_no_line_id), $row->unit_price_inc_tax, $price)]);
        });
    }

    private function updateAdjustment(int $business, int $line, array $locations, $user, float $shown, float $price, string $ip): void
    {
        $id = DB::transaction(function () use ($business, $line, $locations, $user, $shown, $price, $ip) {
            $adjustment = $this->document($business, 'stock_adjustment', 'stock_adjustment_lines', $line, $locations,
                !$user->can('stock_adjustment.view') && $user->can('view_own_stock_adjustment') ? $user->id : null)->lockForUpdate()->first();
            abort_unless($adjustment, 404);
            $this->assertEditPeriod($adjustment);
            $row = DB::table('stock_adjustment_lines')->where('id', $line)->lockForUpdate()->first();
            self::assertCurrent($row->unit_price, $shown);
            DB::table('stock_adjustment_lines')->where('id', $line)->update(['unit_price' => $price, 'updated_at' => now()]);
            $delta = (float) $row->quantity * ($price - (float) $row->unit_price);
            $totals = ['final_total' => round((float) $adjustment->final_total + $delta, 4), 'updated_at' => now()];
            DB::table('transactions')->where('id', $adjustment->id)->update($totals);
            $this->log($adjustment, $user, $ip, 'adjustment', $row, $price, $totals);
            $lot = $row->lot_no_line_id ?: DB::table('transaction_sell_lines_purchase_lines')->where('stock_adjustment_line_id', $line)->value('purchase_line_id');
            DocumentActivityLog::edited($adjustment, $user, [DocumentActivityLog::price('adjustment_price', $row->variation_id, $this->lotNumber($lot), $row->unit_price, $price)]);

            return (int) $adjustment->id;
        });
        event(new StockAdjustmentCreatedOrModified(Transaction::findOrFail($id), 'updated'));
    }

    /** A transfer is two documents: the outgoing line and its receipt always carry the same price. */
    private function updateTransfer(int $business, string $type, int $line, array $locations, $user, float $shown, float $price, string $ip): void
    {
        $id = DB::transaction(function () use ($business, $type, $line, $locations, $user, $shown, $price, $ip) {
            $out = $type === 'sell_transfer';
            $document = $this->document($business, $type, $out ? 'transaction_sell_lines' : 'purchase_lines', $line, $locations,
                !$user->can('stock_transfer.view') && $user->can('stock_transfer.view_own') ? $user->id : null)->first();
            abort_unless($document, 404);
            $source = DB::table('transactions')->where('business_id', $business)->where('type', 'sell_transfer')->where('status', 'final')
                ->where('id', $out ? $document->id : $document->transfer_parent_id)->lockForUpdate()->first();
            $receipts = $source ? DB::table('transactions')->where('business_id', $business)->where('type', 'purchase_transfer')
                ->where('status', 'received')->where('transfer_parent_id', $source->id)->lockForUpdate()->get() : collect();
            abort_unless($receipts->count() === 1, 422, __('localcashierreport::report.finance_lot_price_transfer_unmatched'));
            $receipt = $receipts->first();
            $this->assertEditPeriod($source);

            $sold = DB::table('transaction_sell_lines')->where('transaction_id', $source->id)->orderBy('id')->lockForUpdate()->get();
            $received = DB::table('purchase_lines')->where('transaction_id', $receipt->id)->orderBy('id')->lockForUpdate()->get();
            [$sellLine, $receiptLine] = $this->transferPair($sold, $received, $out, $line);
            self::assertCurrent($out ? $sellLine->unit_price_inc_tax : $receiptLine->purchase_price_inc_tax, $shown);

            DB::table('transaction_sell_lines')->where('id', $sellLine->id)->update(['unit_price_before_discount' => $price,
                'unit_price' => $price, 'unit_price_inc_tax' => $price, 'updated_at' => now()]);
            DB::table('purchase_lines')->where('id', $receiptLine->id)->update(['pp_without_discount' => $price,
                'purchase_price' => $price, 'purchase_price_inc_tax' => $price, 'updated_at' => now()]);
            $delta = (float) $sellLine->quantity * ($price - (float) $sellLine->unit_price_inc_tax);
            // Both totals normally hold the same amount. A receipt that was corrected on its own moves by its own line.
            $receiptDelta = abs((float) $source->final_total - (float) $receipt->final_total) < .0001 ? $delta
                : (float) $receiptLine->quantity * ($price - (float) $receiptLine->purchase_price_inc_tax);
            foreach ([[$source, $sellLine, $delta], [$receipt, $receiptLine, $receiptDelta]] as [$transfer, $row, $change]) {
                $totals = ['total_before_tax' => round((float) $transfer->total_before_tax + $change, 4),
                    'final_total' => round((float) $transfer->final_total + $change, 4), 'updated_at' => now()];
                DB::table('transactions')->where('id', $transfer->id)->update($totals);
                $this->log($transfer, $user, $ip, 'transfer', $row, $price, $totals);
            }
            // Users open a transfer by its sending document, so that is where its history is kept.
            DocumentActivityLog::edited($source, $user, [DocumentActivityLog::price('transfer_price', $receiptLine->variation_id, $receiptLine->lot_number, $sellLine->unit_price_inc_tax, $price)]);

            return (int) $source->id;
        });
        event(new StockTransferCreatedOrModified(Transaction::findOrFail($id), 'updated'));
    }

    /** Pair a transfer line with its counterpart, refusing when the stored lines are ambiguous. */
    private function transferPair($sold, $received, bool $out, int $line): array
    {
        $lots = DB::table('purchase_lines')->whereIn('id', $sold->pluck('lot_no_line_id')->filter()->unique()->all())->pluck('lot_number', 'id');
        // Without a selected lot, use the single lot the stock was taken from when the receipt carries it.
        $allocated = DB::table('transaction_sell_lines_purchase_lines as a')->join('purchase_lines as p', 'p.id', '=', 'a.purchase_line_id')
            ->whereIn('a.sell_line_id', $sold->whereNull('lot_no_line_id')->pluck('id')->all())->get(['a.sell_line_id', 'p.lot_number'])
            ->groupBy('sell_line_id')->map(fn ($rows) => $rows->pluck('lot_number')->unique()->values())->filter(fn ($numbers) => $numbers->count() === 1);
        $sellKey = function ($row) use ($lots, $allocated, $received) {
            $lot = $lots[$row->lot_no_line_id] ?? '';
            $taken = $allocated->get($row->id)[0] ?? '';
            if ($lot === '' && $taken !== '' && $received->contains(fn ($item) => $item->variation_id == $row->variation_id && $item->lot_number === $taken)) $lot = $taken;

            return $row->variation_id.'|'.$lot;
        };
        $receiptKey = fn ($row) => $row->variation_id.'|'.$row->lot_number;
        $own = ($out ? $sold : $received)->firstWhere('id', $line);
        abort_unless($own, 404);
        $key = $out ? $sellKey($own) : $receiptKey($own);
        $sells = $sold->filter(fn ($row) => $sellKey($row) === $key)->values();
        $receipts = $received->filter(fn ($row) => $receiptKey($row) === $key)->values();
        if ($sells->count() > 1 || $receipts->count() > 1) {
            $sameQuantity = fn ($row) => abs((float) $row->quantity - (float) $own->quantity) < .0001;
            $sells = $sells->filter($sameQuantity)->values();
            $receipts = $receipts->filter($sameQuantity)->values();
        }
        // Several candidates are safe only when all prices agree, so pairing them in order cannot mix values up.
        $matched = $sells->isNotEmpty() && $sells->count() === $receipts->count() && ($sells->count() === 1
            || $sells->pluck('unit_price_inc_tax')->concat($receipts->pluck('purchase_price_inc_tax'))
                ->map(fn ($value) => (string) round((float) $value, 4))->unique()->count() === 1);
        abort_unless($matched, 422, __('localcashierreport::report.finance_lot_price_transfer_unmatched'));
        $index = ($out ? $sells : $receipts)->search(fn ($row) => (int) $row->id === $line);

        return [$sells[$index], $receipts[$index]];
    }

    /** Sell line columns for a tax inclusive price, keeping the line's tax rate and discount. */
    private function split(int $business, $line, float $price): array
    {
        $rate = (float) $line->unit_price > 0 ? max(0, (float) $line->item_tax / (float) $line->unit_price) : 0;
        if ((float) $line->unit_price <= 0 && !empty($line->tax_id)) {
            $rate = (float) DB::table('tax_rates')->where('business_id', $business)->where('id', $line->tax_id)->value('amount') / 100;
        }
        $base = round($price / (1 + $rate), 4);
        $discount = (float) $line->line_discount_amount;
        $percentage = $line->line_discount_type === 'percentage';
        abort_if($discount < 0 || ($percentage && $discount >= 100), 422, __('localcashierreport::report.finance_lot_price_open_document'));
        $before = $percentage ? $base / (1 - $discount / 100) : ($line->line_discount_type === 'fixed' ? $base + $discount : $base);

        return ['unit_price_before_discount' => round($before, 4), 'unit_price' => $base, 'item_tax' => round($price - $base, 4), 'unit_price_inc_tax' => $price];
    }

    private function document(int $business, string $type, string $table, int $line, array $locations, ?int $owner)
    {
        return DB::table('transactions')->where('business_id', $business)->where('type', $type)->whereIn('location_id', $locations)
            ->when($type === 'purchase_transfer', fn ($q) => $q->where('status', 'received'))
            ->when($type === 'sell_transfer', fn ($q) => $q->where('status', 'final'))
            ->when($owner !== null, fn ($q) => $q->where('created_by', $owner))
            ->where('id', DB::table($table)->where('id', $line)->value('transaction_id'));
    }

    private function lotNumber($purchaseLine): ?string
    {
        return $purchaseLine ? DB::table('purchase_lines')->where('id', $purchaseLine)->value('lot_number') : null;
    }

    private function assertEditPeriod($document): void
    {
        $days = session('business.transaction_edit_days');
        abort_if($days !== null && Carbon::parse($document->transaction_date)->addDays((int) $days)->lt(today()), 422,
            __('localcashierreport::report.finance_lot_price_edit_period'));
    }

    private function log($document, $user, string $ip, string $kind, $line, float $price, array $totals): void
    {
        SmartStockActionLog::create(['user_id' => $user->id, 'user_name' => $user->username, 'business_id' => $document->business_id, 'location_id' => $document->location_id,
            'module_name' => 'SmartStockInventory', 'table_name' => 'transactions', 'record_id' => $document->id,
            'action_type' => 'update_lot_'.$kind.'_price', 'reference_type' => 'transactions', 'reference_id' => $document->id,
            'old_data' => json_encode(['document' => $document, 'line' => $line]), 'new_data' => json_encode(['line_id' => $line->id, 'price' => $price, 'document' => $totals]),
            'reason' => 'Lot History price update', 'ip_address' => $ip]);
    }
}
