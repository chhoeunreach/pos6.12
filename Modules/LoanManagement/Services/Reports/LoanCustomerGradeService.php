<?php

namespace Modules\LoanManagement\Services\Reports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grades every loan customer from their real payment history:
 *   A good   — on time >= 90% and never more than 7 days late
 *   B medium — on time 70–90%, or late 8–30 days
 *   C risk   — late 31–90 days now or in the last 12 months, on time < 70%, or 2+ broken promises
 *   D bad    — more than 90 days late now or in the last 12 months, written off, legal case or blacklisted
 *   N new    — fewer than 3 installments due yet, nothing bad known
 *
 * Repayments are matched to installments oldest first, so the day an installment was fully paid is known.
 */
class LoanCustomerGradeService
{
    public const GRADES = ['A', 'B', 'C', 'D', 'N'];

    protected const SKIP_STATUSES = ['draft', 'cancelled', 'canceled', 'rejected', 'void'];
    protected const CLOSED_STATUSES = ['closed', 'completed'];
    protected const WRITTEN_OFF = ['written_off', 'write_off', 'defaulted', 'default'];
    /** Only posted receipts count (pending / reversed / void do not). */
    public const POSTED_PAYMENT = ['confirmed', 'completed', 'paid', 'approved', 'success', 'posted'];
    protected const DOWN_PAYMENT = ['loan', 'initial', 'down_payment', 'downpayment', 'deposit'];
    protected const EPS = 0.01;

    protected int $graceDays;
    protected int $months;

    public function __construct()
    {
        $this->graceDays = max(0, (int) config('loanmanagement.grades.grace_days', 3));
        $this->months = max(1, (int) config('loanmanagement.grades.months', 12));
    }

    protected function db()
    {
        return DB::connection('mysql_loan');
    }

