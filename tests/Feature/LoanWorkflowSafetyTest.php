<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\LoanManagement\Http\Controllers\LoanInstallmentListController;
use Modules\LoanManagement\Http\Controllers\LoanPaymentController;
use Modules\LoanManagement\Services\BranchPermissionService;
use Modules\LoanManagement\Services\FileUploadService;
use Modules\LoanManagement\Services\LoanMobilePaymentService;
use Modules\LoanManagement\Services\LoanNotificationService;
use Modules\LoanManagement\Services\LoanScheduleAllocationService;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\LoanModuleFeatureTestCase as TestCase;

/**
 * Loan workflow safety: status transitions, delete rules, payment reversal and pay-off checks.
 */
class LoanWorkflowSafetyTest extends TestCase
{
    private WorkflowSafetyLoanController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql_loan' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('mysql_loan');
        $dir = module_path('LoanManagement', 'Database/migrations');
        (require $dir.'/2026_05_13_000001_create_core_loan_management_tables.php')->up();
        (require $dir.'/2026_07_15_120000_create_loan_activity_logs_table.php')->up();
        (require $dir.'/2026_05_19_120000_add_collection_workflow_fields_to_loans.php')->up();
        (require $dir.'/2026_10_07_000001_add_daily_penalty_rate_to_loans.php')->up();
        Schema::connection('mysql_loan')->table('loan_payment_schedules', function (Blueprint $table) {
            $table->decimal('balance_amount', 18, 2)->default(0);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->decimal('schedule_amount', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
        });
        Schema::connection('mysql_loan')->table('loan_payments', function (Blueprint $table) {
            $table->decimal('total_paid_base', 18, 2)->default(0);
            $table->decimal('total_paid', 18, 2)->default(0);
            $table->string('payment_type')->nullable();
            $table->decimal('principal_paid', 18, 2)->default(0);
            $table->decimal('interest_paid', 18, 2)->default(0);
        });
        $this->authenticate();
        $this->controller = new WorkflowSafetyLoanController;
        $this->controller->resetSchemaCaches();

        // Loan 1: two installments of 55 (50 principal + 5 interest).
        $this->db()->table('loans')->insert([
            'id' => 1, 'loan_number' => 'WF-001', 'customer_id' => 1, 'status' => 'active',
            'principal_amount' => 100, 'interest_amount' => 10, 'total_amount' => 110,
            'paid_amount' => 0, 'balance_amount' => 110,
        ]);
        $this->schedule(1, '2026-10-01');
        $this->schedule(2, '2026-11-01');
    }

    protected function tearDown(): void
    {
        DB::disconnect('mysql_loan');
        parent::tearDown();
    }

    private function db()
    {
        return DB::connection('mysql_loan');
    }

    private function authenticate(): void
    {
        auth()->setUser(new class(['id' => 7, 'name' => 'Officer', 'username' => 'officer', 'first_name' => 'Test', 'last_name' => 'Officer']) extends GenericUser {
            public function __get($key) { return $this->attributes[$key] ?? null; }
            public function can($ability, $arguments = []): bool { return true; }
        });
    }

    private function schedule(int $id, string $due): void
    {
        $this->db()->table('loan_payment_schedules')->insert([
            'id' => $id, 'loan_id' => 1, 'installment_no' => $id, 'due_date' => $due,
            'principal_due' => 50, 'interest_due' => 5, 'penalty_due' => 0,
            'amount_due' => 55, 'schedule_amount' => 55,
            'amount_balance' => 55, 'balance_amount' => 55, 'status' => 'pending',
        ]);
    }

    private function request(array $data, string $method = 'POST'): Request
    {
        return Request::create('/', $method, $data, [], [], ['HTTP_ACCEPT' => 'application/json']);
    }

    private function changeStatus(string $status, int $loan = 1, ?string $reason = null)
    {
        return $this->controller->changeStatus($this->request(array_filter(['status' => $status, 'reason' => $reason])), $loan);
    }

    private function pay(float $amount, array $extra = [])
    {
        return $this->controller->storePayment($this->request(array_merge([
            'paid_date' => '2026-10-05',
            'payment_lines' => [['amount' => $amount, 'method' => 'cash']],
        ], $extra)), 1);
    }

