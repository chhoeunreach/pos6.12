<?php

namespace Modules\LoanManagement\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Re-spread a loan's recorded payments over its existing schedule rows.
 *
 * Schedule amounts, due dates and discounts stay exactly as they are. Every schedule is set back
 * to unpaid in memory, then each payment (oldest first) fills the earliest schedules, split into
 * penalty -> interest -> principal like a new payment. plan() only calculates; apply() writes.
 *
 * Deposits ('loan') never touch the schedule. Loans with a pay-off / settlement / write-off
 * recovery, or that are written off or cancelled, are refused: those rewrote the schedule.
 */
class LoanPaymentReallocationService
{
    protected string $conn = 'mysql_loan';

    protected const EXCLUDED_PAYMENT_STATUSES = ['cancelled', 'canceled', 'failed', 'void', 'deleted', 'rejected'];

    protected const NOT_SCHEDULE_TYPES = ['loan', 'payoff', 'pay_off', 'recovery'];

    protected const CLOSING_TYPES = ['payoff', 'pay_off', 'recovery'];

    public function plan(int $loanId): array
    {
        $db = DB::connection($this->conn);
        $loan = $db->table('loans')->where('id', $loanId)->first();
        abort_if(! $loan, 404);

        $plan = [
            'loan' => $loan,
            'blocked' => null,
            'schedules' => [],
            'payments' => [],
            'totals' => [],
            'warnings' => [],
        ];

        if (in_array(strtolower((string) ($loan->status ?? '')), ['written_off', 'cancelled'], true)) {
            $plan['blocked'] = 'written_off';
        }

        $schedules = $this->scheduleQuery($loanId)->get()->values();
        $payments = $this->paymentQuery($loanId)->get()->values();

        if ($schedules->isEmpty()) {
            $plan['blocked'] = $plan['blocked'] ?? 'no_schedules';
        }
        if ($payments->contains(fn ($p) => in_array(strtolower((string) ($p->payment_type ?? '')), self::CLOSING_TYPES, true))
            || $schedules->contains(fn ($s) => in_array(strtolower((string) ($s->status ?? '')), ['pay off', 'payoff', 'pay_off', 'written_off'], true))) {
            $plan['blocked'] = $plan['blocked'] ?? 'payoff';
        }

        // Working copy of every schedule, set back to unpaid.
        $allocator = app(LoanScheduleAllocationService::class);
        $work = [];
        foreach ($schedules as $s) {
            $due = $this->scheduleDue($s);
            $discount = max(0.0, round((float) ($s->discount_amount ?? 0), 2));
            $work[$s->id] = [
                'row' => $s,
                'due' => $due,
                'discount' => $discount,
                'effective' => max(0.0, round($due - $discount, 2)),
                'paid' => 0.0,
                'paid_at' => null,
            ];
        }

        $schedulePayments = $payments->filter(fn ($p) => ! in_array(strtolower((string) ($p->payment_type ?? 'monthly')), self::NOT_SCHEDULE_TYPES, true));
        $unapplied = 0.0;

        foreach ($schedulePayments as $p) {
            $amount = round((float) ($p->total_paid_base ?? $p->total_paid ?? $p->amount ?? 0), 2);
            $paidAt = (string) ($p->paid_at ?: (($p->paid_date ?: now()->toDateString()).' 00:00:00'));
            $remaining = $amount;
            $split = ['principal' => 0.0, 'interest' => 0.0, 'penalty' => 0.0];
            $firstScheduleId = null;
            $touched = [];

            foreach ($work as $id => &$w) {
                if ($remaining <= 0.005) {
                    break;
                }
                $open = round($w['effective'] - $w['paid'], 2);
                if ($open <= 0.005) {
                    continue;
                }

                $applied = min($remaining, $open);
                if ($open > $remaining && round($open - $remaining, 2) <= 0.02) {
                    $applied = $open; // same rounding tolerance as a new payment
                }
                $applied = round($applied, 2);

                $snapshot = clone $w['row'];
                $snapshot->paid_amount = $w['paid'];
                $snapshot->amount_paid = $w['paid'];
                $parts = $allocator->splitScheduleAppliedAmount($snapshot, $applied);
                foreach (['principal', 'interest', 'penalty'] as $k) {
                    $split[$k] = round($split[$k] + $parts[$k], 2);
                }

                $firstScheduleId = $firstScheduleId ?? (int) $id;
                $touched[] = (int) ($w['row']->installment_no ?? 0) ?: (int) $id;
                $w['paid'] = round($w['paid'] + $applied, 2);
                if ($w['effective'] - $w['paid'] <= 0.005) {
                    $w['paid_at'] = $paidAt;
                }
                $remaining = max(0.0, round($remaining - $applied, 2));
            }
            unset($w);

            $unapplied = round($unapplied + $remaining, 2);
            $plan['payments'][] = [
                'id' => (int) $p->id,
                'receipt' => $p->receipt_number ?? null,
                'type' => $p->payment_type ?? 'monthly',
                'paid_date' => substr((string) ($p->paid_date ?? $p->paid_at ?? ''), 0, 10),
                'amount' => $amount,
                'schedule_before' => $p->schedule_id ? (int) $p->schedule_id : null,
                'schedule_after' => $firstScheduleId,
                'months' => $touched,
                'principal_before' => round((float) ($p->principal_paid ?? 0), 2),
                'interest_before' => round((float) ($p->interest_paid ?? 0), 2),
                'penalty_before' => round((float) ($p->penalty_amount ?? 0), 2),
                'principal_after' => $split['principal'],
                'interest_after' => $split['interest'],
                'penalty_after' => $split['penalty'],
                'unapplied' => $remaining,
            ];
        }

        // Deposits are listed for information only.
        foreach ($payments->filter(fn ($p) => strtolower((string) ($p->payment_type ?? '')) === 'loan') as $p) {
            $plan['payments'][] = [
                'id' => (int) $p->id, 'receipt' => $p->receipt_number ?? null, 'type' => 'loan',
                'paid_date' => substr((string) ($p->paid_date ?? $p->paid_at ?? ''), 0, 10),
                'amount' => round((float) ($p->total_paid_base ?? $p->total_paid ?? $p->amount ?? 0), 2),
                'schedule_before' => null, 'schedule_after' => null, 'months' => [],
                'principal_before' => 0, 'interest_before' => 0, 'penalty_before' => 0,
                'principal_after' => 0, 'interest_after' => 0, 'penalty_after' => 0, 'unapplied' => 0, 'deposit' => true,
            ];
        }

        $today = now()->toDateString();
        $balanceBefore = 0.0;
        $balanceAfter = 0.0;
        $paidBefore = 0.0;
        $paidAfter = 0.0;
        $changed = 0;
        foreach ($work as $id => $w) {
            $s = $w['row'];
            $oldPaid = round((float) ($s->paid_amount ?? $s->amount_paid ?? 0), 2);
            $oldBalance = round((float) ($s->balance_amount ?? $s->amount_balance ?? 0), 2);
            $newBalance = max(0.0, round($w['effective'] - $w['paid'], 2));
            $oldStatus = strtolower((string) ($s->status ?? ''));
            if ($newBalance <= 0.005) {
                $newStatus = 'paid';
                $newBalance = 0.0;
            } elseif (! empty($s->due_date) && $s->due_date < $today) {
                // Past due and not fully paid: the nightly overdue job keeps these as 'overdue'.
                $newStatus = ($w['paid'] > 0 && $oldStatus === 'partial') ? 'partial' : 'overdue';
            } elseif ($w['paid'] > 0) {
                $newStatus = 'partial';
            } else {
                $newStatus = in_array($oldStatus, ['pending', 'unpaid'], true) ? $oldStatus : 'unpaid';
            }

            $isChanged = abs($oldPaid - $w['paid']) > 0.005 || abs($oldBalance - $newBalance) > 0.005 || $oldStatus !== $newStatus;
            $changed += $isChanged ? 1 : 0;
            $balanceBefore += $oldBalance;
            $balanceAfter += $newBalance;
            $paidBefore += $oldPaid;
            $paidAfter += $w['paid'];

            $plan['schedules'][] = [
                'id' => (int) $id,
                'no' => $s->installment_no ?? null,
                'due_date' => $s->due_date ?? null,
                'due' => $w['due'],
                'discount' => $w['discount'],
                'paid_before' => $oldPaid,
                'paid_after' => $w['paid'],
                'balance_before' => $oldBalance,
                'balance_after' => $newBalance,
                'status_before' => $oldStatus,
                'status_after' => $newStatus,
                'paid_at_after' => $newStatus === 'paid' ? $w['paid_at'] : null,
                'changed' => $isChanged,
            ];
        }

        $paymentsChanged = collect($plan['payments'])->filter(fn ($p) => empty($p['deposit']) && (
            $p['schedule_before'] !== $p['schedule_after']
            || abs($p['principal_before'] - $p['principal_after']) > 0.005
            || abs($p['interest_before'] - $p['interest_after']) > 0.005
            || abs($p['penalty_before'] - $p['penalty_after']) > 0.005
        ))->count();

        $nonDeposit = collect($plan['payments'])->filter(fn ($p) => empty($p['deposit']));
        $plan['totals'] = [
            'interest_before' => round($nonDeposit->sum('interest_before'), 2),
            'interest_after' => round($nonDeposit->sum('interest_after'), 2),
            'principal_before' => round($nonDeposit->sum('principal_before'), 2),
            'principal_after' => round($nonDeposit->sum('principal_after'), 2),
            'schedule_payments' => round($schedulePayments->sum(fn ($p) => (float) ($p->total_paid_base ?? $p->total_paid ?? $p->amount ?? 0)), 2),
            'paid_before' => round($paidBefore, 2),
            'paid_after' => round($paidAfter, 2),
            'balance_before' => round($balanceBefore, 2),
            'balance_after' => round($balanceAfter, 2),
            'loan_balance' => round((float) ($loan->balance_amount ?? 0), 2),
            'unapplied' => $unapplied,
            'schedules_changed' => $changed,
            'payments_changed' => $paymentsChanged,
        ];
        $plan['has_changes'] = $changed > 0 || $paymentsChanged > 0
            || abs($plan['totals']['loan_balance'] - $plan['totals']['balance_after']) > 0.005;

        if ($unapplied > 0.005) {
            $plan['warnings'][] = 'overpaid';
        }

        return $plan;
    }