    public function ready(): bool
    {
        try {
            return Schema::connection('mysql_loan')->hasTable('loan_customer_grades');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function label(string $grade, bool $km = true): string
    {
        $labels = [
            'A' => ['Good', 'ល្អ'], 'B' => ['Medium', 'មធ្យម'], 'C' => ['Risk', 'ហានិភ័យ'],
            'D' => ['Bad', 'ខូច'], 'N' => ['New', 'ថ្មី'],
        ];

        return $labels[$grade][$km ? 1 : 0] ?? $grade;
    }

    /**
     * Works out the grade of every customer who has a loan.
     *
     * @return array<int, array> customer_id => grade row
     */
    public function compute(?Carbon $today = null): array
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $day = $today->toDateString();
        $windowStart = $today->copy()->subMonthsNoOverflow($this->months)->toDateString();

        $loans = $this->db()->table('loans as l')
            ->leftJoin('loan_customers as c', 'c.id', '=', 'l.customer_id')
            ->whereNull('l.deleted_at')
            ->whereNotNull('l.customer_id')
            ->whereRaw('LOWER(COALESCE(l.status, "")) NOT IN ("'.implode('","', self::SKIP_STATUSES).'")')
            ->get([
                'l.id', 'l.customer_id', 'l.business_location_id', 'l.status', 'l.loan_date', 'l.created_at',
                'l.written_off_at', 'l.blacklisted_at', 'l.collection_status', 'l.legal_stage', 'l.broken_ptp_count',
                'c.blacklist_status', 'c.blacklist_date',
            ]);
        if ($loans->isEmpty()) {
            return [];
        }
        $ids = $loans->pluck('id')->all();

        $schedules = [];
        $repayments = [];
        foreach (array_chunk($ids, 2000) as $chunk) {
            $this->db()->table('loan_payment_schedules')->whereIn('loan_id', $chunk)->whereNull('deleted_at')
                ->orderBy('loan_id')->orderBy('due_date')->orderBy('installment_no')
                ->get(['loan_id', 'due_date', 'amount_due', 'schedule_amount', 'total', 'discount_amount'])
                ->each(function ($s) use (&$schedules) {
                    $amount = (float) $s->amount_due;
                    if ($amount <= 0) {
                        $amount = (float) $s->schedule_amount > 0 ? (float) $s->schedule_amount : (float) $s->total;
                    }
                    if ($amount > self::EPS && $s->due_date) {
                        $schedules[(int) $s->loan_id][] = [substr((string) $s->due_date, 0, 10), $amount, max(0.0, (float) $s->discount_amount)];
                    }
                });

            $this->db()->table('loan_payments as p')->whereIn('p.loan_id', $chunk)->whereNull('p.deleted_at')
                ->whereRaw('LOWER(COALESCE(p.status, "")) IN ("'.implode('","', self::POSTED_PAYMENT).'")')
                ->whereRaw('LOWER(COALESCE(p.payment_type, "")) NOT IN ("'.implode('","', self::DOWN_PAYMENT).'")')
                ->whereRaw('DATE(COALESCE(p.paid_date, p.payment_date, p.paid_at, p.created_at)) <= ?', [$day])
                ->selectRaw('p.loan_id, DATE(COALESCE(p.paid_date, p.payment_date, p.paid_at, p.created_at)) d,
                    COALESCE(NULLIF(p.total_paid_base, 0), p.amount, 0) cash, COALESCE(p.discount_amount, 0) discount')
                ->orderBy('p.loan_id')->orderBy('d')->orderBy('p.id')
                ->get()
                ->each(function ($p) use (&$repayments) {
                    if (((float) $p->cash > 0 || (float) $p->discount > 0) && $p->d) {
                        $repayments[(int) $p->loan_id][] = [(string) $p->d, (float) $p->cash, max(0.0, (float) $p->discount)];
                    }
                });
        }

        $out = [];
        foreach ($loans->groupBy('customer_id') as $customerId => $customerLoans) {
            $judged = [];      // [due_date, days_late] of installments due by today
            $currentDpd = 0;
            $open = 0;
            $closed = 0;
            $outstanding = 0.0;
            $broken = 0;
            $flag = null;
            $latest = null;

            foreach ($customerLoans as $loan) {
                $status = strtolower((string) $loan->status);
                $isClosed = in_array($status, self::CLOSED_STATUSES, true);
                $broken += (int) $loan->broken_ptp_count;
                $loanDate = (string) ($loan->loan_date ?: $loan->created_at);
                if ($latest === null || $loanDate > $latest[0]) {
                    $latest = [$loanDate, (int) $loan->business_location_id];
                }

                if ($loan->blacklisted_at && substr((string) $loan->blacklisted_at, 0, 10) <= $day) {
                    $flag = $flag ?: 'blacklisted';
                }
                if ($loan->written_off_at || in_array($status, self::WRITTEN_OFF, true) || in_array(strtolower((string) $loan->collection_status), ['write_off', 'written_off'], true)) {
                    $flag = $flag ?: 'written off';
                }

                // A discount counts once: on the installments if they carry it, otherwise on the receipts (dated).
                $sched = $schedules[(int) $loan->id] ?? [];
                $schedDiscount = array_sum(array_column($sched, 2)) > self::EPS;
                $sched = array_map(fn ($x) => [$x[0], $schedDiscount ? max(0.0, $x[1] - $x[2]) : $x[1]], $sched);
                $pays = array_map(fn ($x) => [$x[0], $x[1] + ($schedDiscount ? 0.0 : $x[2])], $repayments[(int) $loan->id] ?? []);
                $paidTotal = array_sum(array_column($pays, 1));
                $dueTotal = array_sum(array_column($sched, 1));
                $loanOutstanding = max(0.0, $dueTotal - $paidTotal);
                $isOpen = ! $isClosed && $loanOutstanding > self::EPS;
                $isOpen ? $open++ : $closed++;
                if ($isOpen) {
                    $outstanding += $loanOutstanding;
                    if (trim((string) $loan->legal_stage) !== '' || strtolower((string) $loan->collection_status) === 'legal' || $status === 'legal') {
                        $flag = $flag ?: 'legal case';
                    }
                }
                $lastPaid = $pays ? end($pays)[0] : null;

                // Match repayments to installments, oldest first: the day each installment was covered.
                $cum = 0.0;
                $pi = 0;
                $covered = 0.0;
                foreach ($sched as [$due, $amount]) {
                    $cum += $amount;
                    $paidOn = null;
                    while ($covered + self::EPS < $cum && $pi < count($pays)) {
                        $covered += $pays[$pi][1];
                        $paidOn = $pays[$pi][0];
                        $pi++;
                    }
                    if ($covered + self::EPS >= $cum) {
                        $paidOn = $paidOn ?? ($pi > 0 ? $pays[$pi - 1][0] : null);
                    } elseif ($isClosed) {
                        if ($lastPaid === null) {
                            continue; // closed with no receipt at all: nothing shows when it was settled, so it is not judged
                        }
                        $paidOn = $lastPaid; // closed with less paid (settled / discount not recorded): settled on its last payment
                    } else {
                        $paidOn = null;
                    }

                    if ($due > $day) {
                        continue; // not due yet
                    }
                    if ($paidOn === null) {
                        $late = Carbon::parse($due)->diffInDays($today);
                        $currentDpd = max($currentDpd, $late);
                    } else {
                        $late = $paidOn > $due ? Carbon::parse($due)->diffInDays(Carbon::parse($paidOn)) : 0;
                    }
                    $judged[] = [$due, $late, $paidOn ?? $day];
                }
            }

            $first = $customerLoans->first();
            if ((int) ($first->blacklist_status ?? 0) === 1 && (! $first->blacklist_date || substr((string) $first->blacklist_date, 0, 10) <= $day)) {
                $flag = $flag ?: 'blacklisted';
            }

            // Installments due or settled in the last 12 months (a late payment made recently still counts);
            // with less than 3 there, the whole history.
            $window = array_values(array_filter($judged, fn ($j) => $j[0] >= $windowStart || $j[2] >= $windowStart));
            if (count($window) < 3) {
                $window = $judged;
            }
            $count = count($window);
            $lateCount = count(array_filter($window, fn ($j) => $j[1] > $this->graceDays));
            $maxLate = $window ? max(array_column($window, 1)) : 0;
            $onTime = $count ? round(($count - $lateCount) / $count * 100, 1) : null;

            [$grade, $reason] = $this->grade($count, $onTime, $maxLate, $currentDpd, $broken, $flag);

            $branchList = array_values(array_unique(array_map(fn ($l) => (int) $l->business_location_id, $customerLoans->all())));
            sort($branchList);
            $out[(int) $customerId] = [
                'customer_id' => (int) $customerId,
                'branch_id' => $latest[1] ?? null,
                'branch_list' => ','.implode(',', $branchList).',',
                'grade' => $grade,
                'reason' => $reason,
                'on_time_rate' => $onTime,
                'installments' => $count,
                'late_installments' => $lateCount,
                'max_late_days' => (int) $maxLate,
                'current_dpd' => (int) $currentDpd,
                'open_loans' => $open,
                'closed_loans' => $closed,
                'broken_promises' => $broken,
                'outstanding' => round($outstanding, 2),
            ];
        }

        return $out;
    }

    /** @return array{0: string, 1: string} grade and the reason, in Khmer */
    public function grade(int $count, ?float $onTime, int $maxLate, int $currentDpd, int $broken, ?string $flag): array
    {
        $flags = ['written off' => 'បានលុបបំណុល', 'legal case' => 'ករណីផ្លូវច្បាប់', 'blacklisted' => 'បញ្ជីខ្មៅ'];
        if ($flag !== null) {
            return ['D', $flags[$flag] ?? $flag];
        }
        if ($currentDpd > 90) {
            return ['D', "កំពុងយឺត {$currentDpd} ថ្ងៃ"];
        }
        if ($maxLate > 90) {
            return ['D', "ធ្លាប់យឺត {$maxLate} ថ្ងៃ ក្នុង {$this->months} ខែ"];
        }
        if ($currentDpd > 30) {
            return ['C', "កំពុងយឺត {$currentDpd} ថ្ងៃ"];
        }
        if ($maxLate > 30) {
            return ['C', "ធ្លាប់យឺត {$maxLate} ថ្ងៃ ក្នុង {$this->months} ខែ"];
        }
        if ($broken >= 2) {
            return ['C', "ខកខានការសន្យា {$broken} ដង"];
        }
        if ($count < 3) {
            return $currentDpd > 7 ? ['B', "កំពុងយឺត {$currentDpd} ថ្ងៃ"] : ['N', 'មិនទាន់មានប្រវត្តិគ្រប់គ្រាន់ ('.$count.' ដង)'];
        }
        if ($onTime !== null && $onTime < 70) {
            return ['C', "បង់ទាន់ពេលតែ {$onTime}%"];
        }
        if ($currentDpd > 7) {
            return ['B', "កំពុងយឺត {$currentDpd} ថ្ងៃ"];
        }
        if ($maxLate > 7) {
            return ['B', "ធ្លាប់យឺត {$maxLate} ថ្ងៃ"];
        }
        if ($onTime !== null && $onTime < 90) {
            return ['B', "បង់ទាន់ពេល {$onTime}%"];
        }

        return ['A', 'បង់ទាន់ពេល '.($onTime ?? 100).'%'];
    }

    /**
     * Saves the grades and records each change in the history.
     *
     * @return array{saved: int, changed: int, removed: int}
     */
    public function save(array $grades, ?Carbon $today = null): array
    {
        $now = now();
        $day = ($today ?: Carbon::today())->toDateString();
        $current = $this->db()->table('loan_customer_grades')->pluck('grade', 'customer_id')->all();
        $changed = 0;

        foreach (array_chunk($grades, 500, true) as $chunk) {
            $this->db()->transaction(function () use ($chunk, $current, $now, $day, &$changed) {
                $history = [];
                foreach ($chunk as $customerId => $g) {
                    $previous = $current[$customerId] ?? null;
                    $row = array_merge($g, ['computed_at' => $now, 'updated_at' => $now]);
                    if ($previous !== $g['grade']) {
                        $row['previous_grade'] = $previous;
                        $row['grade_changed_at'] = $now;
                        $history[] = ['customer_id' => $customerId, 'grade' => $g['grade'], 'previous_grade' => $previous, 'reason' => $g['reason'], 'graded_on' => $day, 'created_at' => $now];
                        $changed++;
                    }
                    if ($previous === null) {
                        $this->db()->table('loan_customer_grades')->insert(array_merge($row, ['created_at' => $now]));
                    } else {
                        $this->db()->table('loan_customer_grades')->where('customer_id', $customerId)->update($row);
                    }
                }
                if ($history) {
                    $this->db()->table('loan_customer_grade_history')->insert($history);
                }
            });
        }

        // Customers who no longer have any loan.
        $gone = array_diff(array_keys($current), array_keys($grades));
        foreach (array_chunk($gone, 1000) as $chunk) {
            $this->db()->table('loan_customer_grades')->whereIn('customer_id', $chunk)->delete();
        }

        return ['saved' => count($grades), 'changed' => $changed, 'removed' => count($gone)];
    }

    /**
     * Grade counts per branch (branch of the customer's latest loan) and in total, from the saved grades.
     *
     * @return array{rows: array<int, array>, total: array, computed_at: ?string}
     */
    public function branchCounts(array $branchIds, ?array $allowed = null): array
    {
        $empty = array_fill_keys(self::GRADES, 0);
        $out = ['rows' => [], 'total' => $empty, 'computed_at' => null];
        if (! $this->ready() || ! $branchIds) {
            return $out;
        }
        $this->scoped($branchIds, $allowed)
            ->selectRaw('g.branch_id, g.grade, COUNT(*) c')->groupBy('g.branch_id', 'g.grade')->get()
            ->each(function ($r) use (&$out, $empty) {
                $out['rows'][(int) $r->branch_id] ??= $empty;
                $out['rows'][(int) $r->branch_id][$r->grade] = (int) $r->c;
                $out['total'][$r->grade] += (int) $r->c;
            });
        $out['computed_at'] = $this->db()->table('loan_customer_grades')->max('computed_at');

        return $out;
    }

    /**
     * Grades of customers whose latest loan is in $branchIds. A user limited to some branches ($allowed) does not see
     * customers who also have loans in other branches: their grade and totals include those branches.
     */
    protected function scoped(array $branchIds, ?array $allowed)
    {
        $q = $this->db()->table('loan_customer_grades as g')->whereIn('g.branch_id', $branchIds);
        if ($allowed !== null) {
            $allowedSet = array_flip($allowed);
            $hidden = $this->db()->table('loan_customer_grades')->whereIn('branch_id', $branchIds)
                ->whereRaw("branch_list LIKE '%,%,%,%'") // more than one branch
                ->get(['customer_id', 'branch_list'])
                ->filter(fn ($r) => (bool) array_filter(explode(',', trim((string) $r->branch_list, ',')), fn ($b) => ! isset($allowedSet[(int) $b])))
                ->pluck('customer_id')->all();
            if ($hidden) {
                $q->whereNotIn('g.customer_id', $hidden);
            }
        }

        return $q;
    }

    /** Grade of each of these customers. */
    public function gradesOf(array $customerIds): array
    {
        if (! $this->ready() || ! $customerIds) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_unique($customerIds), 2000) as $chunk) {
            $out += $this->db()->table('loan_customer_grades')->whereIn('customer_id', $chunk)->pluck('grade', 'customer_id')->all();
        }

        return $out;
    }

