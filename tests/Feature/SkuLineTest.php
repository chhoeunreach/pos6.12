<?php

namespace Tests\Feature;

use App\Events\PurchaseCreatedOrModified;
use App\Events\SellCreatedOrModified;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\SmartStockInventory\Services\SkuLineService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SkuLineTest extends TestCase
{
    use \Tests\Support\CreatesActivityLog;

    private $original;
    private $user;
    private $productUtil;
    private $transactionUtil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = config('database.default');
        config(['database.default' => 'sku_line_test', 'database.connections.sku_line_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Event::fake([SellCreatedOrModified::class, PurchaseCreatedOrModified::class]);
        session(['business.transaction_edit_days' => null]);
        Schema::create('transactions', function (Blueprint $t) {
            $t->integer('id'); $t->integer('business_id')->default(1); $t->integer('location_id')->default(1); $t->integer('created_by')->default(7); $t->integer('commission_agent')->nullable();
            $t->string('type')->default('purchase'); $t->string('status')->default('received'); $t->string('sub_type')->nullable(); $t->string('zatca_status')->nullable();
            $t->string('transaction_date')->default('2026-11-11'); $t->string('invoice_no')->nullable(); $t->string('ref_no')->nullable(); $t->integer('contact_id')->nullable(); $t->integer('return_parent_id')->nullable(); $t->integer('transfer_parent_id')->nullable();
            $t->double('total_before_tax')->default(230); $t->double('tax_amount')->default(0); $t->double('final_total')->default(225);
            $t->string('discount_type')->nullable()->default('fixed'); $t->double('discount_amount')->default(20); $t->integer('tax_id')->nullable();
            $t->double('shipping_charges')->default(15); $t->double('rp_redeemed_amount')->default(0); $t->string('packing_charge_type')->nullable(); $t->double('packing_charge')->default(0);
            $t->double('round_off_amount')->default(0); $t->string('payment_status')->default('partial'); $t->timestamps();
        });
        Schema::create('purchase_lines', function (Blueprint $t) {
            $t->increments('id'); $t->integer('transaction_id'); $t->integer('product_id'); $t->integer('variation_id'); $t->double('quantity');
            $t->double('pp_without_discount')->default(0); $t->double('discount_percent')->default(0); $t->double('purchase_price'); $t->double('purchase_price_inc_tax')->default(0);
            $t->double('item_tax'); $t->integer('tax_id')->nullable(); $t->double('quantity_sold')->default(0); $t->double('quantity_adjusted')->default(0);
            $t->double('quantity_returned')->default(0); $t->double('mfg_quantity_used')->default(0); $t->integer('purchase_order_line_id')->nullable();
            $t->integer('purchase_requisition_line_id')->nullable(); $t->string('lot_number')->nullable(); $t->date('exp_date')->nullable(); $t->timestamps();
        });
        Schema::create('transaction_sell_lines', function (Blueprint $t) {
            $t->increments('id'); $t->integer('transaction_id'); $t->integer('product_id')->default(70); $t->integer('variation_id')->default(7); $t->integer('parent_sell_line_id')->nullable();
            $t->double('unit_price_before_discount')->default(100); $t->double('unit_price')->default(90); $t->double('unit_price_inc_tax')->default(99);
            $t->string('line_discount_type')->nullable()->default('percentage'); $t->double('line_discount_amount')->default(10); $t->double('item_tax')->default(9);
            $t->integer('tax_id')->nullable(); $t->double('quantity')->default(2); $t->double('quantity_returned')->default(0); $t->integer('lot_no_line_id')->nullable(); $t->timestamps();
        });
        Schema::create('transaction_sell_lines_purchase_lines', function (Blueprint $t) {
            $t->increments('id'); $t->integer('purchase_line_id'); $t->integer('sell_line_id')->nullable(); $t->integer('stock_adjustment_line_id')->nullable();
            $t->double('quantity')->default(1); $t->double('qty_returned')->default(0); $t->timestamps();
        });
        Schema::create('stock_adjustment_lines', function (Blueprint $t) { $t->increments('id'); $t->integer('transaction_id')->nullable(); $t->integer('lot_no_line_id')->nullable(); });
        Schema::create('transaction_payments', function (Blueprint $t) { $t->integer('transaction_id'); $t->double('amount'); $t->boolean('is_return')->default(false); });
        Schema::create('business', function (Blueprint $t) { $t->integer('id'); $t->text('pos_settings')->nullable(); $t->string('accounting_method')->default('fifo'); });
        Schema::create('products', function (Blueprint $t) { $t->integer('id'); $t->string('type')->default('single'); $t->integer('unit_id')->default(1); });
        Schema::create('contacts', function (Blueprint $t) { $t->integer('id'); $t->string('name')->nullable(); });
        Schema::create('units', function (Blueprint $t) { $t->integer('id'); $t->boolean('allow_decimal')->default(false); });
        Schema::create('variation_location_details', function (Blueprint $t) { $t->integer('variation_id'); $t->integer('location_id'); $t->double('qty_available'); });
        Schema::create('tax_rates', function (Blueprint $t) { $t->integer('id'); $t->integer('business_id'); $t->double('amount'); });
        $this->createActivityLog();
        Schema::create('smart_stock_action_logs', function (Blueprint $t) {
            $t->increments('id');
            foreach (['user_id', 'business_id', 'location_id', 'record_id', 'reference_id'] as $column) { $t->integer($column)->nullable(); }
            foreach (['user_name', 'module_name', 'table_name', 'action_type', 'reference_type', 'old_data', 'new_data', 'reason', 'ip_address'] as $column) { $t->text($column)->nullable(); }
            $t->timestamps(); $t->softDeletes();
        });
        // Purchase #5: 2 x 110 (100 + 10% tax) of SKU 7, 1 x 10 of SKU 8; fixed discount 20, shipping 15 → 225. Paid 215.
        DB::table('transactions')->insert(['id' => 5]);
        DB::table('purchase_lines')->insert(['id' => 51, 'transaction_id' => 5, 'product_id' => 70, 'variation_id' => 7, 'quantity' => 2, 'pp_without_discount' => 100, 'purchase_price' => 100, 'purchase_price_inc_tax' => 110, 'item_tax' => 10, 'tax_id' => 3]);
        DB::table('purchase_lines')->insert(['id' => 52, 'transaction_id' => 5, 'product_id' => 80, 'variation_id' => 8, 'quantity' => 1, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0]);
        DB::table('transaction_payments')->insert(['transaction_id' => 5, 'amount' => 215]);
        // Sale #1: 2 x 99 of SKU 7, 1 x 52 of SKU 8; no invoice discount or tax → 250.
        DB::table('transactions')->insert(['id' => 1, 'type' => 'sell', 'status' => 'final', 'invoice_no' => 'INV-1', 'total_before_tax' => 250, 'final_total' => 250,
            'discount_type' => null, 'discount_amount' => 0, 'shipping_charges' => 0, 'payment_status' => 'paid']);
        DB::table('transaction_sell_lines')->insert(['id' => 11, 'transaction_id' => 1]);
        DB::table('transaction_sell_lines')->insert(['id' => 12, 'transaction_id' => 1, 'product_id' => 80, 'variation_id' => 8, 'quantity' => 1, 'unit_price_before_discount' => 52, 'unit_price' => 52, 'unit_price_inc_tax' => 52, 'item_tax' => 0, 'line_discount_amount' => 0]);
        DB::table('transaction_payments')->insert(['transaction_id' => 1, 'amount' => 250]);
        DB::table('business')->insert(['id' => 1, 'pos_settings' => json_encode([])]);
        DB::table('products')->insert([['id' => 70], ['id' => 80]]);
        DB::table('units')->insert(['id' => 1, 'allow_decimal' => false]);

        $this->productUtil = \Mockery::mock(ProductUtil::class);
        $this->transactionUtil = \Mockery::mock(TransactionUtil::class);
        $this->app->instance(ProductUtil::class, $this->productUtil);
        $this->app->instance(TransactionUtil::class, $this->transactionUtil);
        $this->user = new class {
            public $id = 7;
            public $username = 'Staff';
            public $permissions = ['stock_inventory.view', 'sell.update', 'sell.view', 'purchase.update', 'direct_sell.view'];
            public function can($permission) { return in_array($permission, $this->permissions, true); }
        };
    }

    protected function tearDown(): void
    {
        DB::purge('sku_line_test'); config(['database.default' => $this->original]);
        parent::tearDown();
    }

    private function service(): SkuLineService
    {
        return app(SkuLineService::class);
    }

    private function assertHttpError(int $status, string $message, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected HTTP ' . $status);
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_add_purchase_line_copies_tax_adds_stock_and_updates_totals(): void
    {
        $this->productUtil->shouldReceive('updateProductQuantity')->once()->with(1, 70, 7, 3.0, 0, null, false);
        $this->productUtil->shouldReceive('adjustStockOverSelling')->once();

        $this->service()->addPurchaseLine(1, 7, 5, [1], $this->user, ['quantity' => 3, 'unit_price' => 50, 'lot_number' => 'L-9', 'reason' => 'Missed line'], '127.0.0.1');

        $line = DB::table('purchase_lines')->where('transaction_id', 5)->orderByDesc('id')->first();
        $this->assertEquals([3, 50, 50, 55, 5, 3, 'L-9'], [$line->quantity, $line->pp_without_discount, $line->purchase_price, $line->purchase_price_inc_tax, $line->item_tax, $line->tax_id, $line->lot_number]);
        $purchase = DB::table('transactions')->find(5);
        // 230 + 3 x 55 = 395; minus fixed 20, plus shipping 15 → 390.
        $this->assertEquals([395, 390, 'partial'], [$purchase->total_before_tax, $purchase->final_total, $purchase->payment_status]);
        $this->assertSame('add_sku_purchase_line', DB::table('smart_stock_action_logs')->value('action_type'));
        Event::assertDispatched(PurchaseCreatedOrModified::class);
    }

    public function test_add_purchase_line_refuses_fractions_for_whole_unit_products(): void
    {
        $this->assertHttpError(422, 'whole-unit', fn () => $this->service()->addPurchaseLine(1, 7, 5, [1], $this->user, ['quantity' => 1.5, 'unit_price' => 50, 'reason' => 'x'], '127.0.0.1'));
        $this->assertSame(2, DB::table('purchase_lines')->count());
    }

    public function test_delete_purchase_line_removes_stock_and_updates_totals(): void
    {
        $this->productUtil->shouldReceive('updateProductQuantity')->once()->with(1, 80, 8, 0, 1.0, null, false);

        $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'Wrong item', '127.0.0.1');

        $this->assertNull(DB::table('purchase_lines')->find(52));
        $purchase = DB::table('transactions')->find(5);
        $this->assertEquals([220, 215, 'paid'], [$purchase->total_before_tax, $purchase->final_total, $purchase->payment_status]);
        Event::assertDispatched(PurchaseCreatedOrModified::class);
    }

    public function test_partly_sold_purchase_line_offers_to_remove_only_the_unsold_rest(): void
    {
        DB::table('purchase_lines')->where('id', 51)->update(['quantity_sold' => 1]);
        try {
            $this->service()->deletePurchaseLine(1, 5, 51, [1], $this->user, 'x', '127.0.0.1');
            $this->fail('Whole delete of a partly sold line must be refused.');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            $body = $e->getResponse()->getData(true);
            $this->assertSame(422, $e->getResponse()->getStatusCode());
            $this->assertEquals(1, $body['unsold_qty']);
            $this->assertSame([], $body['move_targets']);
            $this->assertStringContainsString('1 sold', $body['message']);
        }

        // The location really holds less than the unsold quantity: refuse rather than go negative.
        DB::table('variation_location_details')->insert(['variation_id' => 7, 'location_id' => 1, 'qty_available' => 0]);
        $this->assertHttpError(422, 'Only 0 in stock', fn () => $this->service()->deletePurchaseLine(1, 5, 51, [1], $this->user, 'x', '127.0.0.1', 'unsold'));

        DB::table('variation_location_details')->update(['qty_available' => 1]);
        $this->productUtil->shouldReceive('updateProductQuantity')->once()->with(1, 70, 7, 0, 1.0, null, false);
        $this->service()->deletePurchaseLine(1, 5, 51, [1], $this->user, 'Bought one too many', '127.0.0.1', 'unsold');

        $this->assertEquals(1, DB::table('purchase_lines')->where('id', 51)->value('quantity'));
        $purchase = DB::table('transactions')->find(5);
        // 230 - 1 x 110 = 120; minus fixed 20, plus shipping 15 → 115. Paid 215.
        $this->assertEquals([120, 115, 'paid'], [$purchase->total_before_tax, $purchase->final_total, $purchase->payment_status]);
        $this->assertSame('reduce_sku_purchase_line', DB::table('smart_stock_action_logs')->value('action_type'));
    }

    private function refusal(callable $action): array
    {
        try {
            $action();
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            $this->assertSame(422, $e->getResponse()->getStatusCode());

            return $e->getResponse()->getData(true);
        }
        $this->fail('Expected the whole delete to be refused.');
    }

    /** Line 52 (SKU 8, qty 1) is fully sold on sale line 12, which picked this lot. Line 61 on purchase #7 has 3 unsold of SKU 8. */
    private function soldLineWithAnotherLot(string $sellType = 'sell'): void
    {
        DB::table('transactions')->where('id', 1)->update(['type' => $sellType, 'ref_no' => 'ST-1']);
        DB::table('purchase_lines')->where('id', 52)->update(['quantity_sold' => 1]);
        DB::table('transaction_sell_lines')->where('id', 12)->update(['lot_no_line_id' => 52]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['id' => 900, 'purchase_line_id' => 52, 'sell_line_id' => 12, 'quantity' => 1]);
        DB::table('transactions')->insert(['id' => 7, 'ref_no' => 'PO-7', 'transaction_date' => '2026-10-01']);
        DB::table('purchase_lines')->insert(['id' => 61, 'transaction_id' => 7, 'product_id' => 80, 'variation_id' => 8, 'quantity' => 3, 'purchase_price' => 8, 'purchase_price_inc_tax' => 8, 'item_tax' => 0, 'lot_number' => 'B']);
        DB::table('variation_location_details')->insert(['variation_id' => 8, 'location_id' => 1, 'qty_available' => 3]);
    }

    public function test_fully_sold_line_bought_by_mistake_moves_its_sale_to_the_chosen_lot(): void
    {
        $this->soldLineWithAnotherLot();
        $body = $this->refusal(fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1'));
        $this->assertNull($body['unsold_qty']);
        $this->assertEquals(1, $body['move_qty'], $body['message']);
        $this->assertSame(61, $body['move_targets'][0]['id']);
        $this->assertStringContainsString('Lot B - PO-7', $body['move_targets'][0]['label']);

        $this->productUtil->shouldReceive('updateProductQuantity')->once()->with(1, 80, 8, 0, 1.0, null, false);
        $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'Bought by mistake', '127.0.0.1', 'move', 61);

        $this->assertNull(DB::table('purchase_lines')->find(52));
        $this->assertEquals(61, DB::table('transaction_sell_lines_purchase_lines')->where('id', 900)->value('purchase_line_id'));
        $this->assertEquals(61, DB::table('transaction_sell_lines')->where('id', 12)->value('lot_no_line_id'));
        $this->assertEquals(1, DB::table('purchase_lines')->where('id', 61)->value('quantity_sold'));
        $purchase = DB::table('transactions')->find(5);
        $this->assertEquals([220, 215, 'paid'], [$purchase->total_before_tax, $purchase->final_total, $purchase->payment_status]);
        $this->assertSame('move_and_delete_sku_purchase_line', DB::table('smart_stock_action_logs')->value('action_type'));
        Event::assertDispatched(SellCreatedOrModified::class);
    }

    public function test_move_refuses_a_lot_that_is_not_a_valid_target(): void
    {
        $this->soldLineWithAnotherLot();
        $this->assertHttpError(422, 'Choose another lot', fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1', 'move', 51));
        $this->assertNotNull(DB::table('purchase_lines')->find(52));
    }

    public function test_transfer_from_a_mistaken_line_moves_to_the_chosen_lot_and_relabels_the_receiving_copy(): void
    {
        $this->soldLineWithAnotherLot('sell_transfer');
        DB::table('purchase_lines')->where('id', 52)->update(['lot_number' => 'A']);
        // Receiving branch (location 2): the transfer copied lot A and its own transfer price 9.
        DB::table('transactions')->insert(['id' => 8, 'type' => 'purchase_transfer', 'location_id' => 2, 'transfer_parent_id' => 1]);
        DB::table('purchase_lines')->insert(['id' => 71, 'transaction_id' => 8, 'product_id' => 80, 'variation_id' => 8, 'quantity' => 1, 'purchase_price' => 9, 'purchase_price_inc_tax' => 9, 'item_tax' => 0, 'lot_number' => 'A']);

        $body = $this->refusal(fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1'));
        $this->assertSame(61, $body['move_targets'][0]['id']);

        $this->productUtil->shouldReceive('updateProductQuantity')->once()->with(1, 80, 8, 0, 1.0, null, false);
        $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'Bought by mistake', '127.0.0.1', 'move', 61);

        $this->assertNull(DB::table('purchase_lines')->find(52));
        $this->assertEquals(61, DB::table('transaction_sell_lines_purchase_lines')->where('id', 900)->value('purchase_line_id'));
        $this->assertEquals(61, DB::table('transaction_sell_lines')->where('id', 12)->value('lot_no_line_id'));
        $receiving = DB::table('purchase_lines')->find(71);
        $this->assertEquals(['B', 9], [$receiving->lot_number, $receiving->purchase_price]);
        Event::assertNotDispatched(SellCreatedOrModified::class);
    }

    public function test_lot_received_after_the_sale_is_not_offered(): void
    {
        // The unit was transferred away on 2026-11-11 and came back later as lot B: B cannot be the source.
        $this->soldLineWithAnotherLot('sell_transfer');
        DB::table('transactions')->where('id', 7)->update(['transaction_date' => '2026-11-12']);
        $body = $this->refusal(fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1'));
        $this->assertSame([], $body['move_targets']);
        $this->assertStringContainsString('received before that sale/transfer', $body['message']);
        // The popup explains what holds the stock and how to fix it.
        $this->assertStringContainsString('Stock transfer ST-1', $body['links'][0]['label']);
        $this->assertStringContainsString('/stock-transfers/1/edit', $body['links'][0]['url']);
        $this->assertStringContainsString('edit or delete the transfer', implode(' ', $body['steps']));
        $this->assertStringContainsString('Lot B - PO-7', $body['late_lots'][0]);
        $this->assertHttpError(422, 'Choose another lot', fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1', 'move', 61));
    }

    public function test_delete_purchase_line_is_blocked_when_its_stock_was_used(): void
    {
        DB::table('purchase_lines')->where('id', 51)->update(['quantity_sold' => 2]);
        $body = $this->refusal(fn () => $this->service()->deletePurchaseLine(1, 5, 51, [1], $this->user, 'x', '127.0.0.1'));
        $this->assertStringContainsString('2 sold', $body['message']);
        $this->assertNull($body['unsold_qty']);

        DB::table('purchase_lines')->where('id', 51)->update(['quantity_sold' => 0]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['purchase_line_id' => 51, 'sell_line_id' => 99]);
        $this->assertHttpError(422, 'linked', fn () => $this->service()->deletePurchaseLine(1, 5, 51, [1], $this->user, 'x', '127.0.0.1'));
        $this->assertSame(2, DB::table('purchase_lines')->count());
    }

    public function test_purchase_lines_cannot_change_without_permission_or_with_returns(): void
    {
        $this->user->permissions = ['stock_inventory.view'];
        $this->assertHttpError(403, '', fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1'));

        $this->user->permissions = ['stock_inventory.view', 'purchase.update'];
        DB::table('transactions')->insert(['id' => 6, 'type' => 'purchase_return', 'return_parent_id' => 5]);
        $this->assertHttpError(422, 'return', fn () => $this->service()->deletePurchaseLine(1, 5, 52, [1], $this->user, 'x', '127.0.0.1'));
    }

    public function test_add_sale_line_copies_discount_and_tax_takes_stock_and_maps_lots(): void
    {
        $this->productUtil->shouldReceive('decreaseProductQuantity')->once()->with(70, 7, 1, 1.0);
        $this->transactionUtil->shouldReceive('adjustMappingPurchaseSell')->once()
            ->withArgs(fn ($status, $sale, $business, $deleted) => $status === 'final' && $sale->id == 1 && $business['id'] === 1 && $deleted === []);

        $this->service()->addSaleLine(1, 7, 1, [1], $this->user, ['quantity' => 1, 'unit_price' => 100, 'reason' => 'Forgot item'], '127.0.0.1');

        $line = DB::table('transaction_sell_lines')->where('transaction_id', 1)->orderByDesc('id')->first();
        $this->assertEquals([1, 100, 90, 9, 99, 'percentage', 10], [$line->quantity, $line->unit_price_before_discount, $line->unit_price, $line->item_tax, $line->unit_price_inc_tax, $line->line_discount_type, $line->line_discount_amount]);
        $sale = DB::table('transactions')->find(1);
        $this->assertEquals([349, 349, 'partial'], [$sale->total_before_tax, $sale->final_total, $sale->payment_status]);
        Event::assertDispatched(SellCreatedOrModified::class);
    }

    public function test_delete_sale_line_uses_core_restock_and_lot_release(): void
    {
        $this->transactionUtil->shouldReceive('deleteSellLines')->once()->with([12], 1, true)
            ->andReturnUsing(fn () => DB::table('transaction_sell_lines')->where('id', 12)->delete());
        $this->transactionUtil->shouldReceive('adjustMappingPurchaseSell')->once()
            ->withArgs(fn ($status, $sale, $business, $deleted) => $status === 'final' && $deleted === [12]);

        $this->service()->deleteSaleLine(1, 1, 12, [1], $this->user, 'Wrong item', '127.0.0.1');

        $sale = DB::table('transactions')->find(1);
        $this->assertEquals([198, 198, 'paid'], [$sale->total_before_tax, $sale->final_total, $sale->payment_status]);
    }

    public function test_the_only_sale_line_cannot_be_deleted(): void
    {
        DB::table('transaction_sell_lines')->where('id', 12)->delete();
        $this->assertHttpError(422, 'only line', fn () => $this->service()->deleteSaleLine(1, 1, 11, [1], $this->user, 'x', '127.0.0.1'));
    }
}
