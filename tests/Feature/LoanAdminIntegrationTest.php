<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Http\Controllers\DashboardController;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\LoanModuleFeatureTestCase as TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class LoanAdminIntegrationTest extends TestCase
{
    private DashboardController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $app = $this->app;
        config(['database.connections.mysql_loan' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'excel.temporary_files.local_path' => sys_get_temp_dir()]);
        DB::purge('mysql_loan');
        $this->authenticate(true);
        Schema::connection('mysql_loan')->create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('loan_number');
            $table->unsignedInteger('customer_id');
            $table->string('customer_name_snapshot')->nullable();
            $table->string('customer_phone_snapshot')->nullable();
            $table->decimal('principal_amount', 12, 2);
            $table->string('currency');
            $table->text('note')->nullable();
            $table->timestamps();
        });
        Schema::connection('mysql_loan')->create('loan_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });
        DB::connection('mysql_loan')->table('loan_customers')->insert([
            'id' => 1, 'name' => 'Test Customer', 'phone' => '012345678', 'address' => 'Test Address',
        ]);
        DB::connection('mysql_loan')->table('loans')->insert([
            'id' => 1, 'loan_number' => 'TEST-001', 'customer_id' => 1,
            'customer_name_snapshot' => 'Test Customer', 'customer_phone_snapshot' => '012345678',
            'principal_amount' => 2000, 'currency' => 'USD',
        ]);
        $this->controller = new DashboardController;
    }

    protected function tearDown(): void
    {
        DB::disconnect('mysql_loan');
        parent::tearDown();
    }

    private function authenticate(bool $canEdit): void
    {
        auth()->setUser(new class(['id' => 1], $canEdit) extends GenericUser {
            public function __construct(array $attributes, private bool $canEdit)
            {
                parent::__construct($attributes);
            }

            public function hasRole($roles, $guard = null): bool { return false; }

            public function __get($key) { return $this->attributes[$key] ?? null; }

            public function can($ability, $arguments = []): bool
            {
                return $ability !== 'loan_management.edit' || $this->canEdit;
            }
        });
    }

    public function testUpdatePersistsAndPreservesUnsubmittedCustomerFields(): void
    {
        $response = $this->controller->adminLoanInlineUpdate(Request::create('/', 'POST', [
            'expected_loan_id' => 1, 'expected_loan_number' => 'TEST-001', 'expected_customer_id' => 1,
            'principal_amount' => '2500.125', 'currency' => 'khr', 'note' => 'Verified',
        ]), '1');
        $this->assertTrue($response->getData(true)['success']);
        $loan = DB::connection('mysql_loan')->table('loans')->find(1);
        $this->assertEquals(2500.13, $loan->principal_amount);
        $this->assertSame('KHR', $loan->currency);
        $this->assertSame('Verified', $loan->note);
        $customer = DB::connection('mysql_loan')->table('loan_customers')->find(1);
        $this->assertSame('Test Customer', $customer->name);
        $this->assertSame('012345678', $customer->phone);
        $this->assertSame('Test Address', $customer->address);
    }

    public function testStaleFormIsRejectedWithoutChangingLoan(): void
    {
        try {
            $this->controller->adminLoanInlineUpdate(Request::create('/', 'POST', [
                'expected_loan_number' => 'WRONG', 'principal_amount' => 999,
            ]), '1');
            $this->fail('Expected conflict.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
            $this->assertEquals(2000, DB::connection('mysql_loan')->table('loans')->find(1)->principal_amount);
        }
    }

    public function testCustomerEditsSyncOnlySubmittedFields(): void
    {
        $this->controller->adminLoanInlineUpdate(Request::create('/', 'POST', [
            'customer_name_snapshot' => 'Updated Customer',
        ]), '1');
        $customer = DB::connection('mysql_loan')->table('loan_customers')->find(1);
        $this->assertSame('Updated Customer', $customer->name);
        $this->assertSame('012345678', $customer->phone);
        $this->assertSame('Test Address', $customer->address);
    }

    public function testNegativeAmountIsRejected(): void
    {
        try {
            $this->controller->adminLoanInlineUpdate(Request::create('/', 'POST', [
                'principal_amount' => -1,
            ]), '1');
            $this->fail('Expected validation failure.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('principal_amount', $exception->errors());
            $this->assertEquals(2000, DB::connection('mysql_loan')->table('loans')->find(1)->principal_amount);
        }
    }

    public function testViewOnlyUserCannotUpdateLoan(): void
    {
        $this->authenticate(false);
        $this->expectException(HttpException::class);
        $this->controller->adminLoanInlineUpdate(Request::create('/', 'POST', ['note' => 'Denied']), '1');
    }

    public function testStandaloneExportProducesReadableXlsx(): void
    {
        $controller = new class extends DashboardController {
            protected function buildYearlyLoanSummary(array $filters): array
            {
                return ['rows' => [$this->emptyYearlySummaryRow(2026)]];
            }
            protected function adminLoanRows(array $rows, array $filters): array
            {
                $row = ['year' => 2026] + app(\Modules\LoanManagement\Services\Reports\AdminInstallmentSummaryService::class)->emptyRow();
                $row['registered']['loan_amount'] = 24000;
                return [$row];
            }
        };
        $response = $controller->adminLoanExport(Request::create('/', 'GET', [
            'start_year' => 2026, 'end_year' => 2026,
        ]));
        $path = $response->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('Year', $sheet->getCell('A1')->getValue());
            $this->assertEquals(2026, $sheet->getCell('A2')->getValue());
            $this->assertEquals(24000, $sheet->getCell('C2')->getValue());
            $this->assertStringContainsString('.xlsx', $response->headers->get('Content-Disposition'));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testAdminReportRefreshReturnsFilteredLedgersAndExportUrl(): void
    {
        $controller = new class extends DashboardController {
            protected function adminLoanYearRows(array $filters): array
            {
                return [];
            }

            protected function adminLoanRows(array $rows, array $filters): array
            {
                return [['year' => $filters['start_year']] + app(\Modules\LoanManagement\Services\Reports\AdminInstallmentSummaryService::class)->emptyRow()];
            }

            protected function adminLoanMonthlyRows(array $filters): array
            {
                return [['month' => 3] + $this->adminLoanRows([], $filters)[0]];
            }
        };
        $request = Request::create('/', 'GET', ['date_from' => '2026-03-01', 'date_to' => '2026-03-31']);
        $request->headers->set('Accept', 'application/json');
        $data = $controller->adminLoan($request)->getData(true);
        $this->assertSame(2026, $data['adminRows'][0]['year']);
        $this->assertSame(3, $data['adminMonthlyRows'][0]['month']);
        $this->assertSame('2026-03-01', $data['adminLoanFilterPayload']['date_from']);
        $this->assertStringContainsString('date_to=2026-03-31', $data['exportUrl']);
    }

    public function testAdminInstallmentKeepsOriginalLayoutAndReportControls(): void
    {
        auth()->setUser(new class(['id' => 1, 'name' => 'Test Staff']) extends GenericUser implements \Illuminate\Contracts\Auth\Access\Authorizable {
            public function hasRole($roles, $guard = null): bool { return false; }
            public function __get($key) { return $this->attributes[$key] ?? null; }
            public function can($ability, $arguments = []): bool { return true; }
        });
        config(['session.driver' => 'array', 'view.compiled' => sys_get_temp_dir(), 'cache.default' => 'array']);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        \Illuminate\Support\Facades\Cache::put('loan_management.sidebar_badges', [], 600);
        session()->put('user.language', 'en');
        $html = view('loanmanagement::admin_loan.index', [
            'filters' => ['start_year' => 2026, 'end_year' => 2026, 'location_id' => '', 'search' => ''],
            'payload' => ['adminRows' => [], 'adminMonthlyRows' => []],
            'locations' => [], 'isKhmer' => false,
        ])->render();
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        foreach (['loanManagementApp', 'loanManagementMain', 'loanManagementSidebar', 'adminLoanFilter', 'admin-loan-react-root', 'root', 'adminLoanDetailModal'] as $id) {
            $this->assertSame(1, $xpath->query('//*[@id="'.$id.'"]')->length, $id);
        }
        $this->assertSame(1, $xpath->query('//body')->length);
        $this->assertSame(1, $xpath->query('//*[@id="loanManagementMain" and contains(@class,"admin-loan-main")]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="loanManagementHeader"]')->length);
        $this->assertSame(1, $xpath->query('//form[@id="adminLoanFilter"]//input[@name="date_from"]')->length);
        $this->assertStringContainsString('window.__LM_SYSTEM_BUSINESS_NAME__', $html);
        $this->assertSame(1, $xpath->query('//*[@id="loanBusinessTheme"]')->length);
    }

    public function testDetailsRenderWhenTelegramRoutesAreUnavailable(): void
    {
        config(['session.driver' => 'array', 'view.compiled' => sys_get_temp_dir()]);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('loan-management.customers.telegram.link'));
        $html = view('loanmanagement::admin_loan.details', [
            'year' => 2026, 'group' => 'all', 'isKhmer' => false,
            'years' => [2026, 2025], 'locations' => ['loan:1' => 'Test Branch'],
            'filters' => ['month' => 2, 'location_id' => 'loan:1', 'search' => ''],
            'loans' => collect([(object) [
                'id' => 1, 'customer_id' => 1, 'loan_number' => 'TEST-001',
                'loan_date' => '2026-01-01', 'customer_name' => 'Test Customer',
                'customer_phone' => '012345678', 'location_name' => 'Test Branch',
                'principal_amount' => 2000, 'paid_amount' => 100, 'balance_amount' => 1900,
                'status' => 'active',
            ]]),
        ])->render();
        $this->assertStringContainsString('TEST-001', $html);
        $this->assertStringContainsString('data-edit-modal-url=', $html);
        $this->assertStringNotContainsString('data-telegram-link-url=', $html);
        foreach (['year' => '2026', 'month' => '2', 'group' => 'all', 'location_id' => 'loan:1'] as $name => $value) {
            $this->assertMatchesRegularExpression('/<select name="'.$name.'".*?<option value="'.$value.'"\s+selected/s', $html, $name.' filter keeps its value');
        }
    }
}
