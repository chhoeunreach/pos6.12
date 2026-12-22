<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Http\Controllers\LoanCustomerController;
use Tests\Support\LoanModuleFeatureTestCase;

/**
 * Installment Management → Customers list: server-side pagination, search filters
 * and the "All" lazy-loading batch endpoint.
 */
class LoanCustomerListTest extends LoanModuleFeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql_loan' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('mysql_loan');
        $schema = Schema::connection('mysql_loan');
        $schema->create('loan_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('customer_code')->nullable();
            $table->string('name')->nullable();
            $table->string('khmer_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('alternate_phone')->nullable();
            $table->string('id_card_number')->nullable();
            $table->string('status')->default('active');
            $table->integer('business_location_id')->nullable();
            $table->integer('blacklist_status')->default(0);
            $table->integer('can_login')->default(0);
            $table->integer('allow_gps_tracking')->default(0);
            $table->string('village')->nullable();
            $table->string('commune')->nullable();
            $table->string('district')->nullable();
            $table->string('province')->nullable();
            $table->string('address')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
        $this->staff(['loan_management.customers.view', 'loan_management.view']);
    }

    protected function tearDown(): void
    {
        DB::purge('mysql_loan');
        parent::tearDown();
    }

    private function staff(array $permissions): void
    {
        auth()->setUser(new class(['id' => 1, 'name' => 'Customer Staff', 'permissions' => $permissions]) extends GenericUser implements \Illuminate\Contracts\Auth\Access\Authorizable {
            public function __get($key) { return $this->attributes[$key] ?? null; }
            public function hasRole($roles, $guard = null): bool { return false; }
            public function can($ability, $arguments = []): bool { return in_array($ability, $this->permissions, true); }
        });
    }

    /** @param array<string, mixed> $overrides */
    private function makeCustomer(array $overrides = []): array
    {
        static $seq = 0;
        $seq++;
        return array_merge([
            'customer_code' => 'CUST-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'name' => 'Customer '.$seq,
            'khmer_name' => 'អតិថិជន '.$seq,
            'phone' => '012'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
            'status' => 'active',
            'blacklist_status' => 0,
            'can_login' => 0,
            'allow_gps_tracking' => 0,
            'deleted_at' => null,
            'created_at' => now()->subDays($seq),
            'updated_at' => now(),
        ], $overrides);
    }

    private function seedCustomers(int $count): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = $this->makeCustomer();
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::connection('mysql_loan')->table('loan_customers')->insert($chunk);
        }
    }

    private function index(array $query = [])
    {
        $request = Request::create('/loan-management/customers', 'GET', $query);
        $this->app->instance('request', $request);
        return app(LoanCustomerController::class)->index($request);
    }

    public function test_index_defaults_to_25_rows_per_page_and_clamps_extreme_values(): void
    {
        $this->seedCustomers(30);

        $customers = $this->index()->getData()['customers'];
        $this->assertSame(30, $customers->total());
        $this->assertSame(25, $customers->perPage());
        $this->assertCount(25, $customers->getCollection());

        $this->assertSame(10, $this->index(['per_page' => '10'])->getData()['customers']->perPage());
        $this->assertSame(25, $this->index(['per_page' => '0'])->getData()['customers']->perPage(), 'per_page=0 falls back to the default');
        $this->assertSame(25, $this->index(['per_page' => '5000'])->getData()['customers']->perPage(), 'per_page above 1000 falls back to the default');
    }

    public function test_index_search_filters_match_name_khmer_name_phone_code_and_status(): void
    {
        DB::connection('mysql_loan')->table('loan_customers')->insert([
            $this->makeCustomer(['name' => 'Sok Dara', 'khmer_name' => 'សុខ ដារា', 'phone' => '012 345 678', 'customer_code' => 'CUST-AAAA', 'status' => 'active', 'blacklist_status' => 0, 'can_login' => 1]),
            $this->makeCustomer(['name' => 'Chan Vichea', 'khmer_name' => 'ចាន់ វិចេា', 'phone' => '098 765 432', 'customer_code' => 'CUST-BBBB', 'status' => 'suspended', 'blacklist_status' => 1, 'can_login' => 0]),
            $this->makeCustomer(['name' => 'Sok Vann', 'khmer_name' => 'សុខ វ៉ាន់', 'phone' => '011 111 111', 'customer_code' => 'CUST-CCCC', 'status' => 'active', 'blacklist_status' => 0, 'can_login' => 0]),
        ]);

        $total = fn (array $q) => $this->index($q)->getData()['customers']->total();

        $this->assertSame(2, $total(['name' => 'Sok']), 'name filter matches the latin name');
        $this->assertSame(2, $total(['name' => 'សុខ']), 'name filter matches the khmer name');
        $this->assertSame(1, $total(['name' => 'Vichea']));
        $this->assertSame(1, $total(['phone' => '012 345']));
        $this->assertSame(1, $total(['customer_code' => 'CUST-BBBB']));
        $this->assertSame(1, $total(['status' => 'suspended']));
        $this->assertSame(1, $total(['blacklist_status' => '1']));
        $this->assertSame(1, $total(['can_login' => '1']));
        $this->assertSame(3, $total([]), 'no filters returns everything');
    }

    public function test_index_excludes_soft_deleted_customers(): void
    {
        DB::connection('mysql_loan')->table('loan_customers')->insert([
            $this->makeCustomer(),
            $this->makeCustomer(['name' => 'Deleted Guy']),
            $this->makeCustomer(['name' => 'Gone Girl', 'deleted_at' => now()]),
        ]);

        $customers = $this->index()->getData()['customers'];
        $this->assertSame(2, $customers->total());
        $this->assertFalse($customers->getCollection()->contains('name', 'Gone Girl'));
    }

    public function test_lazy_rows_returns_batch_json_for_all_mode(): void
    {
        $this->seedCustomers(250);

        $page1 = $this->index(['per_page' => 'all', 'lazy_rows' => '1'])->getData(true);
        $this->assertSame(250, $page1['total']);
        $this->assertSame(100, $page1['last_item'], 'LAZY_BATCH_SIZE is 100');
        $this->assertTrue($page1['has_more']);
        $this->assertStringContainsString('Customer 250', $page1['html'], 'newest customers come first');

        $page2 = $this->index(['per_page' => 'all', 'lazy_rows' => '1', 'page' => '2'])->getData(true);
        $this->assertSame(200, $page2['last_item']);
        $this->assertTrue($page2['has_more']);

        $page3 = $this->index(['per_page' => 'all', 'lazy_rows' => '1', 'page' => '3'])->getData(true);
        $this->assertSame(250, $page3['last_item']);
        $this->assertFalse($page3['has_more'], 'the final batch reports no more pages');
    }

    public function test_lazy_rows_respects_active_search_filters(): void
    {
        $this->seedCustomers(150);
        DB::connection('mysql_loan')->table('loan_customers')
            ->where('id', 1)
            ->update(['name' => 'Unique Target', 'khmer_name' => 'Unique Target']);

        $data = $this->index(['per_page' => 'all', 'lazy_rows' => '1', 'name' => 'Unique Target'])->getData(true);
        $this->assertSame(1, $data['total']);
        $this->assertSame(1, $data['last_item']);
        $this->assertFalse($data['has_more']);
        $this->assertStringContainsString('Unique Target', $data['html']);
    }
}