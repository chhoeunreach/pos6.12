<?php

namespace Modules\LoanManagement\Http\Controllers;

use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\LoanManagement\Services\LoanPaymentMethodService;

class LoanPaymentController extends Controller
{
    protected string $connection = 'mysql_loan';

    public function index(Request $request)
    {
        abort_if(! Schema::connection($this->connection)->hasTable('loan_payments'), 404);

        $dateRange = trim((string) $request->input('date_range', ''));
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        if ($dateRange !== '' && str_contains($dateRange, ' - ')) {
            [$fromPart, $toPart] = explode(' - ', $dateRange, 2);
            try {
                $dateFrom = \Carbon\Carbon::parse(trim($fromPart))->format('Y-m-d');
                $dateTo = \Carbon\Carbon::parse(trim($toPart))->format('Y-m-d');
            } catch (\Throwable $e) {}
        }

        $filters = $request->only([
            'search',
            'loan_number',
            'customer',
            'payment_type',
            'method',
            'status',
            'location_id',
            'user_id',
            'contract_state',
        ]);
        if (! in_array($filters['contract_state'] ?? '', ['active', 'deleted'], true)) {
            $filters['contract_state'] = '';
        }
        $filters['date_from'] = $dateFrom;
        $filters['date_to'] = $dateTo;
        $filters['date_range'] = $dateRange;

        // The payments list shows every payment, including those whose contract was deleted.
        $query = $this->basePaymentQuery(true);
        $this->applyFilters($query, $filters);

        // Totals only count payments of contracts that still exist, unless the deleted-contract filter is chosen.
        $hasLoanDeletedAt = $this->hasColumn('loans', 'deleted_at');
        $summaryQuery = clone $query;
        if ($hasLoanDeletedAt && $filters['contract_state'] === '') {
            $summaryQuery->where(function ($sub) {
                $sub->whereNull('l.deleted_at')->orWhereNull('l.id');
            });
        }
        if (empty($filters['status']) && $this->hasColumn('loan_payments', 'status')) {
            $summaryQuery->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("cancelled", "canceled", "failed", "void", "deleted", "rejected")');
        }
        $amountExpr = $this->paymentAmountExpression();
        $rowsOnly = $request->boolean('rows_only');
        // The infinite-scroll / search requests only need rows, not the summary cards.
        $summary = $rowsOnly ? [] : [
            'count' => (int) (clone $summaryQuery)->count(),
            'amount' => (float) (clone $summaryQuery)->sum(DB::raw($amountExpr)),
            'loan_amount' => $this->hasColumn('loan_payments', 'payment_type') ? (float) (clone $summaryQuery)->where('p.payment_type', 'loan')->sum(DB::raw($amountExpr)) : 0,
            'monthly_amount' => $this->hasColumn('loan_payments', 'payment_type') ? (float) (clone $summaryQuery)->where('p.payment_type', 'monthly')->sum(DB::raw($amountExpr)) : (float) (clone $summaryQuery)->sum(DB::raw($amountExpr)),
            'payoff_amount' => $this->hasColumn('loan_payments', 'payment_type') ? (float) (clone $summaryQuery)->where('p.payment_type', 'payoff')->sum(DB::raw($amountExpr)) : 0,
            'loan_count' => $this->hasColumn('loan_payments', 'payment_type') ? (int) (clone $summaryQuery)->where('p.payment_type', 'loan')->count() : 0,
            'monthly_count' => $this->hasColumn('loan_payments', 'payment_type') ? (int) (clone $summaryQuery)->where('p.payment_type', 'monthly')->count() : (int) (clone $summaryQuery)->count(),
            'payoff_count' => $this->hasColumn('loan_payments', 'payment_type') ? (int) (clone $summaryQuery)->where('p.payment_type', 'payoff')->count() : 0,
            'deleted_loan_count' => 0,
            'deleted_loan_amount' => 0.0,
        ];
        if ($hasLoanDeletedAt && ! $rowsOnly && $filters['contract_state'] === '') {
            $deletedLoanQuery = (clone $query)->whereNotNull('l.deleted_at');
            if (empty($filters['status']) && $this->hasColumn('loan_payments', 'status')) {
                $deletedLoanQuery->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("cancelled", "canceled", "failed", "void", "deleted", "rejected")');
            }
            $summary['deleted_loan_count'] = (int) (clone $deletedLoanQuery)->count();
            $summary['deleted_loan_amount'] = (float) (clone $deletedLoanQuery)->sum(DB::raw($amountExpr));
        }

        $perPage = (int) $request->input('per_page', 100);
        if ($perPage <= 0 || $perPage > 1000) {
            $perPage = 100;
        }

        $payments = $query
            ->orderByDesc('p.'.$this->paymentDateColumn())
            ->when(
                $this->hasColumn('loan_payments', 'paid_at') && $this->paymentDateColumn() !== 'paid_at',
                fn ($q) => $q->orderByDesc('p.paid_at')
            )
            ->when(
                $this->hasColumn('loan_payments', 'created_at'),
                fn ($q) => $q->orderByDesc('p.created_at')
            )
            ->orderByDesc('p.id')
            ->paginate($perPage)
            ->appends($request->query());

        $methods = $this->paymentMethodOptions();
        $this->methodService()->enrichPaymentsWithMethods($payments->getCollection(), $this->connection, $methods);

        // Infinite scroll on the payments list asks for the next page of rows only.
        if ($rowsOnly) {
            return response()->json([
                'success' => true,
                'html' => view('loanmanagement::payments.partials.table_rows', ['payments' => $payments])->render(),
                'count' => $payments->count(),
                'page' => $payments->currentPage(),
                'has_more' => $payments->hasMorePages(),
                'total' => $payments->total(),
            ]);
        }

        $users = [];
        try {
            $users = DB::table('users')
                ->selectRaw("id, TRIM(CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,''))) as name")
                ->orderBy('first_name')
                ->pluck('name', 'id')
                ->all();
        } catch (\Throwable $e) {}

        $customers = [];
        try {
            if (Schema::connection($this->connection)->hasTable('loans')) {
                $customers = DB::connection($this->connection)->table('loans')
                    ->whereNotNull('customer_name_snapshot')
                    ->where('customer_name_snapshot', '!=', '')
                    ->distinct()
                    ->orderBy('customer_name_snapshot')
                    ->pluck('customer_name_snapshot', 'customer_name_snapshot')
                    ->all();
            }
        } catch (\Throwable $e) {}

        return view('loanmanagement::payments.index', [
            'payments' => $payments,
            'summary' => $summary,
            'filters' => $filters,
            'methods' => $methods,
            'statuses' => $this->distinctOptions('loan_payments', 'status'),
            'locations' => $this->locationOptions(),
            'users' => $users,
            'customers' => $customers,
            'dateColumn' => $this->paymentDateColumn(),
            'amountColumn' => $this->paymentAmountColumn(),
        ]);
    }

