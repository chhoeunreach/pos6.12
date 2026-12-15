<?php

namespace Tests\Feature;

use App\Events\SellCreatedOrModified;
use App\Events\StockAdjustmentCreatedOrModified;
use App\Events\StockTransferCreatedOrModified;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\SmartStockInventory\Services\LotHistoryPriceService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LotHistoryPriceTest extends TestCase
{
    use \Tests\Support\CreatesActivityLog;

    private $original;
    private $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = config('database.default');
        config(['database.default' => 'lot_price_test', 'database.connections.lot_price_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Event::fake([SellCreatedOrModified::class, StockTransferCreatedOrModified::class, StockAdjustmentCreatedOrModified::class]);
        session(['business.transaction_edit_days' => null]);
        Schema::create('transactions', function (Blueprint $t) {
            $t->integer('id'); $t->integer('business_id')->default(1); $t->integer('location_id')->default(1); $t->integer('created_by')->default(7);
            $t->string('type'); $t->string('status')->default('final'); $t->string('sub_type')->nullable();
            $t->string('transaction_date')->default('2026-11-11'); $t->integer('return_parent_id')->nullable(); $t->integer('transfer_parent_id')->nullable();
            $t->double('total_before_tax')->default(0); $t->double('tax_amount')->default(0); $t->double('final_total')->default(0);
            $t->string('discount_type')->nullable(); $t->double('discount_amount')->default(0); $t->integer('tax_id')->nullable();
            $t->double('round_off_amount')->default(0); $t->string('payment_status')->default('due'); $t->timestamps();
        });
        Schema::create('transaction_sell_lines', function (Blueprint $t) {
            $t->integer('id'); $t->integer('transaction_id'); $t->integer('variation_id')->default(7); $t->integer('parent_sell_line_id')->nullable();
            $t->double('unit_price_before_discount')->default(100); $t->double('unit_price')->default(100); $t->double('unit_price_inc_tax')->default(100);
            $t->string('line_discount_type')->nullable(); $t->double('line_discount_amount')->default(0); $t->double('item_tax')->default(0);
            $t->integer('tax_id')->nullable(); $t->double('quantity')->default(1); $t->double('quantity_returned')->default(0); $t->integer('lot_no_line_id')->nullable(); $t->timestamps();
        });
        Schema::create('purchase_lines', function (Blueprint $t) {
            $t->integer('id'); $t->integer('transaction_id'); $t->integer('variation_id')->default(7); $t->string('lot_number')->nullable(); $t->double('quantity')->default(1);
            $t->double('pp_without_discount')->default(100); $t->double('purchase_price')->default(100); $t->double('purchase_price_inc_tax')->default(100); $t->timestamps();
        });
        Schema::create('stock_adjustment_lines', function (Blueprint $t) {
            $t->integer('id'); $t->integer('transaction_id'); $t->integer('variation_id')->default(7); $t->integer('lot_no_line_id')->nullable(); $t->double('quantity'); $t->double('unit_price')->nullable(); $t->timestamps();
        });
        Schema::create('transaction_sell_lines_purchase_lines', function (Blueprint $t) { $t->integer('sell_line_id')->nullable(); $t->integer('stock_adjustment_line_id')->nullable(); $t->integer('purchase_line_id'); $t->double('quantity')->default(1); });
        Schema::create('transaction_payments', function (Blueprint $t) { $t->integer('transaction_id'); $t->double('amount'); $t->boolean('is_return')->default(false); });
        Schema::create('business', function (Blueprint $t) { $t->integer('id'); $t->text('pos_settings')->nullable(); });
        Schema::create('smart_stock_action_logs', function (Blueprint $t) {
            $t->increments('id');
            foreach (['user_id', 'business_id', 'location_id', 'record_id', 'reference_id'] as $column) { $t->integer($column)->nullable(); }
            foreach (['user_name', 'module_name', 'table_name', 'action_type', 'reference_type', 'old_data', 'new_data', 'reason', 'ip_address'] as $column) { $t->text($column)->nullable(); }
            $t->timestamps(); $t->softDeletes();
        });
        $this->createActivityLog();
        DB::table('variations')->insert(['id' => 7, 'sub_sku' => 'SKU-7']);
        DB::table('business')->insert(['id' => 1, 'pos_settings' => json_encode(['amount_rounding_method' => 5])]);
        DB::table('purchase_lines')->insert(['id' => 1, 'transaction_id' => 1, 'lot_number' => 'LOT-A']);
        DB::table('purchase_lines')->insert(['id' => 2, 'transaction_id' => 1, 'lot_number' => 'LOT-B']);
        $this->user = new class {
            public $id = 7;
            public $username = 'Staff';
            public $permissions = ['stock_inventory.view', 'sell.update', 'stock_transfer.update', 'access_sell_return', 'stock_adjustment.update', 'view_purchase_price', 'purchase.update'];
            public function can($permission) { return in_array($permission, $this->permissions, true); }
        };
    }

    protected function tearDown(): void
    {
        DB::purge('lot_price_test'); config(['database.default' => $this->original]);
        parent::tearDown();
    }

    private function save(string $type, int $line, float $shown, float $price, array $locations = [1], int $business = 1): void
    {
        app(LotHistoryPriceService::class)->update($business, $type, $line, $locations, $this->user, $shown, $price, '127.0.0.1');
    }

    private function refused(int $status, callable $save): void
    {
        try { $save(); } catch (HttpException $e) { $this->assertSame($status, $e->getStatusCode()); return; }
        $this->fail('Expected the price to be refused with '.$status);
    }

    private function transfer(): void
    {
        DB::table('transactions')->insert(['id' => 20, 'type' => 'sell_transfer', 'total_before_tax' => 300, 'final_total' => 310]);
        DB::table('transactions')->insert(['id' => 21, 'type' => 'purchase_transfer', 'status' => 'received', 'location_id' => 2, 'transfer_parent_id' => 20, 'total_before_tax' => 300, 'final_total' => 310]);
        DB::table('transaction_sell_lines')->insert(['id' => 201, 'transaction_id' => 20, 'lot_no_line_id' => 1, 'quantity' => 2]);
        DB::table('transaction_sell_lines')->insert(['id' => 202, 'transaction_id' => 20, 'lot_no_line_id' => 2, 'quantity' => 1]);
        DB::table('purchase_lines')->insert(['id' => 211, 'transaction_id' => 21, 'lot_number' => 'LOT-A', 'quantity' => 2]);
        DB::table('purchase_lines')->insert(['id' => 212, 'transaction_id' => 21, 'lot_number' => 'LOT-B', 'quantity' => 1]);
    }

    public function test_sale_price_changes_one_line_and_keeps_its_tax_and_discount(): void
    {
        DB::table('transactions')->insert(['id' => 10, 'type' => 'sell', 'total_before_tax' => 199, 'final_total' => 200, 'round_off_amount' => 1]);
        DB::table('transaction_sell_lines')->insert(['id' => 101, 'transaction_id' => 10, 'unit_price' => 90, 'item_tax' => 9, 'unit_price_inc_tax' => 99, 'line_discount_type' => 'percentage', 'line_discount_amount' => 10]);
        DB::table('transaction_sell_lines')->insert(['id' => 102, 'transaction_id' => 10]);
        $this->save('sell', 101, 99, 198);
        $line = DB::table('transaction_sell_lines')->where('id', 101)->first();
        $this->assertEquals([200, 180, 18, 198], [$line->unit_price_before_discount, $line->unit_price, $line->item_tax, $line->unit_price_inc_tax]);
        $this->assertEquals(100, DB::table('transaction_sell_lines')->where('id', 102)->value('unit_price_inc_tax'));
        $sale = DB::table('transactions')->where('id', 10)->first();
        $this->assertEquals([298, 300, 2], [$sale->total_before_tax, $sale->final_total, $sale->round_off_amount]);
        Event::assertDispatched(SellCreatedOrModified::class);
    }

    public function test_transfer_price_updates_both_sides_from_either_row(): void
    {
        $this->transfer();
        $this->save('sell_transfer', 201, 100, 130);
        $this->save('purchase_transfer', 211, 130, 110, [2]);
        $this->assertEquals(110, DB::table('transaction_sell_lines')->where('id', 201)->value('unit_price_inc_tax'));
        $this->assertEquals(110, DB::table('purchase_lines')->where('id', 211)->value('purchase_price'));
        $this->assertEquals([330, 330], DB::table('transactions')->whereIn('id', [20, 21])->pluck('final_total')->all());
        $this->assertEquals([320, 320], DB::table('transactions')->whereIn('id', [20, 21])->pluck('total_before_tax')->all());
        $this->assertEquals(100, DB::table('transaction_sell_lines')->where('id', 202)->value('unit_price_inc_tax'));
        $this->assertEquals(100, DB::table('purchase_lines')->where('id', 212)->value('purchase_price_inc_tax'));
        $this->assertEquals(100, DB::table('purchase_lines')->where('id', 1)->value('purchase_price_inc_tax'));
        $this->assertSame(4, DB::table('smart_stock_action_logs')->count());
        Event::assertDispatchedTimes(StockTransferCreatedOrModified::class, 2);
    }

    public function test_transfer_without_a_clear_counterpart_is_refused_unchanged(): void
    {
        $this->transfer();
        DB::table('purchase_lines')->where('id', 211)->update(['lot_number' => 'OTHER']);
        $this->refused(422, fn () => $this->save('sell_transfer', 201, 100, 130));
        $this->refused(422, fn () => $this->save('purchase_transfer', 211, 100, 130, [2]));
        // Two same-lot rows at different prices cannot be told apart.
        DB::table('purchase_lines')->whereIn('id', [211, 212])->update(['lot_number' => 'LOT-A', 'quantity' => 2]);
        DB::table('purchase_lines')->where('id', 212)->update(['purchase_price_inc_tax' => 90]);
        DB::table('transaction_sell_lines')->where('id', 202)->update(['lot_no_line_id' => 1, 'quantity' => 2]);
        $this->refused(422, fn () => $this->save('sell_transfer', 201, 100, 130));
        $this->assertEquals([310, 310], DB::table('transactions')->whereIn('id', [20, 21])->pluck('final_total')->all());
        $this->assertSame(0, DB::table('smart_stock_action_logs')->count());
    }

    public function test_transfer_without_a_selected_lot_uses_the_lot_its_stock_came_from(): void
    {
        $this->transfer();
        DB::table('transaction_sell_lines')->where('id', 201)->update(['lot_no_line_id' => null]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => 201, 'purchase_line_id' => 1, 'quantity' => 2]);
        $this->save('sell_transfer', 201, 100, 130);
        $this->assertEquals(130, DB::table('purchase_lines')->where('id', 211)->value('purchase_price_inc_tax'));
    }

    public function test_receipt_corrected_on_its_own_keeps_a_matching_total(): void
    {
        $this->transfer();
        DB::table('purchase_lines')->where('id', 211)->update(['purchase_price_inc_tax' => 120]);
        DB::table('transactions')->where('id', 21)->update(['final_total' => 350]);
        $this->save('sell_transfer', 201, 100, 150);
        $this->assertEquals([410, 410], DB::table('transactions')->whereIn('id', [20, 21])->orderBy('id')->pluck('final_total')->all());
    }

    public function test_a_transfer_receipt_cannot_be_saved_as_a_purchase(): void
    {
        $this->transfer();
        $this->mock(\App\Utils\ModuleUtil::class)->shouldReceive('isSubscribed')->andReturn(true);
        session(['user.business_id' => 1]);
        $request = \Illuminate\Http\Request::create('/', 'PUT', ['shown_price' => 100, 'price' => 90]);
        $request->setUserResolver(fn () => $this->user);
        $this->refused(404, fn () => app(\Modules\SmartStockInventory\Http\Controllers\LotPriceController::class)
            ->update($request, app(LotHistoryPriceService::class), 'purchase', 211));
        $this->assertEquals(100, DB::table('purchase_lines')->where('id', 211)->value('purchase_price_inc_tax'));
    }

    public function test_return_price_updates_the_return_without_touching_the_sale(): void
    {
        DB::table('transactions')->insert(['id' => 10, 'type' => 'sell', 'total_before_tax' => 200, 'final_total' => 200]);
        DB::table('transaction_sell_lines')->insert(['id' => 101, 'transaction_id' => 10, 'quantity' => 2, 'quantity_returned' => 2]);
        DB::table('transactions')->insert(['id' => 30, 'type' => 'sell_return', 'return_parent_id' => 10, 'total_before_tax' => 200, 'final_total' => 200, 'payment_status' => 'paid']);
        DB::table('transaction_sell_lines')->insert(['id' => 301, 'transaction_id' => 30, 'parent_sell_line_id' => 101, 'quantity' => 2]);
        DB::table('transaction_payments')->insert(['transaction_id' => 30, 'amount' => 170]);
        $this->save('sell_return', 301, 100, 88.5);
        $return = DB::table('transactions')->where('id', 30)->first();
        $this->assertEquals(177, $return->final_total, 'Sale rounding must not apply to returns');
        $this->assertSame('partial', $return->payment_status);
        $this->assertEquals(88.5, DB::table('transaction_sell_lines')->where('id', 301)->value('unit_price_inc_tax'));
        $this->assertEquals(100, DB::table('transaction_sell_lines')->where('id', 101)->value('unit_price_inc_tax'));
        $this->assertEquals(200, DB::table('transactions')->where('id', 10)->value('final_total'));
        $this->refused(422, fn () => $this->save('sell', 101, 100, 90));
        $this->user->permissions = ['stock_inventory.view', 'access_own_sell_return'];
        $this->user->id = 8;
        $this->refused(404, fn () => $this->save('sell_return', 301, 88.5, 80));
    }

    public function test_adjustment_price_updates_its_total(): void
    {
        DB::table('transactions')->insert(['id' => 40, 'type' => 'stock_adjustment', 'final_total' => 250]);
        DB::table('stock_adjustment_lines')->insert(['id' => 401, 'transaction_id' => 40, 'quantity' => 2, 'unit_price' => 100]);
        $this->save('stock_adjustment', 401, 100, 80);
        $this->assertEquals(80, DB::table('stock_adjustment_lines')->value('unit_price'));
        $this->assertEquals(210, DB::table('transactions')->where('id', 40)->value('final_total'));
        Event::assertDispatched(StockAdjustmentCreatedOrModified::class);
    }

    public function test_stale_out_of_scope_locked_and_unpermitted_changes_are_refused(): void
    {
        DB::table('transactions')->insert(['id' => 40, 'type' => 'stock_adjustment', 'final_total' => 250]);
        DB::table('stock_adjustment_lines')->insert(['id' => 401, 'transaction_id' => 40, 'quantity' => 2, 'unit_price' => 100]);
        $this->refused(409, fn () => $this->save('stock_adjustment', 401, 90, 80));
        $this->refused(404, fn () => $this->save('stock_adjustment', 401, 100, 80, [2]));
        $this->refused(404, fn () => $this->save('stock_adjustment', 401, 100, 80, [1], 2));
        $this->refused(403, fn () => $this->save('production_sell', 401, 100, 80));
        DB::table('transactions')->where('id', 40)->update(['transaction_date' => today()->subDays(10)->toDateString()]);
        session(['business.transaction_edit_days' => 5]);
        $this->refused(422, fn () => $this->save('stock_adjustment', 401, 100, 80));
        $this->user->permissions = ['stock_inventory.view'];
        $this->refused(403, fn () => $this->save('stock_adjustment', 401, 100, 80));
        $this->assertEquals(100, DB::table('stock_adjustment_lines')->value('unit_price'));
        foreach (['purchase', 'sell', 'sell_transfer', 'sell_return', 'stock_adjustment'] as $type) {
            $this->assertSame('', LotHistoryPriceService::button($this->user, $type, 1, 100));
        }
    }

    public function test_every_price_change_is_recorded_with_user_lot_and_both_prices(): void
    {
        app()->setLocale('en');
        $this->transfer();
        DB::table('transactions')->insert(['id' => 10, 'type' => 'sell', 'final_total' => 100, 'total_before_tax' => 100]);
        DB::table('transaction_sell_lines')->insert(['id' => 101, 'transaction_id' => 10, 'lot_no_line_id' => 1]);
        DB::table('transactions')->insert(['id' => 30, 'type' => 'sell_return', 'final_total' => 100, 'total_before_tax' => 100]);
        DB::table('transaction_sell_lines')->insert(['id' => 301, 'transaction_id' => 30, 'parent_sell_line_id' => 99, 'lot_no_line_id' => 1]);
        DB::table('transactions')->insert(['id' => 40, 'type' => 'stock_adjustment', 'final_total' => 100]);
        DB::table('stock_adjustment_lines')->insert(['id' => 401, 'transaction_id' => 40, 'quantity' => 1, 'unit_price' => 100]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['stock_adjustment_line_id' => 401, 'purchase_line_id' => 1]);
        foreach ([['sell', 101, 10, 'Sell Price'], ['sell_transfer', 201, 20, 'Transfer Price'], ['sell_return', 301, 30, 'Return Price'], ['stock_adjustment', 401, 40, 'Adjustment Price']] as $index => [$type, $line, $document, $label]) {
            $this->save($type, $line, 100, 120.5);
            $log = $this->lastActivity();
            $this->assertSame($index + 1, DB::table('activity_log')->count(), $type);
            $this->assertSame($label.' · SKU-7 · LOT-A: 100.00 → 120.50', $log->properties['update_note']);
            $this->assertEquals([$document, 7, 1, 'edited'], [$log->subject_id, $log->causer_id, $log->business_id, $log->description]);
            $this->assertNotEquals($log->properties['old']['final_total'], $log->properties['attributes']['final_total']);
        }
    }

    public function test_price_is_not_saved_when_its_history_cannot_be_written(): void
    {
        $this->transfer();
        Schema::drop('activity_log');
        try { $this->save('sell_transfer', 201, 100, 130); $this->fail('Expected the missing log to stop the change'); }
        catch (\Illuminate\Database\QueryException $e) {}
        $this->assertEquals(100, DB::table('transaction_sell_lines')->where('id', 201)->value('unit_price_inc_tax'));
        $this->assertEquals(310, DB::table('transactions')->where('id', 20)->value('final_total'));
    }

    public function test_edit_button_targets_the_exact_line(): void
    {
        $html = LotHistoryPriceService::button($this->user, 'purchase_transfer', 211, '100.5000', 'en');
        $this->assertStringContainsString('/lot/price/purchase_transfer/211"', $html);
        $this->assertStringContainsString('data-price="100.5"', $html);
        $this->assertSame('', LotHistoryPriceService::button($this->user, 'production_sell', 1, 100));
    }
}
