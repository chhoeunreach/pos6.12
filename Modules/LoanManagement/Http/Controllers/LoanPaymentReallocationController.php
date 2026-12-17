<?php

namespace Modules\LoanManagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\LoanManagement\Services\LoanPaymentReallocationService;

/**
 * "Re-spread payments into the schedule": preview first, then apply.
 */
class LoanPaymentReallocationController extends Controller
{
    public function __construct(protected LoanPaymentReallocationService $service)
    {
    }

    public function preview(int $loan)
    {
        return view('loanmanagement::loans.partials.reallocate_modal', [
            'plan' => $this->service->plan($loan),
        ]);
    }

    public function apply(Request $request, int $loan)
    {
        $validated = $request->validate([
            'expected_balance_after' => 'required|numeric',
        ]);

        $isKhmer = session('user.language', config('app.locale')) === 'km';
        $text = fn ($en, $km) => $isKhmer ? $km : $en;

        try {
            $result = $this->service->apply($loan, (float) $validated['expected_balance_after']);
        } catch (\Throwable $e) {
            Log::error('Loan payment reallocation failed', ['loan_id' => $loan, 'error' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]);

            return response()->json([
                'success' => false,
                'message' => $text('Could not re-spread the payments. Nothing was changed.', 'មិនអាចចែកការបង់ឡើងវិញបានទេ។ គ្មានអ្វីត្រូវបានកែប្រែទេ។'),
            ], 500);
        }

        if (! $result['success']) {
            $message = match ($result['reason']) {
                'stale' => $text('The payments changed after the preview. Please open the preview again.', 'ការបង់បានប្រែប្រួលក្រោយពេលមើលមុន។ សូមបើកការមើលមុនម្ដងទៀត។'),
                'payoff' => $text('This installment has a pay-off or write-off recovery, so it cannot be re-spread here.', 'រំលស់នេះមានការបង់ផ្ដាច់ ឬប្រមូលក្រោយបិទដោយខាត ដូច្នេះមិនអាចចែកឡើងវិញនៅទីនេះបានទេ។'),
                'written_off' => $text('Written-off or cancelled installments cannot be re-spread.', 'រំលស់ដែលបិទដោយខាត ឬលុបចោល មិនអាចចែកឡើងវិញបានទេ។'),
                default => $text('This installment has no payment schedule.', 'រំលស់នេះគ្មានតារាងបង់ប្រាក់ទេ។'),
            };

            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $totals = $result['plan']['totals'];

        return response()->json([
            'success' => true,
            'message' => $text('Payments re-spread into the schedule. Remaining balance: ', 'បានចែកការបង់ចូលតារាងខែឡើងវិញ។ ប្រាក់នៅសល់៖ ').number_format($totals['balance_after'], 2),
            'data' => [
                'loan_id' => $loan,
                'balance_before' => $totals['balance_before'],
                'balance_after' => $totals['balance_after'],
            ],
        ]);
    }
}