    /**
     * Customers of one grade, worst first (days late, then outstanding).
     *
     * @return array{rows: array, total: int}
     */
    public function list(string $grade, array $branchIds, string $search = '', int $limit = 50, int $offset = 0, array $branchNames = [], ?array $allowed = null): array
    {
        if (! $this->ready() || ! $branchIds || ! in_array($grade, self::GRADES, true)) {
            return ['rows' => [], 'total' => 0];
        }
        $q = $this->scoped($branchIds, $allowed)
            ->leftJoin('loan_customers as c', 'c.id', '=', 'g.customer_id')
            ->where('g.grade', $grade);
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $q->where(fn ($w) => $w->where('c.name', 'like', $like)->orWhere('c.khmer_name', 'like', $like)
                ->orWhere('c.phone', 'like', $like)->orWhere('c.customer_code', 'like', $like));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('g.current_dpd')->orderByDesc('g.max_late_days')->orderByDesc('g.outstanding')->orderBy('g.customer_id')
            ->offset($offset)->limit($limit)
            ->get(['g.*', 'c.name', 'c.khmer_name', 'c.phone', 'c.customer_code'])
            ->map(fn ($r) => [
                'customer_id' => (int) $r->customer_id,
                'customer' => trim((string) ($r->khmer_name ?: $r->name)) ?: '#'.$r->customer_id,
                'code' => (string) $r->customer_code,
                'phone' => (string) $r->phone,
                'branch_id' => (int) $r->branch_id,
                'branch' => $branchNames[(int) $r->branch_id] ?? '',
                'grade' => (string) $r->grade,
                'reason' => (string) $r->reason,
                'on_time_rate' => $r->on_time_rate !== null ? (float) $r->on_time_rate : null,
                'installments' => (int) $r->installments,
                'late_installments' => (int) $r->late_installments,
                'max_late_days' => (int) $r->max_late_days,
                'dpd' => (int) $r->current_dpd,
                'open_loans' => (int) $r->open_loans,
                'closed_loans' => (int) $r->closed_loans,
                'outstanding' => (float) $r->outstanding,
                'previous_grade' => (string) $r->previous_grade,
                'changed' => $r->grade_changed_at ? substr((string) $r->grade_changed_at, 0, 10) : '',
            ])->all();

        return ['rows' => $rows, 'total' => $total];
    }

    /** Count of customers per grade (optionally per branch), from the saved grades. */
    public function counts(?array $branchIds = null): array
    {
        if (! $this->ready()) {
            return [];
        }
        $out = array_fill_keys(self::GRADES, 0);
        $this->db()->table('loan_customer_grades')
            ->when(is_array($branchIds), fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
            ->selectRaw('grade, COUNT(*) c')->groupBy('grade')->get()
            ->each(function ($r) use (&$out) {
                $out[$r->grade] = (int) $r->c;
            });

        return $out;
    }
}
