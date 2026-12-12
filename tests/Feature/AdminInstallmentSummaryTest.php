<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Services\Reports\AdminInstallmentSummaryService;
use Tests\Support\LoanModuleFeatureTestCase as TestCase;

/**
 * Admin Installment report: every registered loan is in exactly one of Settled / Active / Bad,
 * and "General installments paid" is installment money only, split by the schedules.
 */
class AdminInstallmentSummaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');
        config(['database.connections.mysql_loan' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('mysql_loan');
        $dir = module_path('LoanManagement', 'Database/migrations');
        (require $dir.'/2026_05_13_000001_create_core_loan_management_tables.php')->up();
        (require $dir.'/2026_05_19_120000_add_collection_workflow_fields_to_loans.php')->up();
        $this->addMissingColumns();

        // The report uses MySQL functions; give SQLite the same ones.
        $pdo = DB::connection('mysql_loan')->getPdo();
        $pdo->sqliteCreateFunction('GREATEST', fn (...$v) => max($v));
        $pdo->sqliteCreateFunction('LEAST', fn (...$v) => min($v));
        $pdo->sqliteCreateFunction('DATE_FORMAT', function ($date, $format) {
            return $date === null ? null : date(str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], $format), strtotime($date));
        });

        // 1 settled, 2 active (on time), 3 active but 190 days late = bad, 4 written off = bad,
        // 5 draft and 6 cancelled = never started, 7 active, high risk but on time = still active.
        $this->loan(1, 'completed');
        $this->loan(2, 'active');
        $this->loan(3, 'active');
        $this->loan(4, 'written_off', ['written_off_at' => '2026-09-01']);
        $this->loan(5, 'draft');
        $this->loan(6, 'cancelled');
        $this->loan(7, 'active', ['risk_level' => 'high']);
        $this->schedules(1, ['2026-03-01', '2026-04-01']);
        $this->schedules(2, ['2027-01-01', '2027-02-01']);
        $this->schedules(3, ['2026-06-01', '2026-07-01']);
        $this->schedules(4, ['2026-03-01', '2026-04-01']);
        $this->schedules(7, ['2027-01-01', '2027-02-01']);

        // Loan 1 was paid off in one payment: 110 + 2 penalty, 3 discount, no split recorded.
        $this->payment(1, 1, 'payoff', 112, ['penalty_amount' => 2, 'discount_amount' => 3]);
        // Loan 2: an imported installment stored entirely as "interest" (no principal recorded).
        $this->payment(2, 2, 'monthly', 55, ['schedule_id' => 201, 'interest_paid' => 55]);
        // Down payments and payments on drafts are not installment payments.
        $this->payment(3, 2, 'loan', 100);
        $this->payment(4, 5, 'monthly', 55);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('mysql_loan');
        parent::tearDown();
    }

    private function addMissingColumns(): void
    {
        $add = function (string $table, array $columns) {
            Schema::connection('mysql_loan')->table($table, function (Blueprint $t) use ($table, $columns) {
                foreach ($columns as $name => $type) {
                    if (! Schema::connection('mysql_loan')->hasColumn($table, $name)) {
                        $t->{$type}($name)->nullable();
                    }
                }
            });
        };
        // Columns the live database has but the module's base migrations do not create.
        $add('loans', ['duration_months' => 'integer']);
        $add('loan_payments', [
            'paid_date' => 'date', 'payment_date' => 'date', 'payment_type' => 'string', 'total_paid_base' => 'decimal',
            'principal_paid' => 'decimal', 'interest_paid' => 'decimal',
        ]);
        $add('loan_payment_schedules', ['schedule_amount' => 'decimal', 'total' => 'decimal']);
    }

    private function loan(int $id, string $status, array $extra = []): void
    {
        DB::connection('mysql_loan')->table('loans')->insert(array_merge([
            'id' => $id, 'loan_number' => 'AD-'.$id, 'customer_id' => $id, 'status' => $status,
            'loan_date' => '2026-02-01', 'business_location_id' => 1,
            'principal_amount' => 100, 'interest_amount' => 10, 'total_amount' => 110,
            'paid_amount' => 0, 'balance_amount' => 110, 'installment_count' => 2,
        ], $extra));
    }

    /** Two installments of 55 = 50 principal + 5 interest; schedule ids are loan * 100 + n. */
    private function schedules(int $loan, array $dueDates): void
    {
        foreach ($dueDates as $n => $due) {
            DB::connection('mysql_loan')->table('loan_payment_schedules')->insert([
                'id' => $loan * 100 + $n + 1, 'loan_id' => $loan, 'installment_no' => $n + 1, 'due_date' => $due,
                'principal_due' => 50, 'interest_due' => 5, 'penalty_due' => 0, 'amount_due' => 55,
                'amount_balance' => 55, 'status' => 'pending',
            ]);
        }
    }

    private function payment(int $id, int $loan, string $type, float $amount, array $extra = []): void
    {
        DB::connection('mysql_loan')->table('loan_payments')->insert(array_merge([
            'id' => $id, 'loan_id' => $loan, 'customer_id' => $loan, 'paid_date' => '2026-05-10',
            'amount' => $amount, 'total_paid_base' => $amount, 'payment_type' => $type, 'status' => 'completed',
        ], $extra));
    }

    private function service(): AdminInstallmentSummaryService
    {
        return app(AdminInstallmentSummaryService::class);
    }

    /** Stand-in for the page filters: the whole of 2026, no branch or search. */
    private function filters(): callable
    {
        return function ($q, string $loanAlias, string $loanDateColumn, ?string $dataAlias = null, ?string $dataDateColumn = null) {
            $alias = $dataAlias ?: $loanAlias;
            $column = $dataDateColumn ?: $loanDateColumn;
            $q->whereBetween($alias.'.'.$column, ['2026-01-01', '2026-12-31'])->whereNull($loanAlias.'.deleted_at');
        };
    }

    public function testEveryRegisteredLoanIsInExactlyOneGroup(): void
    {
        $row = $this->service()->rows($this->filters(), 'year', ['2026'])['2026'];

        $this->assertSame(5, $row['registered']['customers'], 'draft and cancelled loans never started');
        $this->assertSame(1, $row['paid_off']['settled_customers']);
        $this->assertSame(2, $row['active']['active_customers'], 'high risk but on time is still active');
        $this->assertSame(2, $row['bad_debt']['bad_customers'], '190 days late, and written off');
        $this->assertSame(
            $row['registered']['customers'],
            $row['paid_off']['settled_customers'] + $row['active']['active_customers'] + $row['bad_debt']['bad_customers']
        );
        $this->assertEqualsWithDelta(500.0, $row['registered']['loan_amount'], 0.001);
    }

    public function testGroupAmountsUseWhatIsStillOwedToday(): void
    {
        $row = $this->service()->rows($this->filters(), 'year', ['2026'])['2026'];

        // Loan 2 paid one installment (55 of 110); loan 7 paid nothing.
        $this->assertEqualsWithDelta(55 + 110, $row['active']['active_total_interest'], 0.001);
        $this->assertEqualsWithDelta(10, $row['active']['active_monthly_interest'], 0.001, '5 a month for each of the 2 loans');
        $this->assertEqualsWithDelta(110 + 110, $row['bad_debt']['bad_total'], 0.001);
        // Settled: penalty and discount paid on the settled loan.
        $this->assertEqualsWithDelta(2, $row['paid_off']['settled_penalties'], 0.001);
        $this->assertEqualsWithDelta(3, $row['paid_off']['prepayment_discount'], 0.001);
    }

    public function testInstallmentsPaidExcludeDownPaymentsAndSplitByTheSchedule(): void
    {
        $paid = $this->service()->rows($this->filters(), 'year', ['2026'])['2026']['general_paid'];

        // Loan 2: 55 on schedule 201 = 50 principal + 5 interest, though stored as 55 interest.
        // Loan 1 pay-off: 112 - 2 penalty = 110, split by the loan's schedules (10/110 interest).
        // The down payment (100) and the draft's payment (55) are left out.
        $this->assertEqualsWithDelta(50 + 100, $paid['principal_paid'], 0.01);
        $this->assertEqualsWithDelta(5 + 10, $paid['interest_paid'], 0.01);
        $this->assertEqualsWithDelta(2, $paid['penalties_received'], 0.001);
        $this->assertEqualsWithDelta(3, $paid['interest_deducted'], 0.001);
        // Principal + interest + penalty = the cash received for installments.
        $this->assertEqualsWithDelta(112 + 55, $paid['principal_paid'] + $paid['interest_paid'] + $paid['penalties_received'], 0.01);
    }

    public function testDetailListsShowTheSameLoansAsTheCells(): void
    {
        $ids = fn (string $group) => $this->sorted($this->service()->loanIds($this->filters(), $group, 2026));

        $this->assertSame([1, 2, 3, 4, 7], $ids('registered'));
        $this->assertSame([1], $ids('paidOff'));
        $this->assertSame([2, 7], $ids('active'));
        $this->assertSame([3, 4], $ids('badDebt'));
        $this->assertSame([1, 2], $ids('generalPaid'), 'loans that paid installments in the period');
        $this->assertSame([], $this->service()->loanIds($this->filters(), 'active', 2026, 3), 'no loan registered in March');
        $this->assertSame([2, 7], $this->sorted($this->service()->loanIds($this->filters(), 'active', 2026, 2)));
    }

    public function testMonthlyRowsUseTheSameRules(): void
    {
        $rows = $this->service()->rows($this->filters(), 'month', ['2026-02', '2026-05']);

        $this->assertSame(5, $rows['2026-02']['registered']['customers']);
        $this->assertSame(2, $rows['2026-02']['bad_debt']['bad_customers']);
        $this->assertSame(0, $rows['2026-05']['registered']['customers']);
        $this->assertEqualsWithDelta(150, $rows['2026-05']['general_paid']['principal_paid'], 0.01, 'payments count in the month they were paid');
    }

    public function testRefundsAndOtherNonInstallmentPaymentsAreLeftOut(): void
    {
        $this->payment(10, 2, 'refund', 100);
        $this->payment(11, 2, '', 40); // untyped and not tied to a schedule: an old down payment

        $paid = $this->service()->rows($this->filters(), 'year', ['2026'])['2026']['general_paid'];

        $this->assertEqualsWithDelta(112 + 55, $paid['principal_paid'] + $paid['interest_paid'] + $paid['penalties_received'], 0.01);
    }

    public function testADeletedScheduleDoesNotDecideTheSplit(): void
    {
        // Schedule 201 is deleted and claims 50% interest; the loan's live schedule (202) has 5/55.
        DB::connection('mysql_loan')->table('loan_payment_schedules')->where('id', 201)
            ->update(['interest_due' => 27.5, 'principal_due' => 27.5, 'deleted_at' => '2026-06-01']);

        $paid = $this->service()->rows($this->filters(), 'year', ['2026'])['2026']['general_paid'];

        $this->assertEqualsWithDelta(5 + 10, $paid['interest_paid'], 0.01);
    }

    public function testAnOverdueApprovedLoanIsBadDebt(): void
    {
        $this->loan(8, 'approved');
        $this->schedules(8, ['2026-06-01', '2026-07-01']);

        $row = $this->service()->rows($this->filters(), 'year', ['2026'])['2026'];

        $this->assertSame(6, $row['registered']['customers']);
        $this->assertSame(3, $row['bad_debt']['bad_customers']);
    }

    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
