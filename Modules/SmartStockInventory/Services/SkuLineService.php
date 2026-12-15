<?php

namespace Modules\SmartStockInventory\Services;

use App\Events\PurchaseCreatedOrModified;
use App\Events\SellCreatedOrModified;
use App\Services\DocumentActivityLog;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\SmartStockInventory\Models\SmartStockActionLog;

/**
 * Quick add / quick delete of single lines on a sale or purchase, from the SKU history popups.
 * Every action runs in one database transaction: stock, lot mapping, invoice totals,
 * payment status and the accounting events move together or not at all.
 */
class SkuLineService
{
    public function __construct(
        private SkuSalePriceService $sales,
        private ProductUtil $productUtil,
        private TransactionUtil $transactionUtil
    ) {
    }

    // ---------------------------------------------------------------- purchases

    /** A received purchase this user may edit, with its lines. */
    public function editablePurchase(int $business, int $transaction, array $locations, $user, bool $lock = false): array
    {
        abort_unless($user->can('stock_inventory.view') && $user->can('purchase.update'), 403);
        $query = DB::table('transactions')->where('business_id', $business)->whereIn('location_id', $locations)
            ->where('type', 'purchase')->where('id', $transaction);
        $purchase = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($purchase, 404);
        abort_unless($purchase->status === 'received', 422, 'Only received purchases can be changed here. Use Edit Purchase for ordered or pending purchases.');
        $days = session('business.transaction_edit_days');
        abort_if($days !== null && Carbon::parse($purchase->transaction_date)->addDays((int) $days)->lt(today()), 422, 'The purchase is outside the allowed editing period.');
        abort_if(DB::table('transactions')->where('business_id', $business)->where('type', 'purchase_return')
            ->where('return_parent_id', $transaction)->exists(), 422, 'This purchase has a return. Edit the purchase and its return together.');
        $query = DB::table('purchase_lines')->where('transaction_id', $transaction)->orderBy('id');

        return [$purchase, ($lock ? $query->lockForUpdate() : $query)->get()];
    }

