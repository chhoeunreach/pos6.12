<?php

namespace Modules\LoanManagement\Services\Reports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\LoanManagement\Support\LoanStatus;

/**
 * Branch-by-branch loan report for a day, week, month, year or any range.
 *
 * Every figure is worked out from the payment schedules and the payments themselves, never from the
 * per-loan cache columns (days_past_due, overdue_bucket, overdue_amount ...), which are often stale:
 *   - arrears as of a date  = schedule amounts due up to that date - repayments made up to that date
 *   - days past due          = that date - due date of the oldest instalment not covered by the repayments
 *   - outstanding            = all schedule amounts - repayments made up to that date
 *   - a closed/completed loan counts as closed from the date of its last payment
 * Down payments (payment_type "loan") are reported apart and never reduce the schedule.
 */
class LoanPortfolioReportService
{
    public const PERIODS = ['daily', 'weekly', 'monthly', 'yearly', 'custom'];

    /** Customer lists of the report. */
    public const LISTS = ['new', 'repaid', 'active', 'closed', 'late', 'bad'];

    protected const OPEN_STATUSES = ['active', 'confirmed'];
    protected const CLOSED_STATUSES = ['closed', 'completed'];
    // Still owed, but handed to collection: counted with the open loans (and usually as bad).
    protected const COLLECTION_STATUSES = ['written_off', 'write_off', 'defaulted', 'default', 'legal', 'overdue'];
    protected const SKIP_STATUSES = ['draft', 'cancelled', 'canceled', 'rejected', 'void'];
    protected const VOID_PAYMENT = ['cancelled', 'canceled', 'failed', 'void', 'deleted', 'rejected', 'reversed'];
    protected const EPS = 0.01;

    protected int $lateDays;
    protected int $badDays;

    public function __construct()
    {
        $this->lateDays = max(1, (int) config('loanmanagement.reports.late_days', 30));
        $this->badDays = max($this->lateDays + 1, (int) config('loanmanagement.reports.bad_days', 90));
    }

    public function lateDays(): int
    {
        return $this->lateDays;
    }

    public function badDays(): int
    {
        return $this->badDays;
    }

    protected function db()
    {
        return DB::connection('mysql_loan');
    }

    // ------------------------------------------------------------------
    // Period
    // ------------------------------------------------------------------

    /**
     * @return array{period: string, from: Carbon, to: Carbon, as_of: Carbon, label: string}
     */
    public function range(string $period, ?string $date = null, ?string $from = null, ?string $to = null): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'daily';
        $day = $this->parseDate($date) ?? Carbon::today();

        switch ($period) {
            case 'weekly':
                $start = $day->copy()->startOfWeek(Carbon::MONDAY);
                $end = $day->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();
                $label = $start->format('d/m/Y').' – '.$end->format('d/m/Y');
                break;
            case 'monthly':
                $start = $day->copy()->startOfMonth();
                $end = $day->copy()->endOfMonth()->startOfDay();
                $label = $start->format('m/Y');
                break;
            case 'yearly':
                $start = $day->copy()->startOfYear();
                $end = $day->copy()->endOfYear()->startOfDay();
                $label = $start->format('Y');
                break;
            case 'custom':
                $start = $this->parseDate($from) ?? $day->copy();
                $end = $this->parseDate($to) ?? $start->copy();
                if ($end->lt($start)) {
                    [$start, $end] = [$end, $start];
                }
                if ($start->diffInDays($end) > 3660) {
                    $start = $end->copy()->subDays(3660);
                }
                $label = $start->format('d/m/Y').' – '.$end->format('d/m/Y');
                break;
            default:
                $start = $day->copy();
                $end = $day->copy();
                $label = $day->format('d/m/Y');
        }

        // The portfolio (active / late / bad) is measured at the end of the period, but never in the future.
        $asOf = $end->copy()->min(Carbon::today());