    public static function paymentTypeLabel(?string $type): string
    {
        $type = strtolower(trim((string) $type));

        return [
            'loan' => 'Loan',
            'monthly' => 'Monthly',
            'payoff' => 'Pay Off',
            'pay_off' => 'Pay Off',
            'down_payment' => 'Down Payment',
            'downpayment' => 'Down Payment',
            'deposit' => 'Deposit',
        ][$type] ?? ucfirst(str_replace('_', ' ', $type ?: 'monthly'));
    }

    public static function paymentTypeLabelClass(?string $type): string
    {
        $type = strtolower(trim((string) $type));

        return [
            'loan' => 'lm-type-deposit',
            'down_payment' => 'lm-type-deposit',
            'downpayment' => 'lm-type-deposit',
            'deposit' => 'lm-type-deposit',
            'initial' => 'lm-type-deposit',
            'payoff' => 'lm-type-payoff',
            'pay_off' => 'lm-type-payoff',
            'advance' => 'lm-type-advance',
            'prepayment' => 'lm-type-advance',
            'penalty' => 'lm-type-penalty',
            'late_fee' => 'lm-type-penalty',
            'monthly' => 'lm-type-monthly',
        ][$type] ?? 'lm-type-monthly';
    }

    public function edit(int $payment)
    {
        $row = $this->paymentRow($payment);
        abort_if(! $row, 404);

        $loan = DB::connection($this->connection)->table('loans')->where('id', $row->loan_id)->first();
        $schedules = Schema::connection($this->connection)->hasTable('loan_payment_schedules')
            ? DB::connection($this->connection)->table('loan_payment_schedules')->where('loan_id', $row->loan_id)->orderBy('id')->get()
            : collect();
        $details = Schema::connection($this->connection)->hasTable('loan_payment_details')
            ? DB::connection($this->connection)->table('loan_payment_details')->where('payment_id', $payment)->orderBy('id')->get()
            : collect();
        $detail = $details->first();

        if ($detail && empty($row->payment_method_snapshot) && empty($row->method) && empty($row->channel)) {
            $row->payment_method_snapshot = $detail->payment_method_snapshot ?? $detail->method ?? null;
            $row->method = $detail->method ?? $row->payment_method_snapshot;
        }
        if ($detail && empty($row->note) && ! empty($detail->note)) {
            $row->note = $detail->note;
        }

        return view('loanmanagement::payments.edit', [
            'payment' => $row,
            'loan' => $loan,
            'schedules' => $schedules,
            'methods' => $this->paymentMethodOptions($loan),
            'details' => $details,
        ]);
    }

    public function show(int $payment)
    {
        $row = $this->paymentRow($payment);
        abort_if(! $row, 404);

        $loan = DB::connection($this->connection)->table('loans')->where('id', $row->loan_id)->first();
        $schedule = null;
        if (! empty($row->schedule_id) && Schema::connection($this->connection)->hasTable('loan_payment_schedules')) {
            $schedule = DB::connection($this->connection)->table('loan_payment_schedules')->where('id', $row->schedule_id)->first();
        }

        $details = Schema::connection($this->connection)->hasTable('loan_payment_details')
            ? DB::connection($this->connection)->table('loan_payment_details')->where('payment_id', $payment)->orderBy('id')->get()
            : collect();
        $methods = $this->paymentMethodOptions($loan);
        $this->methodService()->enrichSinglePayment($row, $details, $this->connection, $methods);

        return view('loanmanagement::payments.show', [
            'payment' => $row,
            'loan' => $loan,
            'schedule' => $schedule,
            'details' => $details,
            'methods' => $methods,
        ]);
    }

    public function collectionModal(int $loan)
    {
        abort_if(! Schema::connection($this->connection)->hasTable('loans'), 404);
        abort_if(! Schema::connection($this->connection)->hasTable('loan_payments'), 404);

        $this->ensurePaymentTypeColumn();

        $loanRow = DB::connection($this->connection)->table('loans')->where('id', $loan)->first();
        abort_if(! $loanRow, 404);

        $payments = $this->basePaymentQuery()
            ->where('p.loan_id', $loan)
            ->when($this->hasColumn('loan_payments', 'payment_type'), function ($query) {
                $query->where('p.payment_type', 'monthly');
            })
            ->orderByDesc('p.'.$this->paymentDateColumn())
            ->orderByDesc('p.id')
            ->limit(50)
            ->get();

        $methods = $this->paymentMethodOptions($loanRow);
        $this->methodService()->enrichPaymentsWithMethods($payments, $this->connection, $methods);

        $summary = [
            'count' => $payments->count(),
            'amount' => (float) $payments->sum('amount'),
        ];

        return view('loanmanagement::payments.collection_modal', [
            'loan' => $loanRow,
            'payments' => $payments,
            'summary' => $summary,
        ]);
    }