    public function addPurchaseLine(int $business, int $variation, int $transaction, array $locations, $user, array $data, string $ip): void
    {
        DB::transaction(function () use ($business, $variation, $transaction, $locations, $user, $data, $ip) {
            [$purchase, $lines] = $this->editablePurchase($business, $transaction, $locations, $user, true);
            $template = $lines->firstWhere('variation_id', $variation);
            abort_unless($template, 404, 'This purchase has no line of this SKU to copy.');
            $qty = round((float) $data['quantity'], 4);
            $this->assertWholeUnits((int) $template->product_id, $qty);

            $before = round((float) $data['unit_price'], 4);
            $discount = (float) ($template->discount_percent ?? 0);
            $rate = (float) $template->purchase_price > 0 ? max(0, (float) $template->purchase_price_inc_tax / (float) $template->purchase_price - 1) : 0;
            if ((float) $template->purchase_price <= 0 && !empty($template->tax_id)) {
                $rate = (float) DB::table('tax_rates')->where('business_id', $business)->where('id', $template->tax_id)->value('amount') / 100;
            }
            $base = round($before * (1 - $discount / 100), 4);
            $incTax = round($base * (1 + $rate), 4);
            $line = [
                'transaction_id' => $transaction, 'product_id' => $template->product_id, 'variation_id' => $variation,
                'quantity' => $qty, 'pp_without_discount' => $before, 'discount_percent' => $discount,
                'purchase_price' => $base, 'purchase_price_inc_tax' => $incTax, 'item_tax' => round($incTax - $base, 4),
                'tax_id' => $template->tax_id, 'lot_number' => ($data['lot_number'] ?? '') !== '' ? $data['lot_number'] : null,
                'exp_date' => $data['exp_date'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ];
            $lineId = DB::table('purchase_lines')->insertGetId($line);
            $this->productUtil->updateProductQuantity($purchase->location_id, $template->product_id, $variation, $qty, 0, null, false);

            $updates = $this->purchaseTotalsAfterLineChange($business, $purchase, $qty * $incTax);
            DB::table('transactions')->where('id', $transaction)->update($updates);
            $model = Transaction::findOrFail($transaction);
            // Sales made while stock was short get their lots from the new line, as on a normal purchase.
            $this->productUtil->adjustStockOverSelling($model);
            $this->log($user, $business, $purchase, 'add_sku_purchase_line', ['purchase' => $purchase],
                ['purchase' => $updates, 'line' => $line + ['id' => $lineId]], $data['reason'], $ip);
            PurchaseCreatedOrModified::dispatch($model);
        });
    }

    /**
     * Deletes a purchase line.
     *  - mode 'whole':  delete it; only when nothing from it is used.
     *  - mode 'unsold': keep the used quantity on the line and remove only the unsold rest.
     *  - mode 'move':   move its sales/adjustments to another lot of the same SKU at the same
     *                   location ($targetLine), then delete it. For a line bought by mistake
     *                   whose sale really came from another lot.
     * When the whole line cannot be deleted, a 422 JSON response lists the options that can.
     */
    public function deletePurchaseLine(int $business, int $transaction, int $lineId, array $locations, $user, string $reason, string $ip, string $mode = 'whole', ?int $targetLine = null): void
    {
        DB::transaction(function () use ($business, $transaction, $lineId, $locations, $user, $reason, $ip, $mode, $targetLine) {
            [$purchase, $lines] = $this->editablePurchase($business, $transaction, $locations, $user, true);
            $line = $lines->firstWhere('id', $lineId);
            abort_unless($line, 404);
            abort_if(!empty($line->purchase_order_line_id) || !empty($line->purchase_requisition_line_id), 422,
                'This line comes from a purchase order. Use Edit Purchase to change it.');
            $used = [
                'sold' => (float) $line->quantity_sold, 'adjusted' => (float) $line->quantity_adjusted,
                'returned' => (float) $line->quantity_returned, 'used in production' => (float) ($line->mfg_quantity_used ?? 0),
            ];
            $usedText = collect($used)->filter(fn ($qty) => $qty > 0)->map(fn ($qty, $what) => (float) $qty . ' ' . $what)->implode(', ');
            $usedQty = round(array_sum($used), 4);
            $unsold = round((float) $line->quantity - $usedQty, 4);
            $lastLine = $lines->count() < 2;

            if ($usedQty <= 0) {
                abort_if($mode !== 'whole', 422, 'Nothing from this line is used. Delete the whole line instead.');
                abort_if($lastLine, 422, 'This is the only line on the purchase. Delete the whole purchase instead.');
                abort_if(DB::table('transaction_sell_lines_purchase_lines')->where('purchase_line_id', $lineId)->exists()
                    || DB::table('transaction_sell_lines')->where('lot_no_line_id', $lineId)->exists()
                    || DB::table('stock_adjustment_lines')->where('lot_no_line_id', $lineId)->exists(), 422,
                    'Cannot delete: stock from this line is linked to a sale, adjustment or transfer.');
                $this->removePurchaseLine($business, $purchase, $line, $user, $reason, $ip, 'delete_sku_purchase_line', []);

                return;
            }

            if ($mode === 'unsold') {
                abort_if($unsold <= 0, 422, 'All of this line is already used (' . $usedText . '); there is no unsold quantity to remove.');
                $this->reducePurchaseLineToUsed($business, $purchase, $line, $usedQty, $unsold, $user, $reason, $ip);

                return;
            }

            [$moveBlock, $allocations] = $this->movableAllocations($line);
            $candidates = $moveBlock === null && !$lastLine ? $this->moveTargets($purchase, $line, (float) $allocations->sum('quantity'), $allocations->pluck('used_at')->filter()->min()) : collect();

            if ($mode === 'move') {
                abort_if($lastLine, 422, 'This is the only line on the purchase. Delete the whole purchase instead.');
                abort_if($moveBlock !== null, 422, $moveBlock);
                $target = $candidates->firstWhere('id', (int) $targetLine);
                abort_unless($target, 422, 'Choose another lot of this SKU at this location that still has enough unsold stock.');
                $this->moveAllocationsAndRemove($business, $purchase, $line, $target, $allocations, $user, $reason, $ip);

                return;
            }

            $message = 'Cannot delete the whole line: ' . $usedText . ' from it already.';
            $options = [];
            if ($unsold > 0) {
                $options[] = 'remove only the ' . (float) $unsold . ' unsold';
            }
            if ($candidates->isNotEmpty()) {
                $options[] = 'move the ' . (float) $allocations->sum('quantity') . ' used to another lot and delete the line';
            }
            if ($options) {
                $message .= ' You can ' . implode(', or ', $options) . '.';
            } else {
                // Each block reason already says what to do next; only the generic cases need the hint.
                $message .= ' ' . ($moveBlock ?? (($lastLine ? 'It is the only line on the purchase.' : 'No other lot of this SKU at this location, received before that sale/transfer, has enough unsold stock to take it over.')
                    . ' Delete or edit those transactions first.'));
            }
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'success' => false, 'message' => $message,
                'unsold_qty' => $unsold > 0 ? $unsold : null,
                'move_qty' => $candidates->isNotEmpty() ? (float) $allocations->sum('quantity') : null,
                'move_targets' => $candidates->map(fn ($c) => ['id' => (int) $c->id, 'label' => $c->label])->values()->all(),
            ] + $this->fixGuide($purchase, $line, $allocations, $candidates->isNotEmpty(), $unsold), 422));
        });
    }

    /**
     * The lot allocations (sales and adjustments) of a line, or the reason they cannot be moved.
     * Returns [?string $block, Collection $allocations].
     */
    private function movableAllocations($line): array
    {
        if ((float) $line->quantity_returned > 0) {
            return ['Part of this line was returned to the supplier. Edit the purchase return first.', collect()];
        }
        if ((float) ($line->mfg_quantity_used ?? 0) > 0) {
            return ['Part of this line was used in production. Edit the production first.', collect()];
        }
        $rows = DB::table('transaction_sell_lines_purchase_lines as tsp')
            ->leftJoin('transaction_sell_lines as sl', 'sl.id', '=', 'tsp.sell_line_id')
            ->leftJoin('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->leftJoin('stock_adjustment_lines as sal', 'sal.id', '=', 'tsp.stock_adjustment_line_id')
            ->leftJoin('transactions as at', 'at.id', '=', 'sal.transaction_id')
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('tsp.purchase_line_id', $line->id)->lockForUpdate()
            ->get(['tsp.*', 'sl.lot_no_line_id as sell_lot', 't.type as sell_type', 't.id as sell_transaction_id', 't.ref_no as sell_ref', 't.invoice_no',
                'c.name as contact_name', 'at.id as adjustment_transaction_id', 'at.ref_no as adjustment_ref',
                DB::raw('COALESCE(t.transaction_date, at.transaction_date) as used_at')]);
        if ($rows->contains(fn ($row) => (float) $row->qty_returned > 0)) {
            return ['A sale from this line was returned. Edit that sale return first.', $rows];
        }
        $sold = (float) $rows->whereNotNull('sell_line_id')->sum('quantity');
        $adjusted = (float) $rows->whereNotNull('stock_adjustment_line_id')->sum('quantity');
        if (abs($sold - (float) $line->quantity_sold) > 0.0001 || abs($adjusted - (float) $line->quantity_adjusted) > 0.0001) {
            return ['Its sold/adjusted counters do not match its stock links. Run the stock fix for this product first.', $rows];
        }

        return [null, $rows];
    }

    /**
     * What a refused delete is linked to, and how to fix it: the transactions holding this line's stock
     * (with links), plain steps, and in-stock lots that were left out because they arrived later.
     */
    private function fixGuide($purchase, $line, $allocations, bool $canMove, float $unsold): array
    {
        $links = $allocations->map(function ($row) {
            $date = substr((string) $row->used_at, 0, 16);
            if ($row->sell_type === 'sell') {
                return ['kind' => 'sale', 'label' => 'Sale ' . ($row->invoice_no ?: '#' . $row->sell_transaction_id) . ($row->contact_name ? ' - ' . $row->contact_name : '') . ' (' . $date . '), qty ' . (float) $row->quantity,
                    'url' => ssi_url('/sells/' . $row->sell_transaction_id . '/edit'), 'action' => 'Edit sale'];
            }
            if ($row->sell_type === 'sell_transfer') {
                return ['kind' => 'transfer', 'label' => 'Stock transfer ' . ($row->sell_ref ?: '#' . $row->sell_transaction_id) . ' (' . $date . '), qty ' . (float) $row->quantity,
                    'url' => ssi_url('/stock-transfers/' . $row->sell_transaction_id . '/edit'), 'action' => 'Edit transfer'];
            }

            return ['kind' => 'adjustment', 'label' => 'Stock adjustment ' . ($row->adjustment_ref ?: '#' . $row->adjustment_transaction_id) . ' (' . $date . '), qty ' . (float) $row->quantity,
                'url' => ssi_url('/stock-adjustments'), 'action' => 'Open adjustments'];
        })->unique('label')->values();

        $steps = [];
        if ($canMove) {
            $steps[] = 'If this line was bought by mistake and the stock really came from another lot: choose that lot below and click "Move & delete line".';
        }
        if ($unsold > 0) {
            $steps[] = 'If only part of the quantity is extra: click "Remove unsold only". The sold part stays on this line.';
        }
        if ($links->contains('kind', 'sale')) {
            $steps[] = 'If the sale was entered with the wrong product (for example it should be another SKU): open the sale, change that line to the right product, save, then delete this line again.';
            $steps[] = 'If the sale did not really happen: delete the sale (or make a sale return), then delete this line again.';
            if (!$canMove) {
                $steps[] = 'If the customer really got this product from another purchase that is not entered yet: add that purchase first, then delete this line and choose the new lot.';
            }
        }
        if ($links->contains('kind', 'transfer')) {
            $steps[] = 'If the transfer is wrong: edit or delete the transfer, then delete this line again.';
        }
        if ($links->contains('kind', 'adjustment')) {
            $steps[] = 'If the stock adjustment is wrong: delete that adjustment, then delete this line again.';
        }
        if ($links->isEmpty() && !$canMove && $unsold <= 0) {
            $steps[] = 'Use Edit Purchase for this line, or fix the related return / production first.';
        }

        // In-stock lots that were left out because they arrived after the sale/transfer (often the same unit coming back).
        $usedAt = $allocations->pluck('used_at')->filter()->min();
        $late = $usedAt === null ? collect() : $this->moveTargets($purchase, $line, 0.001)
            ->filter(fn ($lot) => $lot->free > 0.0001 && (string) $lot->transaction_date > (string) $usedAt)->values();
        if ($late->isNotEmpty()) {
            $steps[] = 'Lots received after ' . substr((string) $usedAt, 0, 16) . ' cannot be used: stock cannot leave before it arrives. If one of them is this same unit coming back (for example a transfer back), this line is a real unit and should not be deleted.';
        }

        return ['links' => $links->all(), 'steps' => $steps,
            'late_lots' => $late->map(fn ($lot) => $lot->label . ' - received ' . substr((string) $lot->transaction_date, 0, 16))->all()];
    }

    /**
     * Other received lots of the same SKU at the purchase location that can take $qty more. Oldest first.
     * Only lots received on or before $usedAt (the earliest sale/transfer/adjustment being moved): stock cannot
     * leave before it arrived - e.g. a unit transferred away and later transferred back is not a valid source.
     */
    private function moveTargets($purchase, $line, float $qty, ?string $usedAt = null)
    {
        return DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $purchase->business_id)->where('t.location_id', $purchase->location_id)
            ->where('t.status', 'received')->whereIn('t.type', ['purchase', 'opening_stock', 'production_purchase', 'purchase_transfer'])
            ->where('pl.variation_id', $line->variation_id)->where('pl.id', '!=', $line->id)
            ->when($usedAt !== null, fn ($q) => $q->where('t.transaction_date', '<=', $usedAt))
            ->orderBy('t.transaction_date')->orderBy('pl.id')->lockForUpdate()
            ->get(['pl.*', 't.ref_no', 't.type as receipt_type', 't.transaction_date'])
            ->map(function ($row) {
                $free = (float) $row->quantity - (float) $row->quantity_sold - (float) $row->quantity_adjusted - (float) $row->quantity_returned - (float) ($row->mfg_quantity_used ?? 0);
                $row->free = $free;
                $row->label = ($row->lot_number ? 'Lot ' . $row->lot_number : 'Line #' . $row->id) . ' - ' . ($row->ref_no ?: ucfirst(str_replace('_', ' ', $row->receipt_type)))
                    . ' (' . substr((string) $row->transaction_date, 0, 10) . '), ' . round($free, 4) . ' unsold';

                return $row;
            })->filter(fn ($row) => $row->free + 0.00001 >= $qty)->values();
    }

    private function moveAllocationsAndRemove(int $business, $purchase, $line, $target, $allocations, $user, string $reason, string $ip): void
    {
        $sold = (float) $allocations->whereNotNull('sell_line_id')->sum('quantity');
        $adjusted = (float) $allocations->whereNotNull('stock_adjustment_line_id')->sum('quantity');
        DB::table('transaction_sell_lines_purchase_lines')->whereIn('id', $allocations->pluck('id'))->update(['purchase_line_id' => $target->id, 'updated_at' => now()]);
        // A transfer that picked this lot copied its lot number/expiry to the receiving branch: copy the new lot's instead.
        // The transfer price was entered by the user, so no cost changes.
        $allocations->where('sell_type', 'sell_transfer')->filter(fn ($row) => (int) $row->sell_lot === (int) $line->id)
            ->pluck('sell_transaction_id')->unique()->each(function ($sellTransfer) use ($line, $target) {
                DB::table('purchase_lines')->where('variation_id', $line->variation_id)
                    ->whereIn('transaction_id', DB::table('transactions')->where('type', 'purchase_transfer')->where('transfer_parent_id', $sellTransfer)->pluck('id'))
                    ->when($line->lot_number === null, fn ($q) => $q->whereNull('lot_number'), fn ($q) => $q->where('lot_number', $line->lot_number))
                    ->when($line->exp_date === null, fn ($q) => $q->whereNull('exp_date'), fn ($q) => $q->where('exp_date', $line->exp_date))
                    ->update(['lot_number' => $target->lot_number, 'exp_date' => $target->exp_date, 'updated_at' => now()]);
            });
        DB::table('transaction_sell_lines')->where('lot_no_line_id', $line->id)->update(['lot_no_line_id' => $target->id]);
        DB::table('stock_adjustment_lines')->where('lot_no_line_id', $line->id)->update(['lot_no_line_id' => $target->id]);
        DB::table('purchase_lines')->where('id', $target->id)->update([
            'quantity_sold' => DB::raw('quantity_sold + ' . $sold), 'quantity_adjusted' => DB::raw('quantity_adjusted + ' . $adjusted), 'updated_at' => now(),
        ]);
        DB::table('purchase_lines')->where('id', $line->id)->update(['quantity_sold' => 0, 'quantity_adjusted' => 0]);

        $this->removePurchaseLine($business, $purchase, $line, $user, $reason, $ip, 'move_and_delete_sku_purchase_line', [
            'moved_to_line' => (int) $target->id, 'moved_to' => $target->label, 'moved_sold' => $sold, 'moved_adjusted' => $adjusted,
            'moved_links' => $allocations->map(fn ($row) => ['tsp' => $row->id, 'type' => $row->sell_type ?: 'stock_adjustment', 'transaction' => $row->sell_transaction_id, 'ref' => $row->sell_ref ?: $row->invoice_no])->values()->all(),
        ]);
        // The moved sales now take their cost from the new lot.
        $allocations->where('sell_type', 'sell')->pluck('sell_transaction_id')->unique()->each(fn ($id) => SellCreatedOrModified::dispatch(Transaction::findOrFail($id)));
    }

    /** Deletes the line, takes its quantity off stock and updates the purchase totals. */
    private function removePurchaseLine(int $business, $purchase, $line, $user, string $reason, string $ip, string $action, array $extra): void
    {
        $inStock = DB::table('variation_location_details')->where('variation_id', $line->variation_id)
            ->where('location_id', $purchase->location_id)->lockForUpdate()->value('qty_available');
        abort_if($inStock !== null && (float) $inStock + 0.00001 < (float) $line->quantity, 422,
            'Only ' . (float) $inStock . ' in stock at this location, so this line of ' . (float) $line->quantity . ' cannot be removed.');

        DB::table('purchase_lines')->where('id', $line->id)->delete();
        $this->productUtil->updateProductQuantity($purchase->location_id, $line->product_id, $line->variation_id, 0, (float) $line->quantity, null, false);
        $updates = $this->purchaseTotalsAfterLineChange($business, $purchase, -(float) $line->quantity * (float) $line->purchase_price_inc_tax);
        DB::table('transactions')->where('id', $purchase->id)->update($updates);
        $this->log($user, $business, $purchase, $action, ['purchase' => $purchase, 'line' => $line], ['purchase' => $updates] + $extra, $reason, $ip);
        PurchaseCreatedOrModified::dispatch(Transaction::findOrFail($purchase->id));
    }

    private function reducePurchaseLineToUsed(int $business, $purchase, $line, float $usedQty, float $unsold, $user, string $reason, string $ip): void
    {
        $inStock = DB::table('variation_location_details')->where('variation_id', $line->variation_id)
            ->where('location_id', $purchase->location_id)->lockForUpdate()->value('qty_available');
        abort_if($inStock !== null && (float) $inStock + 0.00001 < $unsold, 422,
            'Only ' . (float) $inStock . ' in stock at this location, so the ' . (float) $unsold . ' unsold cannot be removed.');

        DB::table('purchase_lines')->where('id', $line->id)->update(['quantity' => $usedQty, 'updated_at' => now()]);
        $this->productUtil->updateProductQuantity($purchase->location_id, $line->product_id, $line->variation_id, 0, $unsold, null, false);
        $updates = $this->purchaseTotalsAfterLineChange($business, $purchase, -$unsold * (float) $line->purchase_price_inc_tax);
        DB::table('transactions')->where('id', $purchase->id)->update($updates);
        $this->log($user, $business, $purchase, 'reduce_sku_purchase_line', ['purchase' => $purchase, 'line' => $line],
            ['purchase' => $updates, 'line_quantity' => $usedQty, 'removed_unsold' => $unsold], $reason, $ip);
        PurchaseCreatedOrModified::dispatch(Transaction::findOrFail($purchase->id));
    }

    /**
     * New purchase totals after line subtotals (incl. item tax) changed by $delta. Matches the purchase
     * screen: total_before_tax is the sum of line totals incl. item tax; discount and order tax apply to it;
     * shipping and additional expenses are kept as they are.
     */
    public function purchaseTotalsAfterLineChange(int $business, $purchase, float $delta): array
    {
        $oldSubtotal = (float) $purchase->total_before_tax;
        $subtotal = round($oldSubtotal + $delta, 4);
        $discountFor = fn ($amount) => $purchase->discount_type === 'percentage' ? $amount * (float) $purchase->discount_amount / 100 : (float) $purchase->discount_amount;
        $oldDiscount = $discountFor($oldSubtotal);
        $discount = $discountFor($subtotal);
        abort_if($subtotal - $discount < -.00001, 422, 'The purchase total would fall below its discount.');
        $oldTaxable = $oldSubtotal - $oldDiscount;
        $rate = $oldTaxable > 0 ? (float) $purchase->tax_amount / $oldTaxable : 0;
        if ($oldTaxable <= 0 && !empty($purchase->tax_id)) {
            $rate = (float) DB::table('tax_rates')->where('business_id', $business)->where('id', $purchase->tax_id)->value('amount') / 100;
        }
        $tax = round(($subtotal - $discount) * $rate, 4);
        $final = round((float) $purchase->final_total + ($subtotal - $oldSubtotal) - ($discount - $oldDiscount) + ($tax - (float) $purchase->tax_amount), 4);
        abort_if($final < 0, 422, 'The purchase total cannot be negative.');

        return ['total_before_tax' => $subtotal, 'tax_amount' => $tax, 'final_total' => $final,
            'payment_status' => $this->paymentStatus((int) $purchase->id, $final), 'updated_at' => now()];
    }

    // ---------------------------------------------------------------- sales

    public function addSaleLine(int $business, int $variation, int $transaction, array $locations, $user, array $data, string $ip): void
    {
        DB::transaction(function () use ($business, $variation, $transaction, $locations, $user, $data, $ip) {
            [$sale, $lines] = $this->sales->editableSale($business, $transaction, $locations, $user, true);
            $template = $lines->first(fn ($line) => (int) $line->variation_id === $variation && $line->parent_sell_line_id === null);
            abort_unless($template, 404, 'This sale has no line of this SKU to copy.');
            abort_if(DB::table('products')->where('id', $template->product_id)->value('type') === 'combo', 422, 'Combo products cannot be added here. Use Edit Sale.');
            $qty = round((float) $data['quantity'], 4);

            $price = round((float) $data['unit_price'], 4);
            $discount = (float) $template->line_discount_amount;
            $base = $template->line_discount_type === 'percentage' ? $price * (1 - $discount / 100)
                : ($template->line_discount_type === 'fixed' ? $price - $discount : $price);
            abort_if($base < 0, 422, 'Unit price must cover the line discount copied from the existing line.');
            $rate = (float) $template->unit_price > 0 ? max(0, (float) $template->item_tax / (float) $template->unit_price) : 0;
            if ((float) $template->unit_price <= 0 && !empty($template->tax_id)) {
                $rate = (float) DB::table('tax_rates')->where('business_id', $business)->where('id', $template->tax_id)->value('amount') / 100;
            }
            $base = round($base, 4);
            $tax = round($base * $rate, 4);
            $line = TransactionSellLine::create([
                'transaction_id' => $transaction, 'product_id' => $template->product_id, 'variation_id' => $variation,
                'quantity' => $qty, 'unit_price_before_discount' => $price, 'unit_price' => $base,
                'line_discount_type' => $template->line_discount_type, 'line_discount_amount' => $discount,
                'item_tax' => $tax, 'tax_id' => $template->tax_id, 'unit_price_inc_tax' => round($base + $tax, 4),
            ]);
            $this->productUtil->decreaseProductQuantity($template->product_id, $variation, $sale->location_id, $qty);

            $updates = $this->sales->totalsAfterLineChange($business, $sale, $qty * (float) $line->unit_price_inc_tax);
            DB::table('transactions')->where('id', $transaction)->update($updates);
            $model = Transaction::findOrFail($transaction);
            // Same lot allocation (FIFO, overselling and expiry rules) as editing the sale.
            $this->transactionUtil->adjustMappingPurchaseSell('final', $model, $this->mappingBusiness($business, (int) $sale->location_id), []);
            $this->log($user, $business, $sale, 'add_sku_sale_line', ['sale' => $sale], ['sale' => $updates, 'line' => $line->toArray()], $data['reason'], $ip);
            SellCreatedOrModified::dispatch($model);
        });
    }

    public function deleteSaleLine(int $business, int $transaction, int $lineId, array $locations, $user, string $reason, string $ip): void
    {
        DB::transaction(function () use ($business, $transaction, $lineId, $locations, $user, $reason, $ip) {
            [$sale, $lines] = $this->sales->editableSale($business, $transaction, $locations, $user, true);
            $line = $lines->firstWhere('id', $lineId);
            abort_unless($line && $line->parent_sell_line_id === null, 404);
            abort_if($lines->whereNull('parent_sell_line_id')->count() < 2, 422, 'This is the only line on the sale. Delete the whole sale instead.');
            abort_if($lines->contains(fn ($row) => (int) $row->parent_sell_line_id === $lineId), 422, 'This line has combo items or modifiers. Use Edit Sale to remove it.');

            // Core order, as when a line is removed in Edit Sale: delete and restock, then release its lots.
            $this->transactionUtil->deleteSellLines([$lineId], $sale->location_id, true);
            $updates = $this->sales->totalsAfterLineChange($business, $sale, -(float) $line->quantity * (float) $line->unit_price_inc_tax);
            DB::table('transactions')->where('id', $transaction)->update($updates);
            $model = Transaction::findOrFail($transaction);
            $this->transactionUtil->adjustMappingPurchaseSell('final', $model, $this->mappingBusiness($business, (int) $sale->location_id), [$lineId]);
            $this->log($user, $business, $sale, 'delete_sku_sale_line', ['sale' => $sale, 'line' => $line], ['sale' => $updates], $reason, $ip);
            SellCreatedOrModified::dispatch($model);
        });
    }

    // ---------------------------------------------------------------- helpers

    private function mappingBusiness(int $business, int $location): array
    {
        $row = DB::table('business')->where('id', $business)->first(['accounting_method', 'pos_settings']);
        $settings = is_string($row->pos_settings ?? null) ? json_decode($row->pos_settings, true) : (array) ($row->pos_settings ?? []);

        return ['id' => $business, 'accounting_method' => $row->accounting_method ?? 'fifo', 'location_id' => $location,
            'pos_settings' => $settings ?: [], 'repair_sale_lot_counters' => true];
    }

    private function assertWholeUnits(int $product, float $qty): void
    {
        $allowDecimal = DB::table('products as p')->join('units as u', 'u.id', '=', 'p.unit_id')->where('p.id', $product)->value('u.allow_decimal');
        abort_if($allowDecimal !== null && !(int) $allowDecimal && abs($qty - round($qty)) > 0.0001, 422, 'This product requires a whole-unit quantity.');
    }

    private function paymentStatus(int $transaction, float $final): string
    {
        $paid = (float) DB::table('transaction_payments')->where('transaction_id', $transaction)
            ->selectRaw('COALESCE(SUM(CASE WHEN is_return = 0 THEN amount ELSE -amount END), 0) as paid')->value('paid');

        return $final <= $paid ? 'paid' : ($paid > 0 ? 'partial' : 'due');
    }

    private function log($user, int $business, $transaction, string $action, array $old, array $new, string $reason, string $ip): void
    {
        SmartStockActionLog::create(['user_id' => $user->id, 'user_name' => $user->username, 'business_id' => $business,
            'location_id' => $transaction->location_id, 'module_name' => 'SmartStockInventory', 'table_name' => 'transactions',
            'record_id' => $transaction->id, 'action_type' => $action, 'reference_type' => 'transactions', 'reference_id' => $transaction->id,
            'old_data' => json_encode($old), 'new_data' => json_encode($new), 'reason' => $reason, 'ip_address' => $ip]);
        $line = (object) ($new['line'] ?? $old['line'] ?? []);
        $lot = $line->lot_number ?? (!empty($line->lot_no_line_id) ? DB::table('purchase_lines')->where('id', $line->lot_no_line_id)->value('lot_number') : null);
        $quantity = isset($new['line_quantity']) ? DocumentActivityLog::number($line->quantity).' → '.DocumentActivityLog::number($new['line_quantity'])
            : DocumentActivityLog::number($line->quantity ?? 0);
        DocumentActivityLog::edited($transaction, $user, [
            DocumentActivityLog::line(ucfirst(str_replace(['_sku', '_'], ['', ' '], $action)), $line->variation_id ?? null, $lot).' · Qty '.$quantity,
            $reason,
        ]);
    }
}