    /**
     * Recalculate inside a locked transaction and write it. $expectedBalanceAfter is the
     * "after" balance the person saw in the preview: if the data changed meanwhile, nothing is saved.
     */
    public function apply(int $loanId, float $expectedBalanceAfter): array
    {
        $db = DB::connection($this->conn);

        return $db->transaction(function () use ($db, $loanId, $expectedBalanceAfter) {
            $db->table('loans')->where('id', $loanId)->lockForUpdate()->first();
            $this->scheduleQuery($loanId)->lockForUpdate()->get();

            $plan = $this->plan($loanId);
            if ($plan['blocked']) {
                return ['success' => false, 'reason' => $plan['blocked'], 'plan' => $plan];
            }
            if (abs($plan['totals']['balance_after'] - $expectedBalanceAfter) > 0.005) {
                return ['success' => false, 'reason' => 'stale', 'plan' => $plan];
            }

            foreach ($plan['schedules'] as $s) {
                $db->table('loan_payment_schedules')->where('id', $s['id'])->update($this->safeColumns('loan_payment_schedules', [
                    'paid_amount' => $s['paid_after'],
                    'amount_paid' => $s['paid_after'],
                    'paid_value' => $s['paid_after'],
                    'balance_amount' => $s['balance_after'],
                    'amount_balance' => $s['balance_after'],
                    'status' => $s['status_after'],
                    'paid_at' => $s['paid_at_after'],
                    'paid_date' => $s['paid_at_after'] ? substr($s['paid_at_after'], 0, 10) : null,
                    'updated_at' => now(),
                ]));
            }

            foreach ($plan['payments'] as $p) {
                if (! empty($p['deposit'])) {
                    continue;
                }
                $db->table('loan_payments')->where('id', $p['id'])->update($this->safeColumns('loan_payments', [
                    'schedule_id' => $p['schedule_after'] ?? $p['schedule_before'],
                    'principal_paid' => $p['principal_after'],
                    'interest_paid' => $p['interest_after'],
                    'penalty_amount' => $p['penalty_after'],
                    'updated_at' => now(),
                ]));
            }

            app(LoanScheduleAllocationService::class)->refreshLoanTotals($loanId);
            $this->log($loanId, $plan);

            return ['success' => true, 'plan' => $plan];
        });
    }

