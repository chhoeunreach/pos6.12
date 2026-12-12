{{-- Quick Delete for one line of a purchase/sale details popup opened from SKU history. --}}
<div class="no-print" style="margin-top:4px">
    <button type="button" class="btn btn-xs btn-danger sku-line-delete"
            data-url="{{ \Modules\SmartStockInventory\Support\SkuLineActions::deleteUrl($transaction, $variation, $line->id) }}"
            data-name="{{ $name }}"><i class="fa fa-trash"></i> Quick Delete</button>
</div>