    public function update(Request $request, int $payment)
    {
        $row = $this->paymentRow($payment);
        abort_if(! $row, 404);

        $payload = $request->validate([
            'paid_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'method' => 'nullable|string|max:100',
            'payment_details' => 'sometimes|required|array|min:1|max:50',
            'payment_details.*.id' => 'nullable|integer|min:1|distinct',
            'payment_details.*.method' => 'required|string|max:100',
            'payment_details.*.amount' => 'required|numeric|min:0.01',
            'payment_details.*.reference_number' => 'nullable|string|max:191',
            'payment_type' => 'nullable|string|max:50',
            'schedule_id' => 'nullable|integer|min:1',
            'status' => 'nullable|string|max:50',
            'reference_number' => 'nullable|string|max:191',
            'note' => 'nullable|string|max:1000',
        ]);

        $loan = DB::connection($this->connection)->table('loans')->where('id', $row->loan_id)->first();
        abort_if(! empty($loan->deleted_at), 422, 'This payment belongs to a deleted contract and cannot be edited.');
        $paymentTypes = $this->paymentMethodOptions($loan);
        $newAmount = round((float) $payload['amount'], 2);
        $details = $payload['payment_details'] ?? [[
            'method' => $payload['method'] ?? '',
            'amount' => $newAmount,
            'reference_number' => $payload['reference_number'] ?? null,
        ]];
        $details = array_values($details);
        $detailTotal = array_sum(array_map(fn ($detail) => (int) round((float) $detail['amount'] * 100), $details));
        if ($detailTotal !== (int) round($newAmount * 100)) {
            throw ValidationException::withMessages(['payment_details' => 'Payment method amounts must equal the total amount paid.']);
        }
        if (count($details) > 1 && ! Schema::connection($this->connection)->hasTable('loan_payment_details')) {
            throw ValidationException::withMessages(['payment_details' => 'Payment details storage is unavailable. Please run the loan payment migrations.']);
        }
        $methodService = $this->methodService();
        $methodName = mb_substr(implode(' + ', array_unique(array_map(
            fn ($detail) => $this->paymentMethodName($detail['method'], $paymentTypes), $details
        ))), 0, 100);
        $singleMethodKey = count($details) === 1
            ? ($methodService->resolveKey((string) $details[0]['method'], $paymentTypes, $this->connection) ?: $details[0]['method'])
            : 'multiple';
        $oldAmount = (float) ($row->total_paid_base ?? $row->total_paid ?? $row->amount ?? 0);
        $newScheduleId = ! empty($payload['schedule_id']) ? (int) $payload['schedule_id'] : null;
        $oldScheduleId = ! empty($row->schedule_id) ? (int) $row->schedule_id : null;
        $paidDate = $payload['paid_date'];
        // Keep the original time when the date did not change.
        $oldPaidAt = (string) ($row->paid_at ?? '');
        $paidAt = $oldPaidAt !== '' && substr($oldPaidAt, 0, 10) === substr((string) $paidDate, 0, 10)
            ? $oldPaidAt
            : $paidDate.' '.now()->format('H:i:s');
        $paymentTypeVal = trim((string) ($payload['payment_type'] ?? ($row->payment_type ?? 'monthly'))) ?: 'monthly';

        $oldType = strtolower(trim((string) ($row->payment_type ?? 'monthly'))) ?: 'monthly';
        $newType = strtolower($paymentTypeVal);
        $amountChanged = abs($newAmount - $oldAmount) > 0.005;
        $typeChanged = $oldType !== $newType;
        $scheduleChanged = $newScheduleId !== $oldScheduleId;
        $closingTypes = ['payoff', 'pay_off', 'recovery'];

        // A pay-off / settlement or write-off recovery rewrote the schedule and closed the loan:
        // only its date, method, reference and note can be corrected here (same rule as delete).
        if ((in_array($oldType, $closingTypes, true) || in_array($newType, $closingTypes, true))
            && ($amountChanged || $typeChanged || $scheduleChanged)) {
            throw ValidationException::withMessages([
                'amount' => 'The amount, type or schedule of a pay-off, settlement or write-off recovery payment cannot be changed. Contact an administrator to correct it.',
            ]);
        }
        if (in_array(strtolower((string) ($loan->status ?? '')), ['written_off', 'cancelled'], true) && ($amountChanged || $typeChanged || $scheduleChanged)) {
            throw ValidationException::withMessages([
                'amount' => 'Payments of a written-off or cancelled loan cannot change amount, type or schedule.',
            ]);
        }

        DB::connection($this->connection)->transaction(function () use ($payment, $row, $payload, $details, $loan, $paymentTypes, $methodService, $methodName, $singleMethodKey, $newAmount, $oldAmount, $newScheduleId, $oldScheduleId, $paidDate, $paidAt, $paymentTypeVal, $oldType, $newType, $amountChanged, $typeChanged, $scheduleChanged) {
            DB::connection($this->connection)->table('loan_payments')->where('id', $payment)->update($this->safeColumns('loan_payments', [
                'schedule_id' => $newScheduleId,
                'payment_type' => $paymentTypeVal,
                'payment_method_snapshot' => $methodName,
                'channel' => $methodName,
                'method' => $singleMethodKey,
                'amount' => $newAmount,
                'total_paid' => $newAmount,
                'total_paid_base' => $newAmount,
                'reference_number' => trim((string) ($payload['reference_number'] ?? '')) ?: null,
                'paid_date' => $paidDate,
                'paid_at' => $paidAt,
                'status' => trim((string) ($payload['status'] ?? 'confirmed')) ?: 'confirmed',
                'note' => trim((string) ($payload['note'] ?? '')) ?: null,
                'updated_at' => now(),
            ]));

            if (Schema::connection($this->connection)->hasTable('loan_payment_details')) {
                $existing = DB::connection($this->connection)->table('loan_payment_details')
                    ->where('payment_id', $payment)->lockForUpdate()->get()->keyBy('id');
                $keptIds = [];
                foreach ($details as $index => $detail) {
                    $saved = ! empty($detail['id']) ? $existing->get($detail['id']) : null;
                    if (! empty($detail['id']) && ! $saved) {
                        throw ValidationException::withMessages(["payment_details.$index.id" => 'This detail does not belong to this payment.']);
                    }
                    $baseAmount = round((float) $detail['amount'], 2);
                    // Keep the original currency and conversion ratio for existing details.
                    $ratio = $saved && (float) ($saved->amount_base ?? 0) > 0
                        ? (float) $saved->amount / (float) $saved->amount_base : 1;
                    $name = $this->paymentMethodName($detail['method'], $paymentTypes);
                    $detailKey = $methodService->resolveKey((string) $detail['method'], $paymentTypes, $this->connection) ?: ($detail['method'] ?: $name);
                    $detailPayload = $this->safeColumns('loan_payment_details', [
                        'payment_method_snapshot' => $name,
                        'payment_method_id' => $saved && ($saved->payment_method_snapshot ?? '') === $name ? ($saved->payment_method_id ?? null) : null,
                        'method' => $detailKey,
                        'currency' => $saved->currency ?? $loan->currency ?? $row->currency ?? 'USD',
                        'exchange_rate' => $saved->exchange_rate ?? 1,
                        'amount' => round($baseAmount * $ratio, 4),
                        'amount_base' => $baseAmount,
                        'reference_number' => $detail['reference_number'] ?? null,
                        'transaction_no' => $detail['reference_number'] ?? null,
                        'note' => $saved->note ?? ($payload['note'] ?? null),
                        'updated_at' => now(),
                    ]);
                    if ($saved) {
                        DB::connection($this->connection)->table('loan_payment_details')->where('id', $saved->id)->update($detailPayload);
                        $keptIds[] = $saved->id;
                    } else {
                        $keptIds[] = DB::connection($this->connection)->table('loan_payment_details')->insertGetId(array_merge($detailPayload, $this->safeColumns('loan_payment_details', [
                            'payment_id' => $payment,
                            'created_at' => now(),
                        ])));
                    }
                }
                DB::connection($this->connection)->table('loan_payment_details')->where('payment_id', $payment)->whereNotIn('id', $keptIds)->delete();
            }

            if ($amountChanged || $typeChanged || $scheduleChanged) {
                $this->reapplyEditedPayment($payment, $row, $loan, $oldType, $newType, $oldAmount, $newAmount, $oldScheduleId, $newScheduleId, $paidAt);
            }
        });

        $this->refreshLoanTotals((int) $row->loan_id);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Payment updated successfully.',
                'data' => ['redirect_url' => $this->safeReturnTo($request, route('loan-management.payments.index'))]
            ]);
        }

        return redirect()
            ->to($this->safeReturnTo($request, route('loan-management.payments.index')))
            ->with('status', ['success' => 1, 'msg' => 'Payment updated successfully.']);
    }

    public function destroy(Request $request, int $payment)
    {
        $validated = $request->validate(['reason' => 'nullable|string|max:1000']);

        $connection = DB::connection($this->connection);
        $connection->transaction(function () use ($connection, $payment, $request, $validated) {
            $schema = Schema::connection($this->connection);
            $payments = $connection->table('loan_payments')->where('id', $payment);
            if ($schema->hasColumn('loan_payments', 'deleted_at')) {
                $payments->whereNull('deleted_at');
            }
            $row = $payments->lockForUpdate()->first();
            abort_if(! $row, 404);

            $loan = $connection->table('loans')->where('id', $row->loan_id)->lockForUpdate()->first();
            abort_if(! empty($loan->deleted_at), 422, 'This payment belongs to a deleted contract and cannot be deleted.');
            abort_if(
                in_array(strtolower((string) ($loan->status ?? '')), ['written_off', 'cancelled'], true),
                422,
                'Payments of a written-off or cancelled loan cannot be deleted.'
            );

            // A pay-off / settlement or write-off recovery rewrote the schedule and closed the loan;
            // it cannot be unwound by subtracting cash, so it must not be deleted here.
            $paymentType = strtolower((string) ($row->payment_type ?? ''));
            abort_if(
                in_array($paymentType, ['payoff', 'recovery'], true),
                422,
                'A pay-off, settlement or write-off recovery payment cannot be deleted. Contact an administrator to correct it.'
            );
            // Deposits / down payments ('loan') never touched the installment schedule.
            $touchedSchedules = $paymentType !== 'loan';

            $remaining = (float) ($row->total_paid_base ?? $row->total_paid ?? $row->amount ?? 0);
            $now = now();
            if ($touchedSchedules) {
                $this->reverseScheduleAllocation((int) $row->loan_id, $row->schedule_id ?? null, $remaining, $now->toDateTimeString());
            }

            $details = $schema->hasTable('loan_payment_details')
                ? $connection->table('loan_payment_details')->where('payment_id', $payment)
                : null;

            if ($schema->hasTable('loan_activity_logs')) {
                $user = auth()->user();
                $userName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
                $connection->table('loan_activity_logs')->insert(array_intersect_key([
                    'user_id' => auth()->id(),
                    'user_name_snapshot' => $userName ?: (($user->username ?? '') ?: 'System'),
                    'action' => 'loan_payment_deleted',
                    'method' => 'DELETE',
                    'route_name' => 'loan-management.payments.destroy',
                    'url' => substr($request->fullUrl(), 0, 500),
                    'source' => 'loan_payments',
                    'subject_type' => 'loan_payment',
                    'subject_id' => $payment,
                    'response_status' => 200,
                    'ip_address' => $request->ip(),
                    'request_payload_json' => json_encode([
                        'reason' => $validated['reason'] ?? null,
                        'payment' => (array) $row,
                        'details' => $details ? $details->get()->map(fn ($detail) => (array) $detail)->all() : [],
                        'loan_id' => $row->loan_id,
                        'unreversed_amount' => $remaining,
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], array_flip($schema->getColumnListing('loan_activity_logs'))));
            }

            $details?->delete();
            $connection->table('loan_payments')->where('id', $payment)->delete();
            $this->refreshLoanTotals((int) $row->loan_id);
        });

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Payment deleted successfully.',
                'data' => ['redirect_url' => $this->safeReturnTo($request, route('loan-management.payments.index'))]
            ]);
        }

        return redirect()
            ->to($this->safeReturnTo($request, route('loan-management.payments.index')))
            ->with('status', ['success' => 1, 'msg' => 'Payment deleted successfully.']);
    }

    protected function basePaymentQuery(bool $includeDeletedLoans = false)
    {
        $dateColumn = $this->paymentDateColumn();
        $amountColumn = $this->paymentAmountColumn();
        $methodColumn = $this->paymentMethodColumn();
        $receiptExpression = $this->receiptExpression();
        $loanNumberExpression = $this->loanValueExpression('loan_number', $this->hasColumn('loan_payments', 'loan_number_snapshot') ? 'p.loan_number_snapshot' : 'NULL');
        $customerNameExpression = $this->loanValueExpression('customer_name_snapshot', $this->hasColumn('loan_payments', 'customer_name_snapshot') ? 'p.customer_name_snapshot' : 'NULL');
        $customerPhoneExpression = $this->loanValueExpression('customer_phone_snapshot', "''");
        $locationNameExpression = $this->loanValueExpression('location_name_snapshot', 'NULL');
        $businessLocationExpression = $this->loanValueExpression('business_location_id', 'NULL');
        $mainLocationExpression = $this->loanValueExpression('main_location_id', 'NULL');
        $customerIdExpression = $this->hasColumn('loan_payments', 'customer_id')
            ? 'p.customer_id'
            : ($this->hasColumn('loans', 'customer_id') ? 'l.customer_id' : 'NULL');
        $scheduleIdExpression = $this->hasColumn('loan_payments', 'schedule_id') ? 'p.schedule_id' : 'NULL';
        $paymentTypeExpression = $this->hasColumn('loan_payments', 'payment_type') ? 'p.payment_type' : "'monthly'";
        $currencyExpression = $this->hasColumn('loan_payments', 'currency')
            ? ($this->hasColumn('loans', 'currency') ? "COALESCE(NULLIF(p.currency, ''), NULLIF(l.currency, ''), 'USD')" : "COALESCE(NULLIF(p.currency, ''), 'USD')")
            : ($this->hasColumn('loans', 'currency') ? "COALESCE(NULLIF(l.currency, ''), 'USD')" : "'USD'");

        $query = DB::connection($this->connection)->table('loan_payments as p')
            ->leftJoin('loans as l', 'l.id', '=', 'p.loan_id')
            ->when($this->hasColumn('loan_payments', 'deleted_at'), fn ($q) => $q->whereNull('p.deleted_at'))
            ->when(! $includeDeletedLoans && $this->hasColumn('loans', 'deleted_at'), fn ($q) => $q->where(function ($sub) {
                $sub->whereNull('l.deleted_at')->orWhereNull('l.id');
            }))
            ->selectRaw("
                p.id,
                p.loan_id,
                {$paymentTypeExpression} as payment_type,
                {$customerIdExpression} as customer_id,
                {$scheduleIdExpression} as schedule_id,
                {$receiptExpression} as receipt_number,
                p.{$dateColumn} as paid_date,
                ".($this->hasColumn('loan_payments', 'paid_at') ? 'p.paid_at' : 'NULL')." as paid_at,
                ".($this->hasColumn('loan_payments', 'created_at') ? 'p.created_at' : 'NULL')." as created_at,
                p.{$amountColumn} as amount,
                {$currencyExpression} as currency,
                {$methodColumn} as payment_method,
                ".($this->hasColumn('loan_payments', 'status') ? 'p.status' : "'confirmed'")." as status,
                {$this->paymentReferenceExpression()} as reference_number,
                ".($this->hasColumn('loan_payments', 'note') ? 'p.note' : 'NULL')." as note,
                ".($this->hasColumn('loan_payments', 'received_by_name_snapshot') ? 'p.received_by_name_snapshot' : ($this->hasColumn('loan_payments', 'collected_by_name_snapshot') ? 'p.collected_by_name_snapshot' : 'NULL'))." as received_by,
                {$loanNumberExpression} as loan_number,
                {$customerNameExpression} as customer_name,
                {$customerPhoneExpression} as customer_phone,
                {$locationNameExpression} as location_name_snapshot,
                {$businessLocationExpression} as business_location_id,
                {$mainLocationExpression} as main_location_id,
                ".($this->hasColumn('loans', 'deleted_at') ? 'l.deleted_at' : 'NULL')." as loan_deleted_at
            ");

        return $query;
    }

    protected function applyFilters($query, array $filters): void
    {
        $dateColumn = 'p.'.$this->paymentDateColumn();

        if (! empty($filters['date_from'])) {
            $query->whereDate($dateColumn, '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate($dateColumn, '<=', $filters['date_to']);
        }
        if (! empty($filters['loan_number'])) {
            $query->where(function ($q) use ($filters) {
                $hasCondition = false;
                if ($this->hasColumn('loans', 'loan_number')) {
                    $q->where('l.loan_number', 'like', '%'.$filters['loan_number'].'%');
                    $hasCondition = true;
                }
                if ($this->hasColumn('loan_payments', 'loan_number_snapshot')) {
                    $hasCondition
                        ? $q->orWhere('p.loan_number_snapshot', 'like', '%'.$filters['loan_number'].'%')
                        : $q->where('p.loan_number_snapshot', 'like', '%'.$filters['loan_number'].'%');
                }
            });
        }
        if (! empty($filters['customer'])) {
            $query->where(function ($q) use ($filters) {
                $hasCondition = false;
                if ($this->hasColumn('loans', 'customer_name_snapshot')) {
                    $q->where('l.customer_name_snapshot', 'like', '%'.$filters['customer'].'%');
                    $hasCondition = true;
                }
                if ($this->hasColumn('loans', 'customer_phone_snapshot')) {
                    $hasCondition
                        ? $q->orWhere('l.customer_phone_snapshot', 'like', '%'.$filters['customer'].'%')
                        : $q->where('l.customer_phone_snapshot', 'like', '%'.$filters['customer'].'%');
                    $hasCondition = true;
                }
                if ($this->hasColumn('loan_payments', 'customer_name_snapshot')) {
                    $hasCondition
                        ? $q->orWhere('p.customer_name_snapshot', 'like', '%'.$filters['customer'].'%')
                        : $q->where('p.customer_name_snapshot', 'like', '%'.$filters['customer'].'%');
                }
            });
        }
        if (! empty($filters['method'])) {
            $this->methodService()->applyMethodFilter(
                $query,
                (string) $filters['method'],
                $this->connection,
                $this->paymentMethodOptions(),
                'p'
            );
        }
        if (! empty($filters['payment_type']) && $this->hasColumn('loan_payments', 'payment_type')) {
            $query->where('p.payment_type', $filters['payment_type']);
        }
        if (! empty($filters['status']) && $this->hasColumn('loan_payments', 'status')) {
            $query->where('p.status', $filters['status']);
        }
        if (! empty($filters['user_id'])) {
            $userId = (int) $filters['user_id'];
            $query->where(function ($q) use ($userId) {
                $hasCondition = false;
                if ($this->hasColumn('loan_payments', 'received_by_id')) {
                    $q->where('p.received_by_id', $userId);
                    $hasCondition = true;
                }
                if ($this->hasColumn('loan_payments', 'created_by')) {
                    $hasCondition ? $q->orWhere('p.created_by', $userId) : $q->where('p.created_by', $userId);
                    $hasCondition = true;
                }
                if ($this->hasColumn('loans', 'assigned_collector_id')) {
                    $hasCondition ? $q->orWhere('l.assigned_collector_id', $userId) : $q->where('l.assigned_collector_id', $userId);
                }
            });
        }
        if (! empty($filters['location_id'])) {
            $locationId = (int) $filters['location_id'];
            $query->where(function ($q) use ($locationId) {
                $hasCondition = false;
                if ($this->hasColumn('loans', 'business_location_id')) {
                    $q->where('l.business_location_id', $locationId);
                    $hasCondition = true;
                }
                if ($this->hasColumn('loans', 'main_location_id')) {
                    $hasCondition
                        ? $q->orWhere('l.main_location_id', $locationId)
                        : $q->where('l.main_location_id', $locationId);
                }
            });
        }
        if (! empty($filters['contract_state']) && $this->hasColumn('loans', 'deleted_at')) {
            $filters['contract_state'] === 'deleted'
                ? $query->whereNotNull('l.deleted_at')
                : $query->where(function ($sub) {
                    $sub->whereNull('l.deleted_at')->orWhereNull('l.id');
                });
        }
        if (! empty($filters['search'])) {
            $this->applySearch($query, (string) $filters['search']);
        }
    }

    /**
     * Search every field shown on the payments list (and a few more): each word must match some field.
     */
    protected function applySearch($query, string $term): void
    {
        $words = array_slice(array_values(array_filter(preg_split('/\s+/u', trim($term)) ?: [], 'strlen')), 0, 6);
        if (empty($words)) {
            return;
        }

        $columns = [];
        foreach ([
            'loan_payments' => [
                'receipt_number', 'payment_ref_no', 'reference_number', 'reference_no', 'loan_number_snapshot',
                'customer_name_snapshot', 'payment_method_snapshot', 'channel', 'payment_type', 'status', 'note',
                'received_by_name_snapshot', 'collected_by_name_snapshot',
            ],
            'loans' => [
                'loan_number', 'customer_name_snapshot', 'customer_phone_snapshot', 'invoice_no', 'invoice_number_snapshot',
                'source_invoice_no', 'imei_snapshot', 'product_name_snapshot', 'business_location_name_snapshot',
                'collector_name_snapshot', 'staff_name_snapshot',
            ],
        ] as $table => $names) {
            $alias = $table === 'loans' ? 'l' : 'p';
            foreach ($names as $column) {
                if ($this->hasColumn($table, $column)) {
                    $columns[] = $alias.'.'.$column;
                }
            }
        }
        $dateColumns = array_values(array_filter(
            [$this->paymentDateColumn(), 'paid_at'],
            fn ($column) => $this->hasColumn('loan_payments', $column)
        ));
        $amountColumn = $this->paymentAmountColumn();
        $hasDetails = Schema::connection($this->connection)->hasTable('loan_payment_details');
        $detailColumns = $hasDetails
            ? array_values(array_filter(
                ['payment_method_snapshot', 'reference_number', 'note'],
                fn ($column) => Schema::connection($this->connection)->hasColumn('loan_payment_details', $column)
            ))
            : [];

        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $digits = ltrim($word, '#');
            $number = str_replace([',', '$', '៛'], '', $word);

            $query->where(function ($q) use ($columns, $dateColumns, $amountColumn, $detailColumns, $like, $digits, $number) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
                foreach ($dateColumns as $column) {
                    $q->orWhereRaw("CAST(p.{$column} AS CHAR) LIKE ?", [$like]);
                }
                if (ctype_digit($digits)) {
                    $q->orWhere('p.id', (int) $digits);
                }
                if (is_numeric($number)) {
                    $q->orWhereRaw("ABS(p.{$amountColumn} - ?) < 0.005", [(float) $number]);
                }
                if (! empty($detailColumns)) {
                    $q->orWhereExists(function ($sub) use ($detailColumns, $like) {
                        $sub->selectRaw('1')
                            ->from('loan_payment_details as pd')
                            ->whereColumn('pd.payment_id', 'p.id')
                            ->where(function ($inner) use ($detailColumns, $like) {
                                foreach ($detailColumns as $column) {
                                    $inner->orWhere('pd.'.$column, 'like', $like);
                                }
                            });
                    });
                }
            });
        }
    }

    protected function paymentReferenceExpression(): string
    {
        $candidates = [];
        foreach (['reference_number', 'reference_no'] as $column) {
            if ($this->hasColumn('loan_payments', $column)) {
                $candidates[] = "NULLIF(p.{$column}, '')";
            }
        }
        if (Schema::connection($this->connection)->hasTable('loan_payment_details')
            && Schema::connection($this->connection)->hasColumn('loan_payment_details', 'reference_number')) {
            $driver = DB::connection($this->connection)->getDriverName();
            $groupConcat = $driver === 'sqlite'
                ? "GROUP_CONCAT(DISTINCT NULLIF(pd.reference_number, ''))"
                : "GROUP_CONCAT(DISTINCT NULLIF(pd.reference_number, '') SEPARATOR ', ')";
            $candidates[] = "(SELECT {$groupConcat} FROM loan_payment_details pd WHERE pd.payment_id = p.id)";
        }

        if (empty($candidates)) {
            return 'NULL';
        }

        return count($candidates) === 1
            ? $candidates[0]
            : 'COALESCE('.implode(', ', $candidates).')';
    }

    protected function paymentRow(int $payment)
    {
        return DB::connection($this->connection)
            ->table('loan_payments')
            ->where('id', $payment)
            ->when($this->hasColumn('loan_payments', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->first();
    }

    /**
     * An edited payment changed amount, type or schedule: undo the old payment exactly as delete does,
     * then apply the new amount exactly as a new payment is saved (spread over the open schedules,
     * split into penalty / interest / principal). Runs inside the update transaction.
     */
    protected function reapplyEditedPayment(int $paymentId, object $row, ?object $loan, string $oldType, string $newType, float $oldAmount, float $newAmount, ?int $oldScheduleId, ?int $newScheduleId, string $paidAt): void
    {
        $connection = DB::connection($this->connection);
        $loanId = (int) $row->loan_id;
        $connection->table('loans')->where('id', $loanId)->lockForUpdate()->first();

        // Deposits / down payments ('loan') never touch the schedule: they live in loans.down_payment.
        $touchesSchedules = fn (string $type) => ! in_array($type, ['loan', 'payoff', 'pay_off', 'recovery'], true);
        $hasDownPayment = $this->hasColumn('loans', 'down_payment');
        $downPaymentChange = 0.0;

        // 1. Undo the old payment.
        if ($oldType === 'loan') {
            $downPaymentChange -= $oldAmount;
        } elseif ($touchesSchedules($oldType)) {
            $this->reverseScheduleAllocation($loanId, $oldScheduleId, $oldAmount, $paidAt);
        }

        // 2. Apply the new payment.
        $split = ['principal_paid' => 0.0, 'interest_paid' => 0.0, 'penalty_amount' => 0.0];
        $scheduleId = $newScheduleId;
        if ($newType === 'loan') {
            $downPaymentChange += $newAmount;
            $scheduleId = null;
        } elseif ($touchesSchedules($newType)) {
            $allocation = $this->scheduleAllocationService()
                ->allocatePaymentToSchedules($loanId, $newAmount, $paidAt, $newScheduleId);

            $applied = round((float) ($allocation['applied_total'] ?? 0), 2);
            if ($applied + 0.01 < $newAmount) {
                throw ValidationException::withMessages([
                    'amount' => 'The amount '.number_format($newAmount, 2).' is more than this installment still owes ('
                        .number_format($applied, 2).' including this payment). Please check the amount.',
                ]);
            }

            $split = [
                'principal_paid' => (float) ($allocation['principal_paid'] ?? 0),
                'interest_paid' => (float) ($allocation['interest_paid'] ?? 0),
                'penalty_amount' => (float) ($allocation['penalty_amount'] ?? 0),
            ];
            $scheduleId = $allocation['first_schedule_id'] ?? $newScheduleId;
        }

        if ($hasDownPayment && abs($downPaymentChange) > 0.005) {
            $current = (float) ($connection->table('loans')->where('id', $loanId)->value('down_payment') ?? 0);
            $connection->table('loans')->where('id', $loanId)->update($this->safeColumns('loans', [
                'down_payment' => max(0.0, round($current + $downPaymentChange, 2)),
                'updated_at' => now(),
            ]));
        }

        $connection->table('loan_payments')->where('id', $paymentId)->update($this->safeColumns('loan_payments', [
            'schedule_id' => $scheduleId,
            'principal_paid' => round($split['principal_paid'], 2),
            'interest_paid' => round($split['interest_paid'], 2),
            'penalty_amount' => round($split['penalty_amount'], 2),
            'updated_at' => now(),
        ]));

        if (Schema::connection($this->connection)->hasTable('loan_activity_logs')) {
            try {
                $user = auth()->user();
                $userName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
                $connection->table('loan_activity_logs')->insert($this->safeColumns('loan_activity_logs', [
                    'user_id' => auth()->id(),
                    'user_name_snapshot' => $userName ?: (($user->username ?? '') ?: 'System'),
                    'action' => 'loan_payment_amount_corrected',
                    'method' => 'PUT',
                    'route_name' => 'loan-management.payments.update',
                    'source' => 'loan_payments',
                    'subject_type' => 'loan_payment',
                    'subject_id' => $paymentId,
                    'response_status' => 200,
                    'ip_address' => request()->ip(),
                    'request_payload_json' => json_encode([
                        'loan_id' => $loanId,
                        'old' => ['type' => $oldType, 'amount' => $oldAmount, 'schedule_id' => $oldScheduleId],
                        'new' => ['type' => $newType, 'amount' => $newAmount, 'schedule_id' => $scheduleId] + $split,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            } catch (\Throwable $e) {
                // The audit line is best effort; the payment correction itself is what matters.
            }
        }
    }

    /**
     * Take $amount back off the loan's schedules, the way a payment was spread when it was saved:
     * forward from its first schedule, then earlier schedules (newest first) for anything left.
     * Returns the amount that could not be taken back (0 when everything was undone).
     */
    protected function reverseScheduleAllocation(int $loanId, $firstScheduleId, float $amount, string $at): float
    {
        $remaining = round($amount, 2);
        $schema = Schema::connection($this->connection);
        if ($remaining <= 0 || ! $schema->hasTable('loan_payment_schedules')) {
            return max(0.0, $remaining);
        }

        $scheduleQuery = DB::connection($this->connection)->table('loan_payment_schedules')->where('loan_id', $loanId);
        if ($schema->hasColumn('loan_payment_schedules', 'deleted_at')) {
            $scheduleQuery->whereNull('deleted_at');
        }
        if ($schema->hasColumn('loan_payment_schedules', 'due_date')) {
            $scheduleQuery->orderBy('due_date');
        }
        $schedules = $scheduleQuery->orderBy('id')->lockForUpdate()->get()->values();
        $start = empty($firstScheduleId) ? false : $schedules->search(
            fn ($schedule) => (int) $schedule->id === (int) $firstScheduleId
        );

        $order = $start === false
            ? $schedules->reverse()
            : $schedules->slice($start)->concat($schedules->slice(0, $start)->reverse());

        foreach ($order as $schedule) {
            if ($remaining <= 0.005) {
                break;
            }

            $take = min($remaining, (float) ($schedule->paid_amount ?? $schedule->amount_paid ?? 0));
            if ($take > 0) {
                $this->adjustSchedulePayment((int) $schedule->id, -$take, $at);
                $remaining = round($remaining - $take, 2);
            }
        }

        return max(0.0, $remaining);
    }

    protected function adjustSchedulePayment(int $scheduleId, float $diff, string $paidAt): void
    {
        if (! Schema::connection($this->connection)->hasTable('loan_payment_schedules')) {
            return;
        }

        $schedule = DB::connection($this->connection)->table('loan_payment_schedules')->where('id', $scheduleId)->first();
        if (! $schedule) {
            return;
        }

        $due = (float) ($schedule->schedule_amount ?? $schedule->amount_due ?? 0);
        if ($due <= 0) {
            $due = (float) ($schedule->principal_amount ?? $schedule->principal_due ?? 0)
                + (float) ($schedule->interest_amount ?? $schedule->interest_due ?? 0)
                + (float) ($schedule->penalty_due ?? 0);
        }
        $discount = max(0.0, (float) ($schedule->discount_amount ?? 0));
        $effectiveDue = max(0.0, round($due - $discount, 2));
        $oldPaid = (float) ($schedule->paid_amount ?? $schedule->amount_paid ?? 0);
        $newPaid = max(0, round($oldPaid + $diff, 2));
        $newBalance = max(0, round($effectiveDue - $newPaid, 2));
        if ($newBalance > 0 && $newBalance <= 0.02) {
            $newBalance = 0.0;
            $newPaid = $effectiveDue;
        }

        $isPastDue = ! empty($schedule->due_date) && $schedule->due_date < date('Y-m-d');
        $status = $newBalance <= 0 ? 'paid' : ($newPaid > 0 ? 'partial' : ($isPastDue ? 'overdue' : 'pending'));

        DB::connection($this->connection)->table('loan_payment_schedules')->where('id', $scheduleId)->update($this->safeColumns('loan_payment_schedules', [
            'paid_amount' => $newPaid,
            'amount_paid' => $newPaid,
            'balance_amount' => $newBalance,
            'amount_balance' => $newBalance,
            'status' => $status,
            'paid_at' => $newBalance <= 0 ? $paidAt : null,
            'paid_date' => $newBalance <= 0 ? substr($paidAt, 0, 10) : null,
            'updated_at' => now(),
        ]));
    }

    protected function refreshLoanTotals(int $loanId): void
    {
        $this->scheduleAllocationService()->refreshLoanTotals($loanId);
    }

    /**
     * Resolve the schedule allocation service bound to this controller's connection so
     * allocation/refresh stay on the same database (defaults to 'mysql_loan'; isolated
     * test connections override $connection and are honoured here).
     */
    protected function scheduleAllocationService(): \Modules\LoanManagement\Services\LoanScheduleAllocationService
    {
        $service = app(\Modules\LoanManagement\Services\LoanScheduleAllocationService::class);
        if (method_exists($service, 'setConnection')) {
            $service->setConnection($this->connection);
        }
        return $service;
    }

    protected function lastPaymentAmount(int $loanId): ?float
    {
        $row = DB::connection($this->connection)->table('loan_payments')->where('loan_id', $loanId)->orderByDesc($this->paymentDateColumn())->orderByDesc('id')->first();
        return $row ? (float) ($row->{$this->paymentAmountColumn()} ?? 0) : null;
    }

    protected function lastPaymentDate(int $loanId): ?string
    {
        $row = DB::connection($this->connection)->table('loan_payments')->where('loan_id', $loanId)->orderByDesc($this->paymentDateColumn())->orderByDesc('id')->first();
        return $row ? (string) ($row->{$this->paymentDateColumn()} ?? null) : null;
    }

    protected function methodService(): LoanPaymentMethodService
    {
        return app(LoanPaymentMethodService::class);
    }

    protected function paymentMethodOptions($loan = null): array
    {
        return $this->methodService()->options($loan, $this->connection);
    }

    protected function ensurePaymentTypeColumn(): void
    {
        if (Schema::connection($this->connection)->hasColumn('loan_payments', 'payment_type')) {
            return;
        }

        Schema::connection($this->connection)->table('loan_payments', function ($table) {
            $table->string('payment_type', 20)->default('monthly')->after('loan_id');
        });
    }

    protected function paymentMethodName(string $method, array $paymentTypes): string
    {
        return $this->methodService()->canonicalName($method, $paymentTypes, $this->connection);
    }

    protected function locationOptions()
    {
        if (! Schema::connection($this->connection)->hasTable('loan_business_locations')) {
            return collect();
        }

        $query = DB::connection($this->connection)->table('loan_business_locations')->orderBy('name');
        if (Schema::connection($this->connection)->hasColumn('loan_business_locations', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        $permittedIds = $this->permittedMainLocationIds();
        if ($permittedIds !== null) {
            $query->where(function ($query) use ($permittedIds) {
                $query->whereIn('main_location_id', $permittedIds)
                    ->orWhereIn('id', $permittedIds);
            });
        }

        return $query->pluck('name', 'id');
    }

    protected function permittedMainLocationIds(): ?array
    {
        try {
            $businessId = session('user.business_id');
            $permitted = auth()->user()?->permitted_locations($businessId);

            if ($permitted === 'all') {
                return null;
            }

            return array_values(array_filter(array_map('intval', (array) $permitted)));
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function distinctOptions(string $table, string $column)
    {
        if (! $this->hasColumn($table, $column)) {
            return collect();
        }

        return DB::connection($this->connection)->table($table)->whereNotNull($column)->where($column, '!=', '')->distinct()->orderBy($column)->pluck($column, $column);
    }

    protected function paymentDateColumn(): string
    {
        return $this->hasColumn('loan_payments', 'paid_date') ? 'paid_date' : 'paid_at';
    }

    protected function paymentAmountColumn(): string
    {
        if ($this->hasColumn('loan_payments', 'total_paid_base')) return 'total_paid_base';
        if ($this->hasColumn('loan_payments', 'total_paid')) return 'total_paid';
        return 'amount';
    }

    protected function paymentAmountExpression(): string
    {
        return 'p.'.$this->paymentAmountColumn();
    }

    protected function paymentMethodColumn(): string
    {
        $candidates = [];
        foreach (['payment_method_snapshot', 'channel', 'method'] as $col) {
            if ($this->hasColumn('loan_payments', $col)) {
                $candidates[] = "NULLIF(p.{$col}, '')";
            }
        }

        if (empty($candidates)) {
            return "'Payment'";
        }

        return count($candidates) === 1
            ? "COALESCE({$candidates[0]}, '')"
            : 'COALESCE('.implode(', ', $candidates).", '')";
    }

    protected function receiptExpression(): string
    {
        if ($this->hasColumn('loan_payments', 'receipt_number') && $this->hasColumn('loan_payments', 'payment_ref_no')) {
            return 'COALESCE(p.receipt_number, p.payment_ref_no)';
        }
        if ($this->hasColumn('loan_payments', 'receipt_number')) return 'p.receipt_number';
        if ($this->hasColumn('loan_payments', 'payment_ref_no')) return 'p.payment_ref_no';
        return 'CAST(p.id AS CHAR)';
    }

    protected function loanValueExpression(string $loanColumn, string $fallbackExpression): string
    {
        return $this->hasColumn('loans', $loanColumn)
            ? 'COALESCE(l.'.$loanColumn.', '.$fallbackExpression.')'
            : $fallbackExpression;
    }

    protected function safeColumns(string $table, array $payload): array
    {
        return array_intersect_key($payload, array_flip(Schema::connection($this->connection)->getColumnListing($table)));
    }

    protected function hasColumn(string $table, string $column): bool
    {
        return Schema::connection($this->connection)->hasTable($table)
            && Schema::connection($this->connection)->hasColumn($table, $column);
    }

    protected function safeReturnTo(Request $request, string $fallback): string
    {
        $returnTo = trim((string) $request->input('return_to', $request->query('return_to', '')));

        $allowedPrefix = url('/loan-management');
        if ($returnTo !== ''
            && substr($returnTo, 0, strlen($allowedPrefix)) === $allowedPrefix) {
            return $returnTo;
        }

        return $fallback;
    }


    public function receipt(Request $request, int $payment)
    {
        $row = $this->paymentRow($payment);
        abort_if(! $row, 404);

        $loan = DB::connection($this->connection)->table('loans')->where('id', $row->loan_id)->first();
        $schedule = null;
        if (! empty($row->schedule_id) && Schema::connection($this->connection)->hasTable('loan_payment_schedules')) {
            $schedule = DB::connection($this->connection)->table('loan_payment_schedules')->where('id', $row->schedule_id)->first();
        }

        $customer = null;
        if (! empty($loan->customer_id) && Schema::connection($this->connection)->hasTable('loan_customers')) {
            $customer = DB::connection($this->connection)->table('loan_customers')->where('id', $loan->customer_id)->first();
        }

        $location = null;
        if (! empty($loan->business_location_id) && Schema::connection($this->connection)->hasTable('loan_business_locations')) {
            $location = DB::connection($this->connection)->table('loan_business_locations')->where('id', $loan->business_location_id)->first();
        }

        $nextSchedule = null;
        if (Schema::connection($this->connection)->hasTable('loan_payment_schedules')) {
            $nextQuery = DB::connection($this->connection)->table('loan_payment_schedules')
                ->where('loan_id', $row->loan_id);
            if ($this->hasColumn('loan_payment_schedules', 'status')) {
                $nextQuery->whereNotIn('status', ['paid']);
            }
            if ($this->hasColumn('loan_payment_schedules', 'amount_balance')) {
                $nextQuery->where('amount_balance', '>', 0);
            } elseif ($this->hasColumn('loan_payment_schedules', 'balance_amount')) {
                $nextQuery->where('balance_amount', '>', 0);
            }
            if ($this->hasColumn('loan_payment_schedules', 'deleted_at')) {
                $nextQuery->whereNull('deleted_at');
            }
            $nextSchedule = $nextQuery
                ->orderBy($this->hasColumn('loan_payment_schedules', 'due_date') ? 'due_date' : 'id')
                ->first();
        }

        $details = Schema::connection($this->connection)->hasTable('loan_payment_details')
            ? DB::connection($this->connection)->table('loan_payment_details')->where('payment_id', $payment)->orderBy('id')->get()
            : collect();
        $methods = $this->paymentMethodOptions($loan);
        $this->methodService()->enrichSinglePayment($row, $details, $this->connection, $methods);

        $format = $request->input('format', 'thermal');

        return view('loanmanagement::payments.print_receipt', [
            'payment' => $row,
            'loan' => $loan,
            'schedule' => $schedule,
            'customer' => $customer,
            'location' => $location,
            'nextSchedule' => $nextSchedule,
            'details' => $details,
            'methods' => $methods,
            'format' => $format,
            'isKhmer' => session('user.language', config('app.locale')) === 'km',
        ]);
    }
}
