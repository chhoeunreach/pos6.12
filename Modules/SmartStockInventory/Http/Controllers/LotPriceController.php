<?php

namespace Modules\SmartStockInventory\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\SmartStockInventory\Services\LotHistoryPriceService;
use Modules\SmartStockInventory\Support\SkuPermissions;

class LotPriceController extends BaseSmartStockController
{
    public function update(Request $request, LotHistoryPriceService $prices, string $type, int $line)
    {
        $user = $request->user();
        abort_unless(LotHistoryPriceService::allows($user, $type), 403);
        $business = $this->businessId();
        abort_unless(app(ModuleUtil::class)->isSubscribed($business), 403);
        $data = $request->validate([
            'shown_price' => 'required|numeric', 'price' => 'required|numeric|min:0|max:999999999999',
        ]);

        if (in_array($type, LotHistoryPriceService::PURCHASE_TYPES, true)) {
            // Purchase prices already have one editor with its own tax, discount and payment rules.
            // That editor also accepts transfer receipts, which must go through the two-sided transfer update.
            abort_unless(DB::table('purchase_lines as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
                ->where('p.id', $line)->where('t.business_id', $business)->where('t.type', $type)->exists(), 404);
            $costs = app(SkuPurchaseCostController::class);
            $current = $costs->edit($request, 'main', $line)->getData(true);
            LotHistoryPriceService::assertCurrent($current['lots'][0]['purchase_price'], $data['shown_price']);
            $request->merge(['cost_version' => $current['cost_version'], 'prices' => [['id' => $line, 'purchase_price' => $data['price']]]]);

            return $costs->update($request, 'main', $line);
        }
        $prices->update($business, $type, $line, SkuPermissions::locationIds($user, $business), $user,
            (float) $data['shown_price'], (float) $data['price'], (string) $request->ip());

        return response()->json(['success' => true]);
    }
}