    protected function scheduleQuery(int $loanId)
    {
        $query = DB::connection($this->conn)->table('loan_payment_schedules')->where('loan_id', $loanId);
        if (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if (Schema::connection($this->conn)->hasColumn('loan_payment_schedules', 'due_date')) {
            $query->orderBy('due_date');
        }

        return $query->orderBy('id');
    }

    protected function paymentQuery(int $loanId)
    {
        $query = DB::connection($this->conn)->table('loan_payments')->where('loan_id', $loanId);
        if (Schema::connection($this->conn)->hasColumn('loan_payments', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        if (Schema::connection($this->conn)->hasColumn('loan_payments', 'status')) {
            $query->whereRaw("LOWER(COALESCE(status, '')) NOT IN ('".implode("','", self::EXCLUDED_PAYMENT_STATUSES)."')");
        }

        $dateColumn = Schema::connection($this->conn)->hasColumn('loan_payments', 'paid_date') ? 'paid_date' : 'paid_at';

        return $query->orderBy($dateColumn)
            ->when(Schema::connection($this->conn)->hasColumn('loan_payments', 'paid_at') && $dateColumn !== 'paid_at', fn ($q) => $q->orderBy('paid_at'))
            ->orderBy('id');
    }

    protected function scheduleDue(object $s): float
    {
        $due = (float) ($s->schedule_amount ?? 0);
        if ($due <= 0) {
            $due = (float) ($s->amount_due ?? 0);
        }
        if ($due <= 0) {
            $due = (float) ($s->principal_due ?? $s->principal ?? 0)
                + (float) ($s->interest_due ?? $s->interest ?? 0)
                + (float) ($s->penalty_due ?? 0);
        }

        return round(max(0.0, $due), 2);
    }

    protected function log(int $loanId, array $plan): void
    {
        if (! Schema::connection($this->conn)->hasTable('loan_activity_logs')) {
            return;
        }

        try {
            $user = auth()->user();
            $userName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));
            DB::connection($this->conn)->table('loan_activity_logs')->insert($this->safeColumns('loan_activity_logs', [
                'user_id' => auth()->id(),
                'user_name_snapshot' => $userName ?: (($user->username ?? '') ?: 'System'),
                'action' => 'loan_payments_reallocated',
                'method' => 'POST',
                'route_name' => 'loan-management.loans.schedules.reallocate.apply',
                'source' => 'loan_payment_schedules',
                'subject_type' => 'loan',
                'subject_id' => $loanId,
                'response_status' => 200,
                'ip_address' => request()->ip(),
                'request_payload_json' => json_encode([
                    'totals' => $plan['totals'],
                    'schedules_before' => array_map(fn ($s) => [$s['id'], $s['paid_before'], $s['balance_before'], $s['status_before']], $plan['schedules']),
                    'payments_before' => array_map(fn ($p) => [$p['id'], $p['schedule_before'], $p['principal_before'], $p['interest_before'], $p['penalty_before']], $plan['payments']),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        } catch (\Throwable $e) {
            // Audit line is best effort.
        }
    }

    protected function safeColumns(string $table, array $payload): array
    {
        static $columns = [];
        $columns[$table] = $columns[$table] ?? Schema::connection($this->conn)->getColumnListing($table);

        return array_intersect_key($payload, array_flip($columns[$table]));
    }
}
