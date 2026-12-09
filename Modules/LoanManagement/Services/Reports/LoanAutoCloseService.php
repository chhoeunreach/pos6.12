<?php

namespace Modules\LoanManagement\Services\Reports;

use Illuminate\Support\Facades\DB;

/**
 * Closes open loans that are already fully repaid (repayments + discounts cover every installment) but were
 * never closed, for example because the repayments were not applied to the installments.
 * The loan becomes "completed", its unpaid installments are marked paid on the last payment day,
 * and the change is written to the loan's status log.
 */
class LoanAutoCloseService
{
    protected const OPEN_STATUSES = ['active', 'confirmed', 'overdue'];
    protected const DOWN_PAYMENT = ['loan', 'initial', 'down_payment', 'downpayment', 'deposit'];
    protected const EPS = 0.01;

    protected function db()
    {
        return DB::connection('mysql_loan');
    }

    /**
     * Open loans whose repayments cover every installment. A discount counts once: on the installments if they carry
     * it, otherwise on the receipts. Only posted receipts dated today or earlier count. $loanId: check just that loan.
     *
     * @return array<int, object> loan_id, loan_number, customer, branch_id, status, source_type, due_total, repaid, unpaid_rows, last_paid
     */
    public function candidates(?int $loanId = null): array
    {
        $today = now()->toDateString();
        $sched = $this->db()->table('loan_payment_schedules')->whereNull('deleted_at')
            ->when($loanId, fn ($q) => $q->where('loan_id', $loanId))
            ->selectRaw('loan_id,
                SUM(GREATEST(COALESCE(NULLIF(amount_due, 0), NULLIF(schedule_amount, 0), total, 0), 0)) gross,
                SUM(GREATEST(COALESCE(discount_amount, 0), 0)) disc,
                SUM(CASE WHEN LOWER(COALESCE(status, "")) NOT IN ("paid", "completed", "pay off") THEN 1 ELSE 0 END) unpaid_rows')
            ->groupBy('loan_id');
        $pay = $this->db()->table('loan_payments')->whereNull('deleted_at')
            ->when($loanId, fn ($q) => $q->where('loan_id', $loanId))
            ->whereRaw('LOWER(COALESCE(status, "")) IN ("'.implode('","', LoanCustomerGradeService::POSTED_PAYMENT).'")')
            ->whereRaw('LOWER(COALESCE(payment_type, "")) NOT IN ("'.implode('","', self::DOWN_PAYMENT).'")')
            ->whereRaw('DATE(COALESCE(paid_date, payment_date, paid_at, created_at)) <= ?', [$today])
            ->selectRaw('loan_id, SUM(COALESCE(NULLIF(total_paid_base, 0), amount, 0)) cash, SUM(GREATEST(COALESCE(discount_amount, 0), 0)) disc,
                MAX(DATE(COALESCE(paid_date, payment_date, paid_at, created_at))) last_paid')
            ->groupBy('loan_id');

        $due = 'CASE WHEN s.disc > 0 THEN s.gross - s.disc ELSE s.gross END';
        $repaid = 'p.cash + CASE WHEN s.disc > 0 THEN 0 ELSE p.disc END';

        return $this->db()->table('loans as l')
            ->joinSub($sched, 's', 's.loan_id', '=', 'l.id')
            ->joinSub($pay, 'p', 'p.loan_id', '=', 'l.id')
            ->whereNull('l.deleted_at')
            ->when($loanId, fn ($q) => $q->where('l.id', $loanId))
            ->whereRaw('LOWER(COALESCE(l.status, "")) IN ("'.implode('","', self::OPEN_STATUSES).'")')
            ->whereNull('l.written_off_at')
            ->whereRaw('LOWER(COALESCE(l.collection_status, "")) NOT IN ("write_off", "written_off")')
            ->whereRaw("({$due}) > ?", [self::EPS])
            ->whereRaw("({$repaid}) + ? >= ({$due})", [self::EPS])
            ->orderBy('l.id')
            ->selectRaw("l.id as loan_id, l.loan_number, l.customer_name_snapshot as customer, l.business_location_id as branch_id,
                l.status, l.source_type, ({$due}) due_total, ({$repaid}) repaid, s.unpaid_rows, p.last_paid")
            ->get()->all();
    }

    /**
     * Closes the candidates (or only counts them with $dryRun).
     *
     * @return array{count: int, closed: int, loans: array}
     */
    public function run(bool $dryRun = true, ?int $userId = null): array
    {
        $loans = $this->candidates();
        $closed = 0;
        if (! $dryRun) {
            foreach ($loans as $loan) {
                $this->db()->transaction(function () use ($loan, $userId, &$closed) {
                    // Lock the loan, then check again: a receipt may have been deleted or the loan changed since.
                    $row = $this->db()->table('loans')->where('id', $loan->loan_id)->lockForUpdate()->first(['status']);
                    if (! $row || ! $this->candidates((int) $loan->loan_id)) {
                        return;
                    }
                    $paidOn = $loan->last_paid ?: now()->toDateString();
                    $this->db()->table('loan_payment_schedules')
                        ->where('loan_id', $loan->loan_id)->whereNull('deleted_at')
                        ->whereRaw('LOWER(COALESCE(status, "")) NOT IN ("paid", "completed", "pay off")')
                        ->update([
                            'amount_paid' => DB::raw('GREATEST(COALESCE(amount_paid, 0), GREATEST(COALESCE(NULLIF(amount_due, 0), NULLIF(schedule_amount, 0), total, 0) - COALESCE(discount_amount, 0), 0))'),
                            'paid_amount' => DB::raw('GREATEST(COALESCE(paid_amount, 0), GREATEST(COALESCE(NULLIF(amount_due, 0), NULLIF(schedule_amount, 0), total, 0) - COALESCE(discount_amount, 0), 0))'),
                            'amount_balance' => 0,
                            'balance_amount' => 0,
                            'status' => 'paid',
                            'paid_date' => DB::raw('COALESCE(paid_date, '.$this->db()->getPdo()->quote($paidOn).')'),
                            'paid_at' => DB::raw('COALESCE(paid_at, '.$this->db()->getPdo()->quote($paidOn.' 00:00:00').')'),
                            'updated_at' => now(),
                        ]);
                    $this->db()->table('loans')->where('id', $loan->loan_id)->update([
                        'status' => 'completed',
                        'collection_status' => 'closed',
                        'days_past_due' => 0,
                        'overdue_amount' => 0,
                        'balance_amount' => 0,
                        'updated_at' => now(),
                    ]);
                    $this->db()->table('loan_status_logs')->insert([
                        'loan_id' => $loan->loan_id,
                        'from_status' => $row->status,
                        'to_status' => 'completed',
                        'changed_by' => $userId,
                        'changed_by_name_snapshot' => $userId ? null : 'System',
                        'note' => 'Closed automatically: repayments $'.number_format((float) $loan->repaid, 2).' cover all installments $'.number_format((float) $loan->due_total, 2).'. Last payment '.$paidOn.'.',
                        'changed_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $closed++;
                });
            }
        }

        return ['count' => count($loans), 'closed' => $closed, 'loans' => $loans];
    }
}
