<?php

namespace Modules\SmartStockInventory\Http\Controllers;

use App\Exceptions\PurchaseSellMismatch;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Modules\SmartStockInventory\Services\SkuLineService;
use Modules\SmartStockInventory\Support\SkuPermissions;

/** Quick Add / Quick Delete of single sale and purchase lines from the SKU history popups. */
class SkuLineController extends BaseSmartStockController
{
    protected function permittedLocationIds(int $businessId): array
    {
        return SkuPermissions::locationIds($this->currentUser(), $businessId);
    }

    public function storePurchaseLine(Request $request, SkuLineService $lines, int $variation, int $transaction)
    {
        $data = $this->validated($request, true);

        return $this->run(fn () => $lines->addPurchaseLine($this->businessId(), $variation, $transaction,
            $this->permittedLocationIds($this->businessId()), $request->user(), $data, (string) $request->ip()), 'Purchase line added.');
    }

    public function destroyPurchaseLine(Request $request, SkuLineService $lines, int $variation, int $transaction, int $line)
    {
        $data = $request->validate([
            'reason' => 'required|string|max:500', 'mode' => 'nullable|in:whole,unsold,move',
            'target_line' => 'required_if:mode,move|nullable|integer',
        ]);
        $mode = $data['mode'] ?? 'whole';
        $messages = ['whole' => 'Purchase line deleted.', 'unsold' => 'Unsold quantity removed from the purchase line.', 'move' => 'Used stock moved to the chosen lot and the line deleted.'];

        return $this->run(fn () => $lines->deletePurchaseLine($this->businessId(), $transaction, $line,
            $this->permittedLocationIds($this->businessId()), $request->user(), $data['reason'], (string) $request->ip(),
            $mode, isset($data['target_line']) ? (int) $data['target_line'] : null), $messages[$mode]);
    }

    public function storeSaleLine(Request $request, SkuLineService $lines, int $variation, int $transaction)
    {
        $data = $this->validated($request, false);

        return $this->run(fn () => $lines->addSaleLine($this->businessId(), $variation, $transaction,
            $this->permittedLocationIds($this->businessId()), $request->user(), $data, (string) $request->ip()), 'Sale line added.');
    }

    public function destroySaleLine(Request $request, SkuLineService $lines, int $variation, int $transaction, int $line)
    {
        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];

        return $this->run(fn () => $lines->deleteSaleLine($this->businessId(), $transaction, $line,
            $this->permittedLocationIds($this->businessId()), $request->user(), $reason, (string) $request->ip()), 'Sale line deleted.');
    }

    private function validated(Request $request, bool $purchase): array
    {
        return $request->validate(array_merge([
            'quantity' => 'required|numeric|gt:0|max:999999999',
            'unit_price' => 'required|numeric|min:0|max:999999999999',
            'reason' => 'required|string|max:500',
        ], $purchase ? ['lot_number' => 'nullable|string|max:191', 'exp_date' => 'nullable|date'] : []));
    }

    private function run(callable $action, string $message)
    {
        abort_unless(app(ModuleUtil::class)->isSubscribed($this->businessId()), 403);
        try {
            $action();
        } catch (PurchaseSellMismatch $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'msg' => $message]);
    }
}
