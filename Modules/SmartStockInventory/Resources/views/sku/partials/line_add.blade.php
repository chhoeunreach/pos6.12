{{-- Quick Add: one more line of the SKU being viewed, priced like its existing line on this transaction. --}}
@php
    $isPurchase = $transaction->type === 'purchase';
    $lineCollection = $isPurchase ? $transaction->purchase_lines : $transaction->sell_lines;
    $templateLine = $lineCollection->first(fn ($row) => (int) $row->variation_id === (int) $variation && ($isPurchase || $row->parent_sell_line_id === null));
@endphp
@if($templateLine)
    <div class="no-print text-right" style="margin:-10px 0 10px">
        <button type="button" class="btn btn-sm btn-success sku-line-add"
                data-url="{{ \Modules\SmartStockInventory\Support\SkuLineActions::addUrl($transaction, $variation) }}"
                data-kind="{{ $isPurchase ? 'purchase' : 'sale' }}"
                data-name="{{ $templateLine->product->name ?? '' }}{{ !empty($templateLine->variations->sub_sku) ? ' (' . $templateLine->variations->sub_sku . ')' : '' }}"
                data-price="{{ (float) ($isPurchase ? $templateLine->pp_without_discount : $templateLine->unit_price_before_discount) }}"
                data-unit="{{ $templateLine->product->unit->short_name ?? '' }}">
            <i class="fa fa-plus"></i> Quick Add {{ $isPurchase ? 'Purchase' : 'Sale' }} Line
        </button>
    </div>
@endif