    public function testBulkStatusChangesAllowedLoansAndReportsTheRest(): void
    {
        foreach ([2 => ['pending', 50], 3 => ['written_off', 0], 4 => ['active', 0]] as $id => [$status, $balance]) {
            $this->db()->table('loans')->insert(['id' => $id, 'loan_number' => 'WF-00'.$id, 'customer_id' => 1, 'status' => $status, 'balance_amount' => $balance]);
        }
        $bulk = fn (array $ids, string $status, ?string $reason = null) => $this->controller
            ->bulkChangeStatus($this->request(array_filter(['ids' => $ids, 'status' => $status, 'reason' => $reason])))->getData(true);

        // Loan 1 still owes 110, 2 is pending, 3 is written off, 4 is fully paid, 99 does not exist.
        $result = $bulk([1, 2, 3, 4, 99], 'completed');
        $this->assertFalse($result['success']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame([1, 2, 3, 99], array_column($result['failed'], 'id'));
        $this->assertSame('WF-001', $result['failed'][0]['loan_number']);
        $this->assertSame(
            [1 => 'active', 2 => 'pending', 3 => 'written_off', 4 => 'completed'],
            $this->db()->table('loans')->orderBy('id')->pluck('status', 'id')->all()
        );
        $this->assertSame([4], $this->db()->table('loan_status_logs')->pluck('loan_id')->map(fn ($id) => (int) $id)->all());

        $result = $bulk([1, 2], 'active');
        $this->assertSame([1, 1, []], [$result['updated'], $result['unchanged'], $result['failed']]);

        $this->assertCount(2, $bulk([1, 2], 'cancelled')['failed'], 'a reason is required');
        $this->assertCount(2, $bulk([1, 2], 'written_off')['failed'], 'write-off has its own action');
        $this->assertSame(2, $bulk([1, 2], 'cancelled', 'Entered by mistake')['updated']);
    }

    public function testLoanListSortsLoadsInPartsAndExportsEveryLoan(): void
    {
        $pdo = $this->db()->getPdo(); // MySQL functions that SQLite lacks
        $pdo->sqliteCreateFunction('GREATEST', fn (...$values) => max($values));
        $pdo->sqliteCreateFunction('CONCAT', fn (...$values) => implode('', $values));
        foreach ([2 => 900, 3 => 20, 4 => 500, 5 => 500] as $id => $balance) {
            $this->db()->table('loans')->insert(['id' => $id, 'loan_number' => 'WF-00'.$id, 'customer_id' => 1, 'status' => 'active',
                'loan_date' => '2026-01-0'.$id, 'customer_name_snapshot' => 'Sok', 'customer_phone_snapshot' => '012345678',
                'principal_amount' => 1000, 'total_amount' => 1000, 'balance_amount' => $balance]);
        }
        $query = fn (array $extra) => $this->request($extra + [
            'draw' => 1, 'start' => 0, 'length' => 2,
            'columns' => [['data' => 'loan_number', 'name' => 'loan_number'], ['data' => 'balance_amount', 'name' => 'balance_amount']],
            'order' => [['column' => 1, 'dir' => 'desc']],
        ]);
        $list = function (array $extra) use ($query) {
            $request = $query($extra);
            $this->app->instance('request', $request);
            $this->app->forgetInstance('datatables.request');

            return $this->controller->data($request)->getData(true);
        };

        $first = $list([]);
        $this->assertSame([2, 5], array_column($first['data'], 'id'), 'highest balance first, then the newest');
        $this->assertSame(5, $first['recordsFiltered']);
        $this->assertArrayHasKey('totals', $first);
        $next = $list(['start' => 2, 'more' => 1]);
        $this->assertSame([4, 1], array_column($next['data'], 'id'));
        $this->assertArrayNotHasKey('totals', $next);

        $request = $query(['order' => [['column' => 1, 'dir' => 'asc']]]);
        $this->app->instance('request', $request);
        $this->app->forgetInstance('datatables.request');
        ob_start();
        $this->controller->exportExcel($request)->sendContent();
        $file = tempnam(sys_get_temp_dir(), 'loans');
        file_put_contents($file, ob_get_clean());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
        unlink($file);
        $this->assertSame(7, $sheet->getHighestRow(), 'heading, all 5 loans and the total');
        $this->assertSame('WF-003', $sheet->getCell('A2')->getValue());
        $this->assertSame('012345678', $sheet->getCell('D2')->getValue());
        $this->assertEquals(2030, $sheet->getCell('O7')->getValue());
    }

    private function statusOf(Mixed $response): int
    {
        return method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 200;
    }

    private function expectRejected(callable $action, int $status = 422): void
    {
        try {
            $response = $action();
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
            return;
        } catch (ValidationException $e) {
            $this->assertSame($status, 422);
            return;
        }
        $this->assertSame($status, $this->statusOf($response), 'Expected the action to be rejected.');
    }

    // ---------- Status transitions ----------

    public function testClosedLoanCannotBeReopened(): void
    {
        $this->db()->table('loans')->update(['status' => 'completed', 'balance_amount' => 0]);
        $this->expectRejected(fn () => $this->changeStatus('active'));
        $this->assertSame('completed', $this->db()->table('loans')->value('status'));
    }

    public function testLoanWithBalanceCannotBeMarkedCompleted(): void
    {
        $this->expectRejected(fn () => $this->changeStatus('completed'));
        $this->assertSame('active', $this->db()->table('loans')->value('status'));
        $this->assertSame(0, $this->db()->table('loan_status_logs')->count());
    }

    public function testWriteOffIsOnlyThroughTheWriteOffAction(): void
    {
        $this->expectRejected(fn () => $this->changeStatus('written_off'));
        $this->assertSame('active', $this->db()->table('loans')->value('status'));
    }

    public function testLoanWithPaymentsCannotBeCancelledButEmptyLoanCan(): void
    {
        $this->pay(10);
        $this->expectRejected(fn () => $this->changeStatus('cancelled'));
        $this->assertSame('active', $this->db()->table('loans')->value('status'));

        $this->db()->table('loans')->insert(['id' => 2, 'loan_number' => 'WF-002', 'customer_id' => 1, 'status' => 'active', 'balance_amount' => 50]);
        $this->expectRejected(fn () => $this->changeStatus('cancelled', 2), 422); // a reason is required
        $this->assertSame(200, $this->statusOf($this->changeStatus('cancelled', 2, 'Entered by mistake')));
        $this->assertSame('cancelled', $this->db()->table('loans')->where('id', 2)->value('status'));
    }

    public function testApprovingAPendingLoanRecordsApproverAndLog(): void
    {
        $this->db()->table('loans')->update(['status' => 'pending']);
        $this->assertSame(200, $this->statusOf($this->changeStatus('active')));
        $loan = $this->db()->table('loans')->first();
        $this->assertSame('active', $loan->status);
        $this->assertEquals(7, $loan->approved_by);
        $this->assertNotNull($loan->approved_at);
        $log = $this->db()->table('loan_status_logs')->first();
        $this->assertSame('pending', $log->from_status);
        $this->assertSame('active', $log->to_status);
    }

    // ---------- Loan delete ----------

    public function testLoanWithPaymentsCannotBeDeleted(): void
    {
        $this->pay(10);
        $this->expectRejected(fn () => $this->controller->destroy(1));
        $this->assertNull($this->db()->table('loans')->value('deleted_at'));
        $this->assertSame(1, $this->db()->table('loans')->count());
    }

    public function testLoanWithoutPaymentsIsSoftDeletedAndLogged(): void
    {
        $this->assertSame(200, $this->statusOf($this->controller->destroy(1)));
        $this->assertSame(1, $this->db()->table('loans')->count(), 'Row must be kept (soft delete).');
        $this->assertNotNull($this->db()->table('loans')->value('deleted_at'));
        $this->assertSame(0, $this->db()->table('loan_payment_schedules')->whereNull('deleted_at')->count());
        $this->assertSame('deleted', $this->db()->table('loan_status_logs')->value('to_status'));
    }

    // ---------- Pay-off ----------

    public function testPayOffRejectsShortPaymentAndChangesNothing(): void
    {
        // Pay-off amount = 100 principal + 5 one-month interest = 105.
        $this->expectRejected(fn () => $this->pay(50, ['pay_off' => 1, 'pay_off_discount_amount' => 0]));
        $this->assertSame(0, $this->db()->table('loan_payments')->count());
        $this->assertSame('active', $this->db()->table('loans')->value('status'));
        $this->assertEquals(110, $this->db()->table('loan_payment_schedules')->sum('balance_amount'));
    }

    public function testPayOffWithFullAmountCloses(): void
    {
        $response = $this->pay(100, ['pay_off' => 1, 'pay_off_discount_amount' => 5]);
        $this->assertSame(200, $this->statusOf($response));
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
        $this->assertEquals(0, $this->db()->table('loan_payment_schedules')->whereNull('deleted_at')->sum('balance_amount'));
    }

    public function testImmediateDuplicatePaymentIsRejected(): void
    {
        $this->assertSame(200, $this->statusOf($this->pay(20)));
        $this->expectRejected(fn () => $this->pay(20));
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
        $this->assertEquals(20, $this->db()->table('loan_payment_schedules')->sum('paid_amount'));
    }

    public function testDifferentMethodIsNotTreatedAsDuplicate(): void
    {
        $this->controller->paymentTypes = ['cash' => 'Cash', 'aba' => 'ABA'];
        $this->assertSame(200, $this->statusOf($this->pay(20)));
        $this->assertSame(200, $this->statusOf($this->controller->storePayment($this->request([
            'paid_date' => '2026-10-05',
            'payment_lines' => [['amount' => 20, 'method' => 'aba']],
        ]), 1)));
        $this->assertSame(2, $this->db()->table('loan_payments')->count());
    }

    public function testDeletedLoanCannotReceivePayment(): void
    {
        $this->db()->table('loans')->update(['deleted_at' => now()]);
        $this->expectRejectedAny(fn () => $this->pay(20));
        $this->assertSame(0, $this->db()->table('loan_payments')->count());
    }

    public function testPayOffQuoteIsAcceptedWhenScheduleIdsAreOutOfDueDateOrder(): void
    {
        // Later installment has the lower id and higher interest; the screen uses the earliest due date (interest 5).
        $this->db()->table('loan_payment_schedules')->where('id', 1)->update(['due_date' => '2026-12-01', 'interest_due' => 9, 'amount_due' => 59, 'schedule_amount' => 59, 'amount_balance' => 59, 'balance_amount' => 59]);
        $this->assertSame(200, $this->statusOf($this->pay(105, ['pay_off' => 1])));
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
    }

    private function expectRejectedAny(callable $action): void
    {
        try {
            $response = $action();
        } catch (HttpExceptionInterface|ValidationException $e) {
            return;
        }
        $this->assertGreaterThanOrEqual(400, $this->statusOf($response), 'Expected the action to be rejected.');
    }

    // ---------- Payment delete ----------

    public function testDeletingAPaymentThatCoveredTwoInstallmentsReversesBoth(): void
    {
        $this->pay(80); // 55 to installment 1, 25 to installment 2
        $this->assertEquals(30, $this->db()->table('loans')->value('balance_amount'));
        $paymentId = (int) $this->db()->table('loan_payments')->value('id');

        $response = (new LoanPaymentController)->destroy($this->request(['reason' => 'Wrong customer'], 'DELETE'), $paymentId);
        $this->assertTrue($response->getData()->success);

        $this->assertSame(0, $this->db()->table('loan_payments')->count());
        $this->assertEquals([0, 0], $this->db()->table('loan_payment_schedules')->orderBy('id')->pluck('paid_amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals([55, 55], $this->db()->table('loan_payment_schedules')->orderBy('id')->pluck('balance_amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(110, $this->db()->table('loans')->value('balance_amount'));

        $audit = $this->db()->table('loan_activity_logs')->where('action', 'loan_payment_deleted')->first();
        $this->assertNotNull($audit, 'Deleting a payment must leave an audit row.');
        $this->assertStringContainsString('Wrong customer', $audit->request_payload_json);
        $this->assertEquals(7, $audit->user_id);
    }

    public function testPaymentOfWrittenOffLoanCannotBeDeleted(): void
    {
        $this->pay(20);
        $this->db()->table('loans')->update(['status' => 'written_off']);
        $paymentId = (int) $this->db()->table('loan_payments')->value('id');
        $this->expectRejected(fn () => (new LoanPaymentController)->destroy($this->request([], 'DELETE'), $paymentId));
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
    }

    public function testPayOffPaymentCannotBeDeleted(): void
    {
        $this->pay(105, ['pay_off' => 1]);
        $paymentId = (int) $this->db()->table('loan_payments')->value('id');
        $this->expectRejected(fn () => (new LoanPaymentController)->destroy($this->request([], 'DELETE'), $paymentId));
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
    }

    // ---------- Negotiated settlement: customer owes 400, management accepts 300, shop loses 100 ----------

    public function testNegotiatedSettlementRecordsCashAndLossSeparately(): void
    {
        $this->db()->table('loan_payment_schedules')->delete();
        $this->db()->table('loans')->update(['principal_amount' => 400, 'interest_amount' => 0, 'total_amount' => 400, 'balance_amount' => 400]);
        foreach ([1, 2] as $id) {
            $this->db()->table('loan_payment_schedules')->insert([
                'id' => $id, 'loan_id' => 1, 'installment_no' => $id, 'due_date' => '2026-1'.$id.'-01',
                'principal_due' => 200, 'interest_due' => 0, 'penalty_due' => 0, 'amount_due' => 200, 'schedule_amount' => 200,
                'amount_balance' => 200, 'balance_amount' => 200, 'status' => 'pending',
            ]);
        }

        $this->controller->processWriteOff($this->request([
            'recovery_amount' => 300, 'payment_method' => 'cash', 'write_off_date' => '2026-12-12',
            'write_off_reason' => 'Device lost; management agreed final settlement of $300',
            'blacklist_customer' => 0,
        ]), 1);

        $loan = $this->db()->table('loans')->first();
        $this->assertSame('written_off', $loan->status);
        $this->assertEquals(300, $this->db()->table('loan_payments')->sum('total_paid_base'), 'Cash actually received');
        $this->assertEquals(300, $loan->paid_amount);
        $this->assertEquals(0, $loan->balance_amount, 'Customer owes nothing more');
        $this->assertEquals(0, $this->db()->table('loan_payment_schedules')->sum('balance_amount'));
        $log = $this->db()->table('loan_status_logs')->where('to_status', 'written_off')->value('note');
        $this->assertStringContainsString('100.00', $log, 'Loss of $100 is recorded');
        $this->assertStringContainsString('management agreed', $log);
    }

    // ---------- Daily jobs use one status set and one bucket scale ----------

    public function testConfirmedLoanIsTreatedAsActiveByPenaltyJobWithNewBucket(): void
    {
        $this->db()->table('loans')->update(['status' => 'confirmed', 'collection_status' => 'confirmed', 'daily_penalty_rate' => 1]);
        \Carbon\Carbon::setTestNow('2026-10-05');
        try {
            (new \Modules\LoanManagement\Services\LoanPenaltyAccrualService)->accrueDaily();
        } finally {
            \Carbon\Carbon::setTestNow();
        }
        $loan = $this->db()->table('loans')->first();
        $this->assertSame(1, $this->db()->table('loan_penalties')->count(), 'confirmed = active, so it accrues');
        $this->assertSame('1_7', $loan->overdue_bucket);
        $this->assertSame('overdue', $loan->collection_status, 'lifecycle word replaced by a collection stage');
    }

    public function testCollectionAutomationSkipsDraftsAndCleansLifecycleWords(): void
    {
        $this->db()->table('loans')->update(['collection_status' => 'closed']);
        $this->db()->table('loans')->insert(['id' => 3, 'loan_number' => 'WF-003', 'customer_id' => 1, 'status' => 'draft', 'collection_status' => 'draft']);
        \Carbon\Carbon::setTestNow('2026-12-15'); // installment 1 is 75 days late
        try {
            app(\Modules\LoanManagement\Services\LoanCollectionService::class)->runAutomation();
        } finally {
            \Carbon\Carbon::setTestNow();
        }
        $this->assertSame('61_90', $this->db()->table('loans')->where('id', 1)->value('overdue_bucket'));
        $this->assertNotSame('closed', $this->db()->table('loans')->where('id', 1)->value('collection_status'));
        $this->assertSame('draft', $this->db()->table('loans')->where('id', 3)->value('collection_status'), 'drafts are not touched');
        $this->assertNull($this->db()->table('loans')->where('id', 3)->value('overdue_bucket'));
    }

    public function testDraftCannotSkipApproval(): void
    {
        $this->db()->table('loans')->update(['status' => 'draft']);
        $this->expectRejected(fn () => $this->changeStatus('active'));
        $this->assertSame('draft', $this->db()->table('loans')->value('status'));
    }

    // ---------- Customer app payment approval ----------

    private function mobileService(bool $notifyFails = false): LoanMobilePaymentService
    {
        $perms = \Mockery::mock(BranchPermissionService::class);
        $perms->shouldReceive('isOwnerOrAdmin')->andReturn(true);
        $perms->shouldReceive('hasPermission')->andReturn(true);
        $perms->shouldReceive('canAccessLocation')->andReturn(true);
        $notify = \Mockery::mock(LoanNotificationService::class);
        $expectation = $notify->shouldReceive('notifyUser');
        $notifyFails ? $expectation->andThrow(new \RuntimeException('push down')) : $expectation->andReturn(null);

        return new LoanMobilePaymentService(\Mockery::mock(FileUploadService::class), $perms, $notify);
    }

    private function submission(): int
    {
        (require module_path('LoanManagement', 'Database/migrations').'/2026_11_27_000002_create_loan_payment_submissions_table.php')->up();

        return (int) $this->db()->table('loan_payment_submissions')->insertGetId([
            'customer_id' => 1, 'loan_id' => 1, 'reference_no' => 'REF-1', 'payment_method' => 'proof',
            'amount' => 30, 'currency' => 'USD', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function testApprovedProofPostsExactlyOnePayment(): void
    {
        $id = $this->submission();
        $service = $this->mobileService(true); // a failing push must not undo a committed payment
        $result = $service->reviewSubmission(auth()->user(), $id, 'approve');
        $this->assertSame('approved', $result->status);
        $this->assertNotNull($result->pos_payment_id);
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
        $this->assertEquals(80, $this->db()->table('loans')->value('balance_amount'));

        $this->expectRejected(fn () => $service->reviewSubmission(auth()->user(), $id, 'approve'));
        $this->assertSame(1, $this->db()->table('loan_payments')->count());
    }

    public function testApprovalRollsBackWhenPostingFails(): void
    {
        $id = $this->submission();
        $this->app->instance(LoanScheduleAllocationService::class, new class extends LoanScheduleAllocationService {
            public function allocatePaymentToSchedules(int $loanId, float $amount, string $paidAt, ?int $selectedScheduleId = null, ?array $restrictScheduleIds = null): array { throw new \RuntimeException('allocation failed'); }
        });

        try {
            $this->mobileService()->reviewSubmission(auth()->user(), $id, 'approve');
            $this->fail('Expected posting failure to surface.');
        } catch (\RuntimeException $e) {
            $this->assertSame('allocation failed', $e->getMessage());
        }
        $this->assertSame('pending', $this->db()->table('loan_payment_submissions')->value('status'));
        $this->assertNull($this->db()->table('loan_payment_submissions')->value('pos_payment_id'));
        $this->assertSame(0, $this->db()->table('loan_payments')->count());
    }
}

class WorkflowSafetyLoanController extends LoanInstallmentListController
{
    public function resetSchemaCaches(): void
    {
        self::$loanTableExistsCache = [];
        self::$loanColumnCache = [];
    }

    public array $paymentTypes = ['cash' => 'Cash'];

    protected function ultimatePosPaymentTypes(object $loanRow): array
    {
        return $this->paymentTypes;
    }
}
