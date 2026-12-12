<?php

namespace Modules\LoanManagement\Services\Reports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\LoanManagement\Support\LoanStatus;

/**
 * The five groups of the Admin Installment report, built from one definition.
 *
 * Every loan registered in the period (by loan date) is counted once, in exactly one of
 * Settled, Active or Bad, so Registered = Settled + Active + Bad:
 *
 *   Registered  status active / completed / written off (LoanStatus). Draft, pending,
 *               rejected and cancelled loans never started and are not counted.
 *   Settled     status completed (paid in full or paid off).
 *   Bad debt    status written off, or still open and "bad" in the collection portfolio:
 *               more than bad_days (90) days late, or flagged (legal / blacklist / written
 *               off date) with money overdue. Same rule as the Customer Report by Branch.
 *   Active      every other open loan.
 *
 * "General installments paid" is money received in the period (by payment date) on
 * registered loans: installments, pay-offs and recoveries. Down payments are not installments.
 * Imported payments store the whole amount as interest, so when a payment has no
 * principal recorded its principal / interest is split by the loan's own interest share.
 */
class AdminInstallmentSummaryService
{
    protected const VOID_PAYMENT = ['cancelled', 'canceled', 'failed', 'void', 'deleted', 'rejected', 'reversed'];

    /** Payment types that are installment money (down payments "loan" / "deposit", refunds ... are not). */
    protected const INSTALLMENT_TYPES = ['monthly', 'payoff', 'recovery'];

    /** @var array<int, array{stage: string, outstanding: float}>|null open loans today, by id */
    protected ?array $portfolio = null;

    public function __construct(protected LoanPortfolioReportService $portfolioService)
    {
    }

    /** Raw loan statuses counted as registered (the loan really started). */
    public static function registeredStatuses(): array
    {
        return LoanStatus::rawValues(LoanStatus::ACTIVE, LoanStatus::COMPLETED, LoanStatus::WRITTEN_OFF);
    }

    /**
     * Rows of the report, one per year ($by = 'year') or per month ($by = 'month').
     *
     * @param  callable  $applyFilters  fn ($query, string $loanAlias, string $loanDateColumn, ?string $dataAlias = null, ?string $dataDateColumn = null)
     *                                  applies the page filters (date range, branch, search) like the rest of the page
     * @param  string[]  $keys  the buckets to return, in order ("2026" or "2026-03")
     */
    public function rows(callable $applyFilters, string $by, array $keys): array
    {
        $rows = [];
        foreach ($keys as $key) {
            $rows[$key] = $this->emptyRow();
        }

        foreach ($this->classifiedLoans($applyFilters) as $loan) {
            $key = $by === 'month' ? substr($loan['loan_date'], 0, 7) : substr($loan['loan_date'], 0, 4);
            if (! isset($rows[$key])) {
                continue;
            }
            $row = &$rows[$key];
            $row['registered']['customers']++;
            $row['registered']['loan_amount'] += $loan['principal'];
            $row['registered']['interest'] += $loan['interest'];
            $row['registered']['total_interest'] += $loan['total'];

            switch ($loan['group']) {
                case 'paidOff':
                    $row['paid_off']['settled_customers']++;
                    $row['paid_off']['settled_principal'] += $loan['principal'];
                    $row['paid_off']['settled_interest'] += $loan['interest'];
                    $row['paid_off']['settled_penalties'] += $loan['penalty_paid'];
                    $row['paid_off']['prepayment_discount'] += $loan['discount'];
                    break;
                case 'badDebt':
                    $row['bad_debt']['bad_customers']++;
                    $row['bad_debt']['bad_principal'] += $loan['principal'];
                    $row['bad_debt']['bad_interest'] += $loan['interest'];
                    $row['bad_debt']['bad_total'] += $loan['outstanding'];
                    break;
                default:
                    $row['active']['active_customers']++;
                    $row['active']['active_principal'] += $loan['principal'];
                    $row['active']['active_monthly_interest'] += $loan['monthly_interest'];
                    $row['active']['active_total_interest'] += $loan['outstanding'];
            }
            unset($row);
        }

        foreach ($this->paymentTotals($applyFilters, $by) as $key => $paid) {
            if (isset($rows[$key])) {
                $rows[$key]['general_paid'] = $paid;
            }
        }

        foreach ($rows as &$row) {
            array_walk_recursive($row, function (&$v) {
                if (is_float($v)) {
                    $v = round($v, 2);
                }
            });
        }
        unset($row);

        return $rows;
    }

