<?php

use Illuminate\Support\Facades\Route;
use Modules\SmartStockInventory\Http\Controllers\StockPurchaseCostController;

Route::middleware(['web', 'auth'])->prefix('smart-stock-inventory')->group(function () {
    Route::get('/install', ['\Modules\SmartStockInventory\Http\Controllers\InstallController', 'index']);
    Route::post('/install', ['\Modules\SmartStockInventory\Http\Controllers\InstallController', 'install']);
    Route::get('/install/uninstall', ['\Modules\SmartStockInventory\Http\Controllers\InstallController', 'uninstall']);
    Route::get('/install/update', ['\Modules\SmartStockInventory\Http\Controllers\InstallController', 'update']);
});

Route::middleware([
    'web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'ssi.access',
])->prefix('smart-stock-inventory')->group(function () {
    Route::get('/enterprise/audits', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiAuditController', 'index'])->name('ssi.enterprise.audit.index');
    Route::post('/enterprise/audits', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiAuditController', 'store'])->name('ssi.enterprise.audit.store');
    Route::get('/enterprise/audits/{audit}', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiAuditController', 'show'])->name('ssi.enterprise.audit.show');
    Route::post('/enterprise/audits/{audit}/start', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiAuditController', 'start'])->name('ssi.enterprise.audit.start');
    Route::post('/enterprise/audits/{audit}/items/{item}/verify', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiAuditController', 'verifyItem'])->name('ssi.enterprise.audit.items.verify');
    Route::post('/enterprise/audits/{audit}/approve', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiAuditController', 'approve'])->name('ssi.enterprise.audit.approve');
    Route::get('/enterprise/audits/{audit}/scanner', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiScannerController', 'mobile'])->name('ssi.enterprise.scanner.mobile');
    Route::post('/enterprise/audits/{audit}/scan', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiScannerController', 'scan'])->name('ssi.enterprise.scanner.scan');
    Route::get('/enterprise/reports', ['\Modules\SmartStockInventory\Http\Controllers\Enterprise\SsiReportController', 'index'])->name('ssi.enterprise.report.index');

    Route::get('/dashboard', ['\Modules\SmartStockInventory\Http\Controllers\DashboardController', 'index'])->name('ssi.dashboard');
    Route::get('/dashboard/detail/{metric}', ['\Modules\SmartStockInventory\Http\Controllers\DashboardController', 'detail'])->name('ssi.dashboard.detail');
    Route::get('/dashboard/export', ['\Modules\SmartStockInventory\Http\Controllers\DashboardController', 'export'])->name('ssi.dashboard.export');
    Route::get('/dashboard/print', ['\Modules\SmartStockInventory\Http\Controllers\DashboardController', 'print'])->name('ssi.dashboard.print');
    Route::get('/dashboard/refresh', ['\Modules\SmartStockInventory\Http\Controllers\DashboardController', 'refresh'])->name('ssi.dashboard.refresh');

    Route::get('/count', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'index'])->name('ssi.count.index');
    Route::get('/count/enterprise', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'index'])->name('ssi.count.enterprise');
    Route::post('/count/enterprise/session', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'createSession'])->name('ssi.count.enterprise.session');
    Route::post('/count/enterprise/session/{session}/assign', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'assignCounter'])->name('ssi.count.enterprise.assign');
    Route::post('/count/enterprise/session/{session}/line', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'countLine'])->name('ssi.count.enterprise.line');
    Route::post('/count/enterprise/session/{session}/line/{line}/verify', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'verifyLine'])->name('ssi.count.enterprise.verify');
    Route::post('/count/enterprise/session/{session}/approve', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'approve'])->name('ssi.count.enterprise.approve');
    Route::post('/count/enterprise/session/{session}/freeze', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'freeze'])->name('ssi.count.enterprise.freeze');
    Route::get('/count/enterprise/session/{session}/dashboard', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'dashboard'])->name('ssi.count.enterprise.dashboard');
    Route::get('/count/enterprise/session/{session}/adjustment-preview', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'adjustmentPreview'])->name('ssi.count.enterprise.adjustment_preview');
    Route::get('/count/enterprise/session/{session}/mobile', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'mobile'])->name('ssi.count.enterprise.mobile');
    Route::get('/count/reports', ['\Modules\SmartStockInventory\Http\Controllers\InventoryEnterpriseController', 'reports'])->name('ssi.count.reports');
    Route::post('/count/store', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'store'])->name('ssi.count.store');
    Route::post('/count/session/update/{session}', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'updateSession'])->name('ssi.count.session.update');
    Route::post('/count/line/update/{line}', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'updateLine'])->name('ssi.count.line.update');
    Route::delete('/count/session/delete/{session}', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'deleteSession'])->name('ssi.count.session.delete');
    Route::delete('/count/line/delete/{line}', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'deleteLine'])->name('ssi.count.line.delete');
    Route::delete('/count/imported/delete', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'deleteImported'])->name('ssi.count.imported.delete');
    Route::post('/count/complete', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'complete'])->name('ssi.count.complete');
    Route::get('/count/export', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'export'])->name('ssi.count.export');
    Route::get('/count/print/{session}', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'print'])->name('ssi.count.print');
    Route::post('/count/import', ['\Modules\SmartStockInventory\Http\Controllers\InventoryCountController', 'import'])->name('ssi.count.import');

    Route::get('/verification', ['\Modules\SmartStockInventory\Http\Controllers\VerificationController', 'index'])->name('ssi.verification.index');
    Route::post('/verification/approve/{session}', ['\Modules\SmartStockInventory\Http\Controllers\VerificationController', 'approve'])->name('ssi.verification.approve');
    Route::post('/verification/reject/{session}', ['\Modules\SmartStockInventory\Http\Controllers\VerificationController', 'reject'])->name('ssi.verification.reject');
    Route::post('/verification/recount/{session}', ['\Modules\SmartStockInventory\Http\Controllers\VerificationController', 'recount'])->name('ssi.verification.recount');
    Route::get('/verification/export', ['\Modules\SmartStockInventory\Http\Controllers\VerificationController', 'export'])->name('ssi.verification.export');
    Route::get('/verification/print', ['\Modules\SmartStockInventory\Http\Controllers\VerificationController', 'print'])->name('ssi.verification.print');
    Route::get('/authority', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'index'])->name('ssi.authority.index');
    Route::get('/authority/{id}/recovery', ['\\Modules\\SmartStockInventory\\Http\\Controllers\\AuthorityController', 'recovery'])->whereNumber('id')->name('ssi.authority.recovery');
    Route::post('/authority/{id}/recovery/preview', ['\\Modules\\SmartStockInventory\\Http\\Controllers\\AuthorityController', 'previewRecovery'])->whereNumber('id')->name('ssi.authority.recovery_preview');
    Route::post('/authority/{id}/recovery/apply', ['\\Modules\\SmartStockInventory\\Http\\Controllers\\AuthorityController', 'applyRecovery'])->whereNumber('id')->name('ssi.authority.recovery_apply');
    Route::get('/authority/details', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'details'])->name('ssi.authority.details');
    Route::post('/authority/preview-full-fix', ['\\Modules\\SmartStockInventory\\Http\\Controllers\\AuthorityController', 'previewFullFix'])->name('ssi.authority.preview_full_fix');
    Route::post('/authority/fix-mismatches', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'fixMismatches'])->name('ssi.authority.fix_mismatches');
    Route::post('/authority/force-preview', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'previewForceFix'])->name('ssi.authority.force_preview');
    Route::post('/authority/force-apply', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'applyForceFix'])->name('ssi.authority.force_apply');
    Route::post('/authority/{id}/preview', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'preview'])->whereNumber('id')->name('ssi.authority.preview');
    Route::post('/authority/{id}/apply', ['\Modules\SmartStockInventory\Http\Controllers\AuthorityController', 'apply'])->whereNumber('id')->name('ssi.authority.apply');
    Route::get('/mismatch', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'index'])->name('ssi.mismatch.index');
    Route::post('/mismatch/preview-fix', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'previewFix'])->name('ssi.mismatch.preview_fix');
    Route::post('/mismatch/fix-auto', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'fixAuto'])->name('ssi.mismatch.fix_auto');
    Route::post('/mismatch/rollback', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'rollback'])->name('ssi.mismatch.rollback');
    Route::get('/mismatch/logs', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'logs'])->name('ssi.mismatch.logs');
    Route::get('/fix-logs', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'fixLogs'])->name('ssi.fix_logs');
    Route::delete('/fix-logs/delete/{id}', ['\Modules\SmartStockInventory\Http\Controllers\MismatchController', 'deleteLog'])->name('ssi.fix_logs.delete');

    Route::get('/movement', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'index'])->name('ssi.movement.index');
    Route::get('/movement/search-sku', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'searchSku'])->name('ssi.movement.search_sku');
    Route::get('/movement/export', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'export'])->name('ssi.movement.export');
    Route::get('/movement/print', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'print'])->name('ssi.movement.print');
    Route::get('/movement/{transaction}/edit-modal', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'editModal'])->name('ssi.movement.edit_modal');
    Route::post('/movement/{transaction}/edit-modal', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'updateModal'])->name('ssi.movement.update_modal');
    Route::post('/movement/{transaction}/void', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'voidTransaction'])->name('ssi.movement.void');
    Route::post('/movement/{transaction}/restore', ['\Modules\SmartStockInventory\Http\Controllers\MovementController', 'restoreTransaction'])->name('ssi.movement.restore');

    Route::get('/imei', ['\Modules\SmartStockInventory\Http\Controllers\ImeiController', 'index'])->name('ssi.imei.index');
    Route::get('/imei/export', ['\Modules\SmartStockInventory\Http\Controllers\ImeiController', 'export'])->name('ssi.imei.export');
    Route::get('/imei/history/{imei}', ['\Modules\SmartStockInventory\Http\Controllers\ImeiController', 'history'])->name('ssi.imei.history');
    Route::post('/imei/update', ['\Modules\SmartStockInventory\Http\Controllers\ImeiController', 'updateStatus'])->name('ssi.imei.update');
    Route::get('/sku/export', [\Modules\SmartStockInventory\Http\Controllers\SkuController::class, 'exportProducts'])->name('ssi.sku.products.export');
    Route::get('/sku/purchase-cost/{sourceName}/{line}', [\Modules\SmartStockInventory\Http\Controllers\SkuPurchaseCostController::class, 'edit'])->where(['sourceName' => 'main', 'line' => '[0-9]+'])->name('ssi.sku.cost.edit');
    Route::put('/sku/purchase-cost/{sourceName}/{line}', [\Modules\SmartStockInventory\Http\Controllers\SkuPurchaseCostController::class, 'update'])->where(['sourceName' => 'main', 'line' => '[0-9]+'])->name('ssi.sku.cost.update');
    Route::get('/sku/{variation}/sales/{transaction}/unit-price', [\Modules\SmartStockInventory\Http\Controllers\SkuSalePriceController::class, 'edit'])->whereNumber(['variation', 'transaction'])->name('ssi.sku.sale_price.edit');
    Route::put('/sku/{variation}/sales/{transaction}/unit-price', [\Modules\SmartStockInventory\Http\Controllers\SkuSalePriceController::class, 'update'])->whereNumber(['variation', 'transaction'])->name('ssi.sku.sale_price.update');
    Route::post('/sku/{variation}/purchases/{transaction}/lines', [\Modules\SmartStockInventory\Http\Controllers\SkuLineController::class, 'storePurchaseLine'])->whereNumber(['variation', 'transaction'])->name('ssi.sku.purchase_line.store');
    Route::delete('/sku/{variation}/purchases/{transaction}/lines/{line}', [\Modules\SmartStockInventory\Http\Controllers\SkuLineController::class, 'destroyPurchaseLine'])->whereNumber(['variation', 'transaction', 'line'])->name('ssi.sku.purchase_line.destroy');
    Route::post('/sku/{variation}/sales/{transaction}/lines', [\Modules\SmartStockInventory\Http\Controllers\SkuLineController::class, 'storeSaleLine'])->whereNumber(['variation', 'transaction'])->name('ssi.sku.sale_line.store');
    Route::delete('/sku/{variation}/sales/{transaction}/lines/{line}', [\Modules\SmartStockInventory\Http\Controllers\SkuLineController::class, 'destroySaleLine'])->whereNumber(['variation', 'transaction', 'line'])->name('ssi.sku.sale_line.destroy');
    Route::get('/sku', [\Modules\SmartStockInventory\Http\Controllers\SkuController::class, 'index'])->name('ssi.sku.index');
    Route::put('/sku/{variation}/lots/{line}', [\Modules\SmartStockInventory\Http\Controllers\SkuController::class, 'updateLot'])->whereNumber(['variation', 'line'])->name('ssi.sku.lot.update');
    Route::get('/sku/history/{variation}', [\Modules\SmartStockInventory\Http\Controllers\SkuController::class, 'history'])->whereNumber('variation')->name('ssi.sku.history');
    Route::get('/sku/history/{variation}/export', [\Modules\SmartStockInventory\Http\Controllers\SkuController::class, 'export'])->whereNumber('variation')->name('ssi.sku.export');

    Route::get('/compare-price', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'index'])->name('ssi.compare_price.index');
    Route::get('/compare-price/create', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'create'])->name('ssi.compare_price.create');
    Route::post('/compare-price', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'store'])->name('ssi.compare_price.store');
    Route::get('/compare-price/template', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'template'])->name('ssi.compare_price.template');
    Route::post('/compare-price/import-preview', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'importPreview'])->name('ssi.compare_price.import_preview');
    Route::get('/compare-price/search-sku', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'searchSku'])->name('ssi.compare_price.search_sku');
    Route::get('/compare-price/{id}', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'show'])->whereNumber('id')->name('ssi.compare_price.show');
    Route::get('/compare-price/{id}/edit', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'edit'])->whereNumber('id')->name('ssi.compare_price.edit');
    Route::put('/compare-price/{id}', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'update'])->whereNumber('id')->name('ssi.compare_price.update');
    Route::delete('/compare-price/{id}', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'destroy'])->whereNumber('id')->name('ssi.compare_price.destroy');
    Route::get('/compare-price/{id}/export', [\Modules\SmartStockInventory\Http\Controllers\PriceCompareController::class, 'export'])->whereNumber('id')->name('ssi.compare_price.export');
    Route::get('/lot', ['\Modules\SmartStockInventory\Http\Controllers\LotController', 'index'])->name('ssi.lot.index');
    Route::get('/lot/export', ['\Modules\SmartStockInventory\Http\Controllers\LotController', 'export'])->name('ssi.lot.export');
    Route::get('/lot/history/{lot}', ['\Modules\SmartStockInventory\Http\Controllers\LotController', 'history'])->name('ssi.lot.history');
    Route::put('/lot/price/{type}/{line}', [\Modules\SmartStockInventory\Http\Controllers\LotPriceController::class, 'update'])->where(['type' => 'purchase|opening_stock|production_purchase|sell|sell_transfer|purchase_transfer|sell_return|stock_adjustment', 'line' => '[0-9]+'])->name('ssi.lot.price.update');
    Route::post('/lot/update', ['\Modules\SmartStockInventory\Http\Controllers\LotController', 'updateLot'])->name('ssi.lot.update');

    Route::get('/stock-reports/sell/purchase-cost/{sourceName}/{line}', [StockPurchaseCostController::class, 'edit'])->where(['sourceName' => 'main', 'line' => '[0-9]+'])->name('ssi.report.purchase_cost.edit');
    Route::put('/stock-reports/sell/purchase-cost/{sourceName}/{line}', [StockPurchaseCostController::class, 'update'])->where(['sourceName' => 'main', 'line' => '[0-9]+'])->name('ssi.report.purchase_cost.update');
    Route::get('/stock-reports/sell', ['\Modules\SmartStockInventory\Http\Controllers\StockReportController', 'stockSellReport'])->name('ssi.report.stock_sell');
    Route::get('/stock-reports/purchase', ['\Modules\SmartStockInventory\Http\Controllers\StockReportController', 'stockPurchaseReport'])->name('ssi.report.stock_purchase');
    Route::get('/stock-reports/transfer', ['\Modules\SmartStockInventory\Http\Controllers\StockReportController', 'stockTransferReport'])->name('ssi.report.stock_transfer');
    Route::get('/stock-reports/adjustment', ['\Modules\SmartStockInventory\Http\Controllers\StockReportController', 'stockAdjustmentReport'])->name('ssi.report.stock_adjustment');
    Route::get('/stock-reports/sell-return', ['\Modules\SmartStockInventory\Http\Controllers\StockReportController', 'stockSellReturnReport'])->name('ssi.report.stock_sell_return');
    Route::get('/stock-reports/purchaser-return', ['\Modules\SmartStockInventory\Http\Controllers\StockReportController', 'stockPurchaserReturnReport'])->name('ssi.report.stock_purchaser_return');

    Route::get('/hr-sell-list', ['\Modules\SmartStockInventory\Http\Controllers\HrSellListReportController', 'index'])->name('ssi.report.hr_sell_list');
    Route::get('/hr-sell-list/detail/{report_id}', ['\Modules\SmartStockInventory\Http\Controllers\HrSellListReportController', 'getDetail'])->name('ssi.report.hr_sell_list_detail');
    Route::get('/hr-sell-list/photo/{photo_id}', ['\Modules\SmartStockInventory\Http\Controllers\HrSellListReportController', 'getPhoto'])->name('ssi.report.hr_sell_list_photo');
    Route::get('/hr-sell-list/service-types', ['\Modules\SmartStockInventory\Http\Controllers\HrSellListReportController', 'getServiceTypes'])->name('ssi.report.hr_sell_list_service_types');

    Route::get('/settings', ['\Modules\SmartStockInventory\Http\Controllers\SettingsController', 'index'])->name('ssi.settings.index');
    Route::post('/settings', ['\Modules\SmartStockInventory\Http\Controllers\SettingsController', 'update'])->name('ssi.settings.update');
    Route::post('/settings/test-telegram', ['\Modules\SmartStockInventory\Http\Controllers\SettingsController', 'testTelegram'])->name('ssi.settings.test_telegram');
    Route::post('/settings/reset-default', ['\Modules\SmartStockInventory\Http\Controllers\SettingsController', 'resetDefault'])->name('ssi.settings.reset_default');
    Route::get('/settings/export', ['\Modules\SmartStockInventory\Http\Controllers\SettingsController', 'export'])->name('ssi.settings.export');
});
