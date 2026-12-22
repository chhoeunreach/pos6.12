<?php

namespace Modules\LoanManagement\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LoanScheduleAllocationService
{
    public const OPEN_SCHEDULE_STATUSES = ['pending', 'unpaid', 'partial', 'late', 'overdue'];

    public const EXCLUDED_PAYMENT_STATUSES = ['cancelled', 'canceled', 'failed', 'void', 'deleted', 'rejected'];

    protected string $conn = 'mysql_loan';

    /**
     * Override the database connection used by this service. Defaults to 'mysql_loan';
     * controllers that operate on an alternate connection (e.g. isolated test
     * connections) should call this so allocation stays on the same connection.
     */
    public function setConnection(string $conn): static
    {
        $this->conn = $conn;
        return $this;
    }

    /**
     * Allocate a payment amount sequentially across open schedules (including 'overdue'),
     * computing Penalty -> Interest -> Principal breakdown for reporting and P&L.
     */
    public function allocatePaymentToSchedules(
        int $loanId,
        float $amount,
        string $paidAt,
        ?int $selectedScheduleId = null,
        ?array $restrictScheduleIds = null
    ): array {
        $result = [
            'principal_paid' => 0.0,
            'interest_paid' => 0.0,
            'penalty_amount' => 0.0,
            'first_schedule_id' => null,
            'applied_total' => 0.0,
        ];

        if ($amount <= 0 || ! Schema::connection($this->conn)->hasTable('loan_payment_schedules')) {
            return $result;
        }

        $hasDeletedAt = Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'deleted_at');
        $hasDueDate = Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'due_date');

        $query = DB::connection($this->conn)->table('loan_payment_schedules')
            ->where('loan_id', $loanId);

        if (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'status')) {
            $query->whereIn('status', self::OPEN_SCHEDULE_STATUSES);
        }

        if ($hasDeletedAt) {
            $query->whereNull('deleted_at');
        }

        if (! empty($restrictScheduleIds)) {
            $query->whereIn('id', array_map('intval', $restrictScheduleIds));
        } elseif ($selectedScheduleId) {
            $query->orderByRaw('CASE WHEN id = ' . ((int) $selectedScheduleId) . ' THEN 0 ELSE 1 END');
        }

        $schedules = $query
            ->orderBy($hasDueDate ? 'due_date' : 'id')
            ->orderBy('id')
            ->get();

        $remaining = round($amount, 2);
        $paidDateOnly = substr($paidAt, 0, 10);

        foreach ($schedules as $schedule) {
            if ($remaining <= 0.005) {
                break;
            }

            $due = (float) ($schedule->balance_amount ?? $schedule->amount_balance ?? $schedule->schedule_amount ?? $schedule->amount_due ?? 0);
            if ($due <= 0) {
                continue;
            }

            if ($result['first_schedule_id'] === null) {
                $result['first_schedule_id'] = (int) $schedule->id;
            }

            $applied = min($remaining, $due);
            if ($due > $remaining && round($due - $remaining, 2) <= 0.02) {
                $applied = $due;
            }
            $applied = round($applied, 2);

            $breakdown = $this->splitScheduleAppliedAmount($schedule, $applied);
            $result['penalty_amount'] = round($result['penalty_amount'] + $breakdown['penalty'], 2);
            $result['interest_paid'] = round($result['interest_paid'] + $breakdown['interest'], 2);
            $result['principal_paid'] = round($result['principal_paid'] + $breakdown['principal'], 2);
            $result['applied_total'] = round($result['applied_total'] + $applied, 2);

            $existingPaid = (float) ($schedule->paid_amount ?? $schedule->amount_paid ?? 0);
            $newPaid = round($existingPaid + $applied, 2);
            $newBalance = max(0.0, round($due - $applied, 2));
            $isPaid = $newBalance <= 0.005;
            if ($isPaid) {
                $newBalance = 0.0;
            }

            DB::connection($this->conn)->table('loan_payment_schedules')
                ->where('id', $schedule->id)
                ->update($this->safeColumns('loan_payment_schedules', [
                    'amount_paid' => $newPaid,
                    'paid_amount' => $newPaid,
                    'paid_value' => $newPaid,
                    'amount_balance' => $newBalance,
                    'balance_amount' => $newBalance,
                    'status' => $isPaid ? 'paid' : 'partial',
                    'paid_at' => $isPaid ? $paidAt : null,
                    'paid_date' => $isPaid ? $paidDateOnly : null,
                    'updated_at' => now(),
                ]));

            $remaining = max(0.0, round($remaining - $applied, 2));
        }

        return $result;
    }

    /**
     * Split an amount applied to a single schedule into penalty -> interest -> principal.
     */
    public function splitScheduleAppliedAmount(object $schedule, float $applied): array
    {
        $penaltyTotal = max(0.0, (float) ($schedule->penalty_due ?? 0));
        $interestTotal = max(0.0, (float) ($schedule->interest_due ?? $schedule->interest_amount ?? $schedule->interest ?? 0));
        $principalTotal = max(0.0, (float) ($schedule->principal_due ?? $schedule->principal_amount ?? $schedule->principal ?? 0));
        $discount = max(0.0, (float) ($schedule->discount_amount ?? 0));
        $alreadyPaid = max(0.0, (float) ($schedule->paid_amount ?? $schedule->amount_paid ?? 0));

        // Assume discounts reduce interest first, then already-paid reduced penalty -> interest -> principal
        $effectiveInterest = max(0.0, $interestTotal - $discount);

        $paidPenaltyBefore = min($alreadyPaid, $penaltyTotal);
        $remBefore = max(0.0, $alreadyPaid - $paidPenaltyBefore);
        $paidInterestBefore = min($remBefore, $effectiveInterest);
        $remBefore = max(0.0, $remBefore - $paidInterestBefore);
        $paidPrincipalBefore = min($remBefore, $principalTotal);

        $unpaidPenalty = max(0.0, round($penaltyTotal - $paidPenaltyBefore, 2));
        $unpaidInterest = max(0.0, round($effectiveInterest - $paidInterestBefore, 2));
        $unpaidPrincipal = max(0.0, round($principalTotal - $paidPrincipalBefore, 2));

        $left = round($applied, 2);
        $penaltyPaid = min($left, $unpaidPenalty);
        $left = max(0.0, round($left - $penaltyPaid, 2));

        $interestPaid = min($left, $unpaidInterest);
        $left = max(0.0, round($left - $interestPaid, 2));

        $principalPaid = min($left, max($unpaidPrincipal, $left));

        return [
            'penalty' => round($penaltyPaid, 2),
            'interest' => round($interestPaid, 2),
            'principal' => round($principalPaid, 2),
        ];
    }

    /**
     * Recompute loan paid_amount, principal_paid, interest_paid, balance_amount, next_due_date, and status.
     */
    public function refreshLoanTotals(int $loanId): void
    {
        if (! Schema::connection($this->conn)->hasTable('loans')) {
            return;
        }

        $loanRow = DB::connection($this->conn)->table('loans')->where('id', $loanId)->first();
        if (! $loanRow) {
            return;
        }

        $paymentAmountColumn = 'amount';
        if (Schema::connection($this->conn)->hasColumn('loan_payments', 'total_paid_base')) {
            $paymentAmountColumn = 'total_paid_base';
        } elseif (Schema::connection($this->conn)->hasColumn('loan_payments', 'total_paid')) {
            $paymentAmountColumn = 'total_paid';
        }

        $paymentQuery = DB::connection($this->conn)->table('loan_payments')->where('loan_id', $loanId);
        if (Schema::connection($this->conn)->hasColumn('loan_payments', 'deleted_at')) {
            $paymentQuery->whereNull('deleted_at');
        }
        if (Schema::connection($this->conn)->hasColumn('loan_payments', 'status')) {
            $paymentQuery->whereRaw("LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'canceled', 'failed', 'void', 'deleted', 'rejected')");
        }

        $newPaidAmount = round((float) (clone $paymentQuery)->sum($paymentAmountColumn), 2);
        $principalPaidSum = Schema::connection($this->conn)->hasColumn('loan_payments', 'principal_paid')
            ? round((float) (clone $paymentQuery)->sum('principal_paid'), 2)
            : null;
        $interestPaidSum = Schema::connection($this->conn)->hasColumn('loan_payments', 'interest_paid')
            ? round((float) (clone $paymentQuery)->sum('interest_paid'), 2)
            : null;

        $scheduleBalance = 0.0;
        $hasScheduleBalance = false;
        $nextSchedule = null;

        if (Schema::connection($this->conn)->hasTable('loan_payment_schedules')) {
            $scheduleBalanceQuery = DB::connection($this->conn)->table('loan_payment_schedules')->where('loan_id', $loanId);
            if (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'deleted_at')) {
                $scheduleBalanceQuery->whereNull('deleted_at');
            }

            if (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'balance_amount')) {
                $scheduleBalance = round((float) (clone $scheduleBalanceQuery)->sum('balance_amount'), 2);
                $hasScheduleBalance = true;
            } elseif (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'amount_balance')) {
                $scheduleBalance = round((float) (clone $scheduleBalanceQuery)->sum('amount_balance'), 2);
                $hasScheduleBalance = true;
            }

            $nextScheduleQuery = clone $scheduleBalanceQuery;
            if (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'status')) {
                $nextScheduleQuery->whereIn('status', self::OPEN_SCHEDULE_STATUSES);
            }
            $nextSchedule = $nextScheduleQuery
                ->orderBy(Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'due_date') ? 'due_date' : 'id')
                ->orderBy('id')
                ->first();
        }

        if ($hasScheduleBalance) {
            $newBalanceAmount = max(0.0, $scheduleBalance);
        } else {
            $totalPayable = (float) ($loanRow->total_amount ?? $loanRow->total_payable_amount ?? $loanRow->principal_amount ?? 0);
            $newBalanceAmount = max(0.0, round($totalPayable - $newPaidAmount, 2));
        }

        $currentStatus = strtolower((string) ($loanRow->status ?? 'active'));
        if (in_array($currentStatus, ['written_off', 'cancelled', 'rejected'], true)) {
            $resolvedStatus = $loanRow->status;
        } elseif ($newBalanceAmount <= 0.005) {
            $newBalanceAmount = 0.0;
            $resolvedStatus = 'completed';
        } elseif (in_array($currentStatus, ['completed', 'closed'], true)) {
            $resolvedStatus = 'active';
        } else {
            $resolvedStatus = $loanRow->status ?? 'active';
        }

        $lastPayment = (clone $paymentQuery)
            ->orderByDesc(Schema::connection($this->conn)->hasColumn('loan_payments', 'paid_at') ? 'paid_at' : 'id')
            ->orderByDesc('id')
            ->first();

        $updatePayload = [
            'paid_amount' => $newPaidAmount,
            'balance_amount' => $newBalanceAmount,
            'status' => $resolvedStatus,
            'next_due_date' => $nextSchedule->due_date ?? null,
            'next_due_amount' => $nextSchedule ? round((float) ($nextSchedule->balance_amount ?? $nextSchedule->amount_balance ?? 0), 2) : 0,
            'last_payment_amount' => $lastPayment ? round((float) ($lastPayment->{$paymentAmountColumn} ?? 0), 2) : null,
            'last_payment_date' => $lastPayment ? substr((string) ($lastPayment->paid_date ?? $lastPayment->paid_at ?? ''), 0, 10) : null,
            'updated_at' => now(),
        ];

        if ($principalPaidSum !== null) {
            $updatePayload['principal_paid'] = $principalPaidSum;
        }
        if ($interestPaidSum !== null) {
            $updatePayload['interest_paid'] = $interestPaidSum;
        }
        if ($resolvedStatus === 'completed') {
            $updatePayload['collection_status'] = 'closed';
            $updatePayload['days_past_due'] = 0;
        }

        DB::connection($this->conn)->table('loans')->where('id', $loanId)->update($this->safeColumns('loans', $updatePayload));
    }

    protected function safeColumns(string $table, array $payload): array
    {
        if (! Schema::connection($this->conn)->hasTable($table)) {
            return [];
        }

        $columns = Schema::connection($this->conn)->getColumnListing($table);

        return array_intersect_key($payload, array_flip($columns));
    }
}
