<?php

namespace Modules\SmartStockInventory\Support;

/**
 * Decides whether a purchase or sale details popup shows the SKU history
 * Quick Add / Quick Delete line buttons, and builds their URLs.
 * The popup must be opened from SKU history (?sku_history=1&sku_variation=ID).
 */
class SkuLineActions
{
    /** The SKU variation id when the buttons apply to this transaction, otherwise null. */
    public static function variation($transaction): ?int
    {
        $request = request();
        $variation = (int) $request->query('sku_variation', 0);
        if (!$request->boolean('sku_history') || $variation <= 0 || empty($transaction)) {
            return null;
        }
        $user = auth()->user();
        $ok = match ($transaction->type ?? null) {
            'purchase' => $transaction->status === 'received' && SkuPermissions::allows($user, 'edit_purchase_lines'),
            'sell' => $transaction->status === 'final' && SkuPermissions::allows($user, 'edit_sale_lines'),
            default => false,
        };

        return $ok ? $variation : null;
    }

    public static function addUrl($transaction, int $variation): string
    {
        return ssi_route($transaction->type === 'purchase' ? 'ssi.sku.purchase_line.store' : 'ssi.sku.sale_line.store',
            ['variation' => $variation, 'transaction' => $transaction->id]);
    }

    public static function deleteUrl($transaction, int $variation, int $line): string
    {
        return ssi_route($transaction->type === 'purchase' ? 'ssi.sku.purchase_line.destroy' : 'ssi.sku.sale_line.destroy',
            ['variation' => $variation, 'transaction' => $transaction->id, 'line' => $line]);
    }
}