    /**
     * Loan ids behind one cell of the report, for the detail list.
     *
     * @param  string  $group  all | registered | generalPaid | paidOff | active | badDebt
     */
    public function loanIds(callable $applyFilters, string $group, int $year, ?int $month = null): array
    {
        $prefix = $month ? sprintf('%04d-%02d', $year, $month) : sprintf('%04d', $year);

        if ($group === 'generalPaid') {
            $q = $this->paymentQuery($applyFilters);
            $q->whereRaw('DATE_FORMAT('.$this->payDateSql().', "'.($month ? '%Y-%m' : '%Y').'") = ?', [$prefix]);

            return $q->distinct()->pluck('p.loan_id')->map(fn ($id) => (int) $id)->all();
        }

        $ids = [];
        foreach ($this->classifiedLoans($applyFilters) as $loan) {
            if (strncmp($loan['loan_date'], $prefix, strlen($prefix)) !== 0) {
                continue;
            }
            if (in_array($group, ['all', 'registered'], true) || $loan['group'] === $group) {
                $ids[] = $loan['id'];
            }
        }

        return $ids;
    }

    /**
     * Every registered loan of the filters with its group and amounts.
     *
     * @return array<int, array>
     */
    public function classifiedLoans(callable $applyFilters): array
    {
        if (! is_object($applyFilters)) {
            return $this->classify($applyFilters);
        }

        return $this->classified[spl_object_id($applyFilters)] ??= $this->classify($applyFilters);
    }

    /** @var array<int, array> classified loans per filter closure, for this request */
    protected array $classified = [];

    protected function classify(callable $applyFilters): array
    {
        $q = DB::connection('mysql_loan')->table('loans as l');
        $applyFilters($q, 'l', 'loan_date');
        $loans = $q->whereIn(DB::raw('LOWER(COALESCE(l.status, ""))'), self::registeredStatuses())
            ->get([
                'l.id', 'l.loan_date', 'l.status', 'l.principal_amount', 'l.interest_amount', 'l.total_amount',
                'l.installment_count', 'l.duration_months',
            ]);
        if ($loans->isEmpty()) {
            return [];
        }

        $portfolio = $this->portfolio();
        $extras = $this->paymentExtras($loans->pluck('id')->all());

        $out = [];
        foreach ($loans as $l) {
            $id = (int) $l->id;
            $canonical = LoanStatus::normalize($l->status);
            $open = $portfolio[$id] ?? null;

            if ($canonical === LoanStatus::COMPLETED) {
                $group = 'paidOff';
            } elseif ($canonical === LoanStatus::WRITTEN_OFF || ($open && $open['stage'] === 'bad')) {
                $group = 'badDebt';
            } else {
                $group = 'active';
            }

            $interest = (float) $l->interest_amount;
            $terms = max(1, (int) ($l->installment_count ?: $l->duration_months ?: 1));
            $out[] = [
                'id' => $id,
                'loan_date' => substr((string) $l->loan_date, 0, 10),
                'group' => $group,
                'principal' => (float) $l->principal_amount,
                'interest' => $interest,
                'monthly_interest' => $interest / $terms,
                'total' => (float) $l->total_amount,
                // Still owed today; 0 for settled loans and for open loans already repaid in full.
                'outstanding' => $group === 'paidOff' ? 0.0 : (float) ($open['outstanding'] ?? 0),
                'penalty_paid' => $extras[$id]['penalty'] ?? 0.0,
                'discount' => $extras[$id]['discount'] ?? 0.0,
            ];
        }

        return $out;
    }

    /** Open loans of every branch as of today: stage (current / late1 / late / bad) and outstanding. */
    protected function portfolio(): array
    {
        if ($this->portfolio !== null) {
            return $this->portfolio;
        }

        $branchIds = DB::connection('mysql_loan')->table('loans')
            ->whereNull('deleted_at')
            ->whereNotNull('business_location_id')
            ->distinct()
            ->pluck('business_location_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->portfolio = [];
        foreach ($this->portfolioService->portfolio($branchIds, Carbon::today()) as $loan) {
            $this->portfolio[$loan['loan_id']] = ['stage' => $loan['stage'], 'outstanding' => (float) $loan['outstanding']];
        }

        return $this->portfolio;
    }

    /** Penalties and discounts paid on each loan, all time. */
    protected function paymentExtras(array $loanIds): array
    {
        $out = [];
        foreach (array_chunk($loanIds, 2000) as $chunk) {
            DB::connection('mysql_loan')->table('loan_payments as p')
                ->whereIn('p.loan_id', $chunk)
                ->whereNull('p.deleted_at')
                ->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("'.implode('","', self::VOID_PAYMENT).'")')
                ->groupBy('p.loan_id')
                ->selectRaw('p.loan_id, COALESCE(SUM(p.penalty_amount), 0) penalty, COALESCE(SUM(p.discount_amount), 0) discount')
                ->get()
                ->each(function ($r) use (&$out) {
                    $out[(int) $r->loan_id] = ['penalty' => (float) $r->penalty, 'discount' => (float) $r->discount];
                });
        }

        return $out;
    }

    /** Installment payments of the filters, by payment date, with principal / interest split. */
    protected function paymentTotals(callable $applyFilters, string $by): array
    {
        $amount = 'COALESCE(NULLIF(p.total_paid_base, 0), p.amount, 0)';
        $penalty = 'COALESCE(p.penalty_amount, 0)';
        $net = 'GREATEST('.$amount.' - '.$penalty.', 0)';
        // Interest part from the schedules, which hold the real principal / interest of each
        // installment: the paid installment's own share, else the loan's whole schedule
        // (pay-offs), else the loan's interest / (principal + interest).
        // Multiply before dividing so MySQL does not round the share to 4 decimals first.
        $part = fn (string $num, string $den) => 'LEAST('.$net.', GREATEST(0, 1.0 * '.$net.' * '.$num.' / '.$den.'))';
        $interestSplit = 'COALESCE('
            .'CASE WHEN COALESCE(s.amount_due, 0) > 0 THEN '.$part('COALESCE(s.interest_due, 0)', 's.amount_due').' END, '
            .'CASE WHEN COALESCE(st.due, 0) > 0 THEN '.$part('st.interest', 'st.due').' END, '
            .'CASE WHEN COALESCE(l.principal_amount, 0) + COALESCE(l.interest_amount, 0) > 0 THEN '
            .$part('COALESCE(l.interest_amount, 0)', '(COALESCE(l.principal_amount, 0) + COALESCE(l.interest_amount, 0))').' END, 0)';
        $recorded = 'COALESCE(p.principal_paid, 0) > 0';
        $interest = 'CASE WHEN '.$recorded.' THEN COALESCE(p.interest_paid, 0) ELSE '.$interestSplit.' END';
        $principal = 'CASE WHEN '.$recorded.' THEN p.principal_paid ELSE '.$net.' - '.$interestSplit.' END';
        $bucket = 'DATE_FORMAT('.$this->payDateSql().', "'.($by === 'month' ? '%Y-%m' : '%Y').'")';

        $q = $this->paymentQuery($applyFilters);
        $scheduleTotals = DB::connection('mysql_loan')->table('loan_payment_schedules')
            ->whereNull('deleted_at')
            ->groupBy('loan_id')
            ->selectRaw('loan_id, SUM(COALESCE(amount_due, 0)) due, SUM(COALESCE(interest_due, 0)) interest');
        $q->leftJoin('loan_payment_schedules as s', function ($join) {
            $join->on('s.id', '=', 'p.schedule_id')->whereNull('s.deleted_at');
        })
            ->leftJoinSub($scheduleTotals, 'st', 'st.loan_id', '=', 'l.id');

        $out = [];
        foreach ($q->groupByRaw($bucket)->selectRaw($bucket.' bucket,
                    COALESCE(SUM('.$principal.'), 0) principal_paid,
                    COALESCE(SUM('.$interest.'), 0) interest_paid,
                    COALESCE(SUM(p.discount_amount), 0) discount,
                    COALESCE(SUM('.$penalty.'), 0) penalty')->get() as $r) {
            $out[(string) $r->bucket] = [
                'principal_paid' => round((float) $r->principal_paid, 2),
                'interest_paid' => round((float) $r->interest_paid, 2),
                'interest_deducted' => round((float) $r->discount, 2),
                'penalties_received' => round((float) $r->penalty, 2),
            ];
        }

        return $out;
    }

    /** Valid installment / pay-off payments on registered loans, filtered like the page (payment date in range). */
    protected function paymentQuery(callable $applyFilters)
    {
        $q = DB::connection('mysql_loan')->table('loan_payments as p')
            ->join('loans as l', 'l.id', '=', 'p.loan_id');
        $applyFilters($q, 'l', 'loan_date', 'p', 'paid_date');

        return $q->whereIn(DB::raw('LOWER(COALESCE(l.status, ""))'), self::registeredStatuses())
            ->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("'.implode('","', self::VOID_PAYMENT).'")')
            ->where(function ($w) {
                // Installments, pay-offs and recoveries; an untyped payment counts when it paid a schedule.
                $w->whereRaw('LOWER(COALESCE(p.payment_type, "")) IN ("'.implode('","', self::INSTALLMENT_TYPES).'")')
                    ->orWhereRaw('(COALESCE(p.payment_type, "") = "" AND p.schedule_id IS NOT NULL)');
            });
    }

    protected function payDateSql(): string
    {
        return 'p.paid_date'; // the same column the page's date filter uses
    }

    public function emptyRow(): array
    {
        return [
            'registered' => ['customers' => 0, 'loan_amount' => 0.0, 'interest' => 0.0, 'total_interest' => 0.0],
            'general_paid' => ['principal_paid' => 0.0, 'interest_paid' => 0.0, 'interest_deducted' => 0.0, 'penalties_received' => 0.0],
            'paid_off' => ['settled_customers' => 0, 'settled_principal' => 0.0, 'settled_interest' => 0.0, 'settled_penalties' => 0.0, 'prepayment_discount' => 0.0],
            'active' => ['active_customers' => 0, 'active_principal' => 0.0, 'active_monthly_interest' => 0.0, 'active_total_interest' => 0.0],
            'bad_debt' => ['bad_customers' => 0, 'bad_principal' => 0.0, 'bad_interest' => 0.0, 'bad_total' => 0.0],
        ];
    }
}