        return ['period' => $period, 'from' => $start, 'to' => $end, 'as_of' => $asOf, 'label' => $label];
    }

    protected function parseDate(?string $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        try {
            if (preg_match('/^\d{4}$/', $value)) { // a year (yearly period)
                return Carbon::createFromDate((int) $value, 1, 1)->startOfDay();
            }
            if (preg_match('/^(\d{4})-(\d{1,2})$/', $value, $m)) { // a month (monthly period)
                return checkdate((int) $m[2], 1, (int) $m[1]) ? Carbon::createFromDate((int) $m[1], (int) $m[2], 1)->startOfDay() : null;
            }
            if (! preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
                return null;
            }

            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ------------------------------------------------------------------
    // Branches
    // ------------------------------------------------------------------

    /**
     * Loan branches, id => name. $allowed: loan branch ids the user may see (null = all).
     */
    public function branches(?array $allowed = null): array
    {
        return $this->db()->table('loan_business_locations')
            ->whereNull('deleted_at')
            ->when(is_array($allowed), fn ($q) => $q->whereIn('id', $allowed ?: [0]))
            ->orderBy('id')
            ->get(['id', 'name', 'location_code'])
            ->mapWithKeys(fn ($b) => [(int) $b->id => trim((string) $b->name) !== '' ? (string) $b->name : ('#'.$b->id)])
            ->all();
    }

    /**
     * Loan branch ids a POS user may see (null = every branch), from their permitted POS locations.
     */
    public function allowedBranchIds($user): ?array
    {
        $posIds = app(\Modules\LoanManagement\Services\BranchPermissionService::class)->getPermittedLocationIds($user);
        if ($posIds === null) {
            return null;
        }
        if (! $posIds) {
            return [];
        }

        return $this->db()->table('loan_business_locations')
            ->whereNull('deleted_at')
            ->whereIn('main_location_id', $posIds)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    // ------------------------------------------------------------------
    // Report
    // ------------------------------------------------------------------

    /**
     * @param  int[]  $branchIds  branches to include (already limited to what the user may see)
     */
    public function build(array $range, array $branchIds): array
    {
        $from = $range['from']->toDateString();
        $to = $range['to']->toDateString();
        $branchNames = $this->branches($branchIds);
        $branchIds = array_keys($branchNames);

        $rows = [];
        foreach ($branchNames as $id => $name) {
            $rows[$id] = $this->emptyRow($id, $name);
        }
        $methods = [];

        if ($branchIds) {
            $this->addNewLoans($rows, $branchIds, $from, $to);
            $this->addPayments($rows, $methods, $branchIds, $from, $to);
            $this->addDue($rows, $branchIds, $from, $to);
            $this->addPortfolio($rows, $branchIds, $range['as_of']);
            $this->addClosed($rows, $branchIds, $from, $to);
        }

        foreach ($rows as &$row) {
            $row['collection_rate'] = $row['due_amount'] > self::EPS ? round($row['repay_amount'] / $row['due_amount'] * 100, 1) : null;
            $row['par_rate'] = $row['outstanding'] > self::EPS ? round(($row['late_outstanding'] + $row['bad_outstanding']) / $row['outstanding'] * 100, 1) : null;
        }
        unset($row);

        $total = $this->emptyRow(0, 'Total');
        foreach ($rows as $row) {
            foreach ($row as $k => $v) {
                if (is_int($v) || is_float($v)) {
                    if (! in_array($k, ['branch_id', 'collection_rate', 'par_rate'], true)) {
                        $total[$k] += $v;
                    }
                }
            }
        }
        // A customer who paid at two branches is one customer in the total.
        $total['repay_customers'] = $branchIds ? $this->repayCustomers($branchIds, $from, $to) : 0;
        $total['collection_rate'] = $total['due_amount'] > self::EPS ? round($total['repay_amount'] / $total['due_amount'] * 100, 1) : null;
        $total['par_rate'] = $total['outstanding'] > self::EPS ? round(($total['late_outstanding'] + $total['bad_outstanding']) / $total['outstanding'] * 100, 1) : null;

        $methodTotals = [];
        foreach ($methods as $perBranch) {
            foreach ($perBranch as $m => $amount) {
                $methodTotals[$m] = ($methodTotals[$m] ?? 0) + $amount;
            }
        }
        arsort($methodTotals);

        return [
            'range' => $range,
            'late_days' => $this->lateDays,
            'bad_days' => $this->badDays,
            'rows' => $rows,
            'total' => $total,
            'methods' => $methods,
            'method_totals' => $methodTotals,
        ];
    }

    protected function repayCustomers(array $branchIds, string $from, string $to): int
    {
        return (int) $this->validPayments()
            ->whereIn('l.business_location_id', $branchIds)
            ->whereRaw($this->payDateSql().' BETWEEN ? AND ?', [$from, $to])
            ->whereRaw('NOT ('.$this->isDownPaymentSql().')')
            ->selectRaw('COUNT(DISTINCT COALESCE(NULLIF(p.customer_id, 0), -p.loan_id)) n')
            ->value('n');
    }

    protected function emptyRow(int $id, string $name): array
    {
        return [
            'branch_id' => $id, 'branch' => $name,
            // ភ្ញៀវរំលស់ — new loans in the period
            'new_count' => 0, 'new_principal' => 0.0, 'new_down' => 0.0, 'new_interest' => 0.0, 'new_total' => 0.0,
            // ភ្ញៀវសងប្រាក់ — repayments in the period (down payments apart)
            'repay_count' => 0, 'repay_customers' => 0, 'repay_amount' => 0.0, 'repay_interest_est' => 0.0,
            'repay_penalty' => 0.0, 'repay_discount' => 0.0, 'payoff_amount' => 0.0, 'down_count' => 0, 'down_amount' => 0.0,
            // due in the period, for the collection rate
            'due_count' => 0, 'due_amount' => 0.0,
            // ភ្ញៀវកំពុងដំណើរការ — open loans at the end of the period
            'active_count' => 0, 'outstanding' => 0.0, 'current_count' => 0,
            // late 1..lateDays, risk lateDays+1..badDays, bad > badDays (or written off / blacklisted / legal)
            'late1_count' => 0, 'late1_arrears' => 0.0,
            'late_count' => 0, 'late_arrears' => 0.0, 'late_outstanding' => 0.0,
            'bad_count' => 0, 'bad_arrears' => 0.0, 'bad_outstanding' => 0.0,
            // ភ្ញៀវបានសងគ្រប់ / បង់ផ្តាច់ — loans closed in the period
            'closed_count' => 0, 'payoff_count' => 0, 'closed_total' => 0.0,
            'collection_rate' => null, 'par_rate' => null,
        ];
    }

    protected function validLoans()
    {
        return $this->db()->table('loans as l')
            ->whereNull('l.deleted_at')
            ->whereRaw('LOWER(COALESCE(l.status, "")) NOT IN ("'.implode('","', self::SKIP_STATUSES).'")');
    }

    protected function validPayments()
    {
        return $this->db()->table('loan_payments as p')
            ->join('loans as l', 'l.id', '=', 'p.loan_id')
            ->whereNull('p.deleted_at')
            ->whereNull('l.deleted_at')
            ->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("'.implode('","', self::VOID_PAYMENT).'")');
    }

    /** SQL for the date of a payment. */
    protected function payDateSql(string $alias = 'p'): string
    {
        return 'DATE(COALESCE('.$alias.'.paid_date, '.$alias.'.payment_date, '.$alias.'.paid_at, '.$alias.'.created_at))';
    }

    protected function isDownPaymentSql(string $alias = 'p'): string
    {
        return 'LOWER(COALESCE('.$alias.'.payment_type, "")) IN ("loan", "initial", "down_payment", "downpayment", "deposit")';
    }

    protected function addNewLoans(array &$rows, array $branchIds, string $from, string $to): void
    {
        $q = $this->validLoans()
            ->whereIn('l.business_location_id', $branchIds)
            ->whereRaw('DATE(COALESCE(l.loan_date, l.created_at)) BETWEEN ? AND ?', [$from, $to])
            ->groupBy('l.business_location_id')
            ->selectRaw('l.business_location_id b, COUNT(*) n, SUM(COALESCE(l.principal_amount, l.financed_amount, 0)) principal,
                SUM(COALESCE(l.down_payment, 0)) down, SUM(COALESCE(l.interest_amount, 0)) interest,
                SUM(COALESCE(NULLIF(l.total_amount, 0), COALESCE(l.financed_amount, l.principal_amount, 0) + COALESCE(l.interest_amount, 0))) total');
        foreach ($q->get() as $r) {
            if (! isset($rows[(int) $r->b])) {
                continue;
            }
            $row = &$rows[(int) $r->b];
            $row['new_count'] = (int) $r->n;
            $row['new_principal'] = (float) $r->principal;
            $row['new_down'] = (float) $r->down;
            $row['new_interest'] = (float) $r->interest;
            $row['new_total'] = (float) $r->total;
            unset($row);
        }
    }

    protected function addPayments(array &$rows, array &$methods, array $branchIds, string $from, string $to): void
    {
        $date = $this->payDateSql();
        $down = $this->isDownPaymentSql();
        $amount = 'COALESCE(NULLIF(p.total_paid_base, 0), p.amount, 0)';
        // Interest part of a repayment, estimated with the loan's own interest share (the recorded
        // principal_paid / interest_paid split is not filled in reliably).
        $share = 'CASE WHEN COALESCE(l.total_amount, 0) > 0 THEN COALESCE(l.interest_amount, 0) / l.total_amount ELSE 0 END';

        $q = $this->validPayments()
            ->whereIn('l.business_location_id', $branchIds)
            ->whereRaw($date.' BETWEEN ? AND ?', [$from, $to])
            ->groupBy('l.business_location_id')
            ->selectRaw('l.business_location_id b,
                SUM(CASE WHEN '.$down.' THEN 0 ELSE 1 END) repay_n,
                COUNT(DISTINCT CASE WHEN '.$down.' THEN NULL ELSE COALESCE(NULLIF(p.customer_id, 0), -p.loan_id) END) repay_c,
                SUM(CASE WHEN '.$down.' THEN 0 ELSE '.$amount.' END) repay_amt,
                SUM(CASE WHEN '.$down.' THEN 0 ELSE '.$amount.' * '.$share.' END) repay_int,
                SUM(CASE WHEN '.$down.' THEN 0 ELSE COALESCE(p.penalty_amount, 0) END) pen,
                SUM(CASE WHEN '.$down.' THEN 0 ELSE COALESCE(p.discount_amount, 0) END) disc,
                SUM(CASE WHEN LOWER(COALESCE(p.payment_type, "")) = "payoff" THEN '.$amount.' ELSE 0 END) payoff,
                SUM(CASE WHEN '.$down.' THEN 1 ELSE 0 END) down_n,
                SUM(CASE WHEN '.$down.' THEN '.$amount.' ELSE 0 END) down_amt');
        foreach ($q->get() as $r) {
            if (! isset($rows[(int) $r->b])) {
                continue;
            }
            $row = &$rows[(int) $r->b];
            $row['repay_count'] = (int) $r->repay_n;
            $row['repay_customers'] = (int) $r->repay_c;
            $row['repay_amount'] = (float) $r->repay_amt;
            $row['repay_interest_est'] = round((float) $r->repay_int, 2);
            $row['repay_penalty'] = (float) $r->pen;
            $row['repay_discount'] = (float) $r->disc;
            $row['payoff_amount'] = (float) $r->payoff;
            $row['down_count'] = (int) $r->down_n;
            $row['down_amount'] = (float) $r->down_amt;
            unset($row);
        }

        // Money received by payment method (every payment, down payments included), for the cash count.
        $m = $this->validPayments()
            ->leftJoin('loan_payment_details as d', 'd.payment_id', '=', 'p.id')
            ->whereIn('l.business_location_id', $branchIds)
            ->whereRaw($date.' BETWEEN ? AND ?', [$from, $to])
            ->groupBy('l.business_location_id', 'method')
            ->selectRaw('l.business_location_id b, COALESCE(NULLIF(d.payment_method_snapshot, ""), NULLIF(p.payment_method_snapshot, ""), "Other") method,
                SUM(CASE WHEN d.id IS NULL THEN '.$amount.' ELSE COALESCE(NULLIF(d.amount_base, 0), d.amount, 0) END) amt');
        foreach ($m->get() as $r) {
            $name = self::methodName((string) $r->method);
            $methods[(int) $r->b][$name] = ($methods[(int) $r->b][$name] ?? 0) + (float) $r->amt;
        }
    }

    /** One name per payment method: "ABA", "ធនាគារអេប៊ីអេ (ABA)" ... → "ABA". */
    public static function methodName(string $raw): string
    {
        $s = mb_strtolower(trim($raw));
        $map = [
            'aba' => 'ABA', 'acleda' => 'ACLEDA', 'wing' => 'Wing', 'true money' => 'TrueMoney', 'truemoney' => 'TrueMoney',
            'cash' => 'Cash', 'សាច់ប្រាក់' => 'Cash', 'aeon' => 'AEON', 'card' => 'Card', 'bank' => 'Bank transfer',
            'import' => 'Import', 'advance' => 'Advance',
        ];
        foreach ($map as $needle => $name) {
            if (str_contains($s, $needle)) {
                return $name;
            }
        }

        return $raw === '' ? 'Other' : $raw;
    }

    protected function addDue(array &$rows, array $branchIds, string $from, string $to): void
    {
        $q = $this->validLoans()
            ->join('loan_payment_schedules as s', 's.loan_id', '=', 'l.id')
            ->whereNull('s.deleted_at')
            ->whereIn('l.business_location_id', $branchIds)
            ->whereBetween('s.due_date', [$from, $to])
            ->groupBy('l.business_location_id')
            ->selectRaw('l.business_location_id b, COUNT(*) n, SUM(COALESCE(NULLIF(s.amount_due, 0), NULLIF(s.schedule_amount, 0), s.total, 0)) amt');
        foreach ($q->get() as $r) {
            if (isset($rows[(int) $r->b])) {
                $rows[(int) $r->b]['due_count'] = (int) $r->n;
                $rows[(int) $r->b]['due_amount'] = (float) $r->amt;
            }
        }
    }

    protected function addClosed(array &$rows, array $branchIds, string $from, string $to): void
    {
        foreach ($this->closedLoans($branchIds, $from, $to) as $c) {
            if (! isset($rows[$c['branch_id']])) {
                continue;
            }
            $rows[$c['branch_id']]['closed_count']++;
            $rows[$c['branch_id']]['closed_total'] += $c['total'];
            if ($c['payoff']) {
                $rows[$c['branch_id']]['payoff_count']++;
            }
        }
    }

    /**
     * Loans closed or completed whose last payment falls in the period.
     */
    protected function closedLoans(array $branchIds, string $from, string $to): array
    {
        $date = $this->payDateSql();
        $last = $this->db()->table('loan_payments as p')
            ->whereNull('p.deleted_at')
            ->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("'.implode('","', self::VOID_PAYMENT).'")')
            ->groupBy('p.loan_id')
            ->selectRaw('p.loan_id, MAX('.$date.') last_paid, MAX(CASE WHEN LOWER(COALESCE(p.payment_type, "")) = "payoff" THEN 1 ELSE 0 END) has_payoff');

        return $this->validLoans()
            ->joinSub($last, 'lp', 'lp.loan_id', '=', 'l.id')
            ->whereIn('l.business_location_id', $branchIds)
            ->whereRaw('LOWER(COALESCE(l.status, "")) IN ("'.implode('","', self::CLOSED_STATUSES).'")')
            ->whereBetween('lp.last_paid', [$from, $to])
            ->get(['l.id', 'l.business_location_id', 'l.total_amount', 'lp.last_paid', 'lp.has_payoff'])
            ->map(fn ($r) => [
                'loan_id' => (int) $r->id, 'branch_id' => (int) $r->business_location_id,
                'total' => (float) $r->total_amount, 'closed_on' => (string) $r->last_paid, 'payoff' => (bool) $r->has_payoff,
            ])->all();
    }

    protected function addPortfolio(array &$rows, array $branchIds, Carbon $asOf): void
    {
        foreach ($this->portfolio($branchIds, $asOf) as $loan) {
            if (! isset($rows[$loan['branch_id']])) {
                continue;
            }
            $row = &$rows[$loan['branch_id']];
            $row['active_count']++;
            $row['outstanding'] += $loan['outstanding'];
            switch ($loan['stage']) {
                case 'bad':
                    $row['bad_count']++;
                    $row['bad_arrears'] += $loan['arrears'];
                    $row['bad_outstanding'] += $loan['outstanding'];
                    break;
                case 'late':
                    $row['late_count']++;
                    $row['late_arrears'] += $loan['arrears'];
                    $row['late_outstanding'] += $loan['outstanding'];
                    break;
                case 'late1':
                    $row['late1_count']++;
                    $row['late1_arrears'] += $loan['arrears'];
                    break;
                default:
                    $row['current_count']++;
            }
            unset($row);
        }
    }

    /**
     * Every loan open at $asOf with its arrears, days past due, outstanding and stage
     * (current | late1 = 1..lateDays | late = lateDays+1..badDays | bad).
     */
    public function portfolio(array $branchIds, Carbon $asOf): array
    {
        if (! $branchIds) {
            return [];
        }
        $day = $asOf->toDateString();
        $date = $this->payDateSql();

        $loans = $this->validLoans()
            ->leftJoin('loan_customers as c', 'c.id', '=', 'l.customer_id')
            ->whereIn('l.business_location_id', $branchIds)
            ->whereRaw('DATE(COALESCE(l.loan_date, l.created_at)) <= ?', [$day])
            ->whereRaw('LOWER(COALESCE(l.status, "")) IN ("'.implode('","', array_unique(array_merge(self::OPEN_STATUSES, LoanStatus::openValues(), self::COLLECTION_STATUSES, self::CLOSED_STATUSES))).'")')
            ->get([
                'l.id', 'l.business_location_id', 'l.status', 'l.customer_id', 'l.loan_number', 'l.loan_date',
                'l.customer_name_snapshot', 'l.customer_phone_snapshot', 'l.written_off_at', 'l.blacklisted_at',
                'l.collection_status', 'l.legal_stage', 'c.blacklist_status', 'c.blacklist_date',
            ])->keyBy('id');
        if ($loans->isEmpty()) {
            return [];
        }
        $ids = $loans->keys()->all();

        // Repayments up to $asOf, and the last payment date (closing date of closed loans).
        $paid = [];
        $lastPaid = [];
        foreach (array_chunk($ids, 2000) as $chunk) {
            $this->db()->table('loan_payments as p')
                ->whereIn('p.loan_id', $chunk)
                ->whereNull('p.deleted_at')
                ->whereRaw('LOWER(COALESCE(p.status, "")) NOT IN ("'.implode('","', self::VOID_PAYMENT).'")')
                ->groupBy('p.loan_id')
                ->selectRaw('p.loan_id,
                    SUM(CASE WHEN '.$this->isDownPaymentSql().' OR '.$date.' > ? THEN 0 ELSE COALESCE(NULLIF(p.total_paid_base, 0), p.amount, 0) + COALESCE(p.discount_amount, 0) END) paid,
                    MAX('.$date.') last_paid', [$day])
                ->get()
                ->each(function ($r) use (&$paid, &$lastPaid) {
                    $paid[(int) $r->loan_id] = (float) $r->paid;
                    $lastPaid[(int) $r->loan_id] = (string) $r->last_paid;
                });
        }

        // Schedules, oldest first.
        $schedules = [];
        foreach (array_chunk($ids, 2000) as $chunk) {
            $this->db()->table('loan_payment_schedules')
                ->whereIn('loan_id', $chunk)
                ->whereNull('deleted_at')
                ->orderBy('loan_id')->orderBy('due_date')->orderBy('installment_no')
                ->get(['loan_id', 'due_date', 'amount_due', 'schedule_amount', 'total'])
                ->each(function ($s) use (&$schedules) {
                    $amount = (float) $s->amount_due;
                    if ($amount <= 0) {
                        $amount = (float) $s->schedule_amount > 0 ? (float) $s->schedule_amount : (float) $s->total;
                    }
                    $schedules[(int) $s->loan_id][] = [(string) $s->due_date, $amount];
                });
        }

        $asOfTs = $asOf->copy()->startOfDay();
        $out = [];
        foreach ($loans as $id => $l) {
            $status = strtolower((string) $l->status);
            $closedOn = $lastPaid[$id] ?? null;
            if (in_array($status, self::CLOSED_STATUSES, true) && ($closedOn === null || $closedOn <= $day)) {
                continue; // already closed at $asOf
            }
            $repaid = $paid[$id] ?? 0.0;
            $all = 0.0;
            $dueSoFar = 0.0;
            $oldestUnpaid = null;
            $cum = 0.0;
            foreach ($schedules[$id] ?? [] as [$dueDate, $amount]) {
                $all += $amount;
                if ($dueDate <= $day) {
                    $dueSoFar += $amount;
                    $cum += $amount;
                    if ($oldestUnpaid === null && $cum - $repaid > self::EPS) {
                        $oldestUnpaid = $dueDate;
                    }
                }
            }
            $outstanding = max(0.0, round($all - $repaid, 2));
            // Fully repaid: not in the open portfolio, even if the status was never closed.
            if ($outstanding <= self::EPS && $all > self::EPS) {
                continue;
            }
            $arrears = max(0.0, round($dueSoFar - $repaid, 2));
            $dpd = ($oldestUnpaid !== null && $arrears > self::EPS) ? Carbon::parse($oldestUnpaid)->diffInDays($asOfTs) : 0;

            $flagged = ($l->written_off_at && substr((string) $l->written_off_at, 0, 10) <= $day)
                || ($l->blacklisted_at && substr((string) $l->blacklisted_at, 0, 10) <= $day)
                || ((int) ($l->blacklist_status ?? 0) === 1 && (! $l->blacklist_date || substr((string) $l->blacklist_date, 0, 10) <= $day))
                || in_array(strtolower((string) $l->collection_status), ['legal', 'write_off', 'written_off', 'blacklisted'], true)
                || trim((string) $l->legal_stage) !== '';

            if ($dpd > $this->badDays || ($flagged && $arrears > self::EPS) || ($l->written_off_at && substr((string) $l->written_off_at, 0, 10) <= $day)
                || in_array($status, ['written_off', 'write_off', 'defaulted', 'default', 'legal'], true)) {
                $stage = 'bad';
            } elseif ($dpd > $this->lateDays) {
                $stage = 'late';
            } elseif ($dpd > 0) {
                $stage = 'late1';
            } else {
                $stage = 'current';
            }

            $out[] = [
                'loan_id' => (int) $id,
                'loan_number' => (string) $l->loan_number,
                'branch_id' => (int) $l->business_location_id,
                'customer_id' => (int) $l->customer_id,
                'customer' => (string) $l->customer_name_snapshot,
                'phone' => (string) $l->customer_phone_snapshot,
                'loan_date' => substr((string) $l->loan_date, 0, 10),
                'outstanding' => $outstanding,
                'arrears' => $arrears,
                'dpd' => $dpd,
                'oldest_unpaid' => $oldestUnpaid,
                'last_paid' => $lastPaid[$id] ?? null,
                'stage' => $stage,
                'flagged' => (bool) $flagged,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Customer lists
    // ------------------------------------------------------------------

    /**
     * One customer list of the report, newest / worst first.
     *
     * @return array{rows: array, total: int, all: array}
     */
    public function customers(string $list, array $range, array $branchIds, string $search = '', int $limit = 50, int $offset = 0): array
    {
        $branchNames = $this->branches($branchIds);
        $branchIds = array_keys($branchNames);
        if (! $branchIds || ! in_array($list, self::LISTS, true)) {
            return ['rows' => [], 'total' => 0, 'all' => []];
        }
        $from = $range['from']->toDateString();
        $to = $range['to']->toDateString();

        switch ($list) {
            case 'new':
                $rows = $this->validLoans()
                    ->whereIn('l.business_location_id', $branchIds)
                    ->whereRaw('DATE(COALESCE(l.loan_date, l.created_at)) BETWEEN ? AND ?', [$from, $to])
                    ->orderByDesc('l.loan_date')->orderByDesc('l.id')
                    ->get(['l.id', 'l.loan_number', 'l.business_location_id', 'l.customer_name_snapshot', 'l.customer_phone_snapshot',
                        'l.loan_date', 'l.product_name_snapshot', 'l.principal_amount', 'l.down_payment', 'l.interest_amount', 'l.total_amount', 'l.installment_count'])
                    ->map(fn ($r) => [
                        'loan_id' => (int) $r->id, 'loan_number' => (string) $r->loan_number, 'branch_id' => (int) $r->business_location_id,
                        'customer' => (string) $r->customer_name_snapshot, 'phone' => (string) $r->customer_phone_snapshot,
                        'date' => substr((string) $r->loan_date, 0, 10), 'product' => (string) $r->product_name_snapshot,
                        'principal' => (float) $r->principal_amount, 'down' => (float) $r->down_payment,
                        'interest' => (float) $r->interest_amount, 'total' => (float) $r->total_amount, 'terms' => (int) $r->installment_count,
                    ])->all();
                break;

            case 'repaid':
                $date = $this->payDateSql();
                $rows = $this->validPayments()
                    ->whereIn('l.business_location_id', $branchIds)
                    ->whereRaw($date.' BETWEEN ? AND ?', [$from, $to])
                    ->whereRaw('NOT ('.$this->isDownPaymentSql().')')
                    ->orderByRaw($date.' DESC')->orderByDesc('p.id')
                    ->get(['p.id', 'p.loan_id', 'l.loan_number', 'l.business_location_id', 'l.customer_name_snapshot', 'l.customer_phone_snapshot',
                        'p.payment_type', 'p.amount', 'p.total_paid_base', 'p.penalty_amount', 'p.discount_amount', 'p.payment_method_snapshot',
                        'p.receipt_number', 'p.received_by_name_snapshot',
                        DB::raw($date.' as pay_date')])
                    ->map(fn ($r) => [
                        'loan_id' => (int) $r->loan_id, 'loan_number' => (string) $r->loan_number, 'branch_id' => (int) $r->business_location_id,
                        'customer' => (string) $r->customer_name_snapshot, 'phone' => (string) $r->customer_phone_snapshot,
                        'date' => (string) $r->pay_date, 'type' => (string) $r->payment_type,
                        'amount' => (float) $r->total_paid_base > 0 ? (float) $r->total_paid_base : (float) $r->amount, 'penalty' => (float) $r->penalty_amount,
                        'discount' => (float) $r->discount_amount, 'method' => self::methodName((string) $r->payment_method_snapshot),
                        'receipt' => (string) $r->receipt_number, 'by' => (string) $r->received_by_name_snapshot,
                    ])->all();
                break;

            case 'closed':
                $closed = collect($this->closedLoans($branchIds, $from, $to))->keyBy('loan_id');
                $info = $closed->isEmpty() ? collect() : $this->db()->table('loans')->whereIn('id', $closed->keys()->all())
                    ->get(['id', 'loan_number', 'customer_name_snapshot', 'customer_phone_snapshot', 'loan_date', 'total_amount', 'installment_count'])
                    ->keyBy('id');
                $rows = $closed->map(function ($c) use ($info) {
                    $r = $info[$c['loan_id']] ?? null;

                    return [
                        'loan_id' => $c['loan_id'], 'loan_number' => (string) ($r->loan_number ?? ''), 'branch_id' => $c['branch_id'],
                        'customer' => (string) ($r->customer_name_snapshot ?? ''), 'phone' => (string) ($r->customer_phone_snapshot ?? ''),
                        'loan_date' => substr((string) ($r->loan_date ?? ''), 0, 10), 'date' => $c['closed_on'],
                        'total' => $c['total'], 'kind' => $c['payoff'] ? 'payoff' : 'completed', 'terms' => (int) ($r->installment_count ?? 0),
                    ];
                })->sortByDesc('date')->values()->all();
                break;

            default: // active | late | bad
                $stages = ['active' => null, 'late' => ['late1', 'late'], 'bad' => ['bad']][$list];
                $rows = collect($this->portfolio($branchIds, $range['as_of']))
                    ->when($stages !== null, fn ($c) => $c->whereIn('stage', $stages))
                    ->sortByDesc(fn ($r) => sprintf('%06d%012.2f', $r['dpd'], $r['arrears']))
                    ->values()->all();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = array_values(array_filter($rows, fn ($r) => str_contains(mb_strtolower(($r['customer'] ?? '').' '.($r['phone'] ?? '').' '.($r['loan_number'] ?? '')), $needle)));
        }
        foreach ($rows as &$r) {
            $r['branch'] = $branchNames[$r['branch_id']] ?? ('#'.$r['branch_id']);
        }
        unset($r);

        return ['rows' => array_slice($rows, $offset, $limit), 'total' => count($rows), 'all' => $rows];
    }
}
