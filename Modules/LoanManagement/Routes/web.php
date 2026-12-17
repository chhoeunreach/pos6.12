<?php

use Illuminate\Support\Facades\Route;
use Modules\LoanManagement\Http\Controllers\AdminCustomerTrackingController;
use Modules\LoanManagement\Http\Controllers\CambodiaAddressController;
use Modules\LoanManagement\Http\Controllers\ChatFolderController;
use Modules\LoanManagement\Http\Controllers\DashboardController;
use Modules\LoanManagement\Http\Controllers\LoanActivityLogController;
use Modules\LoanManagement\Http\Controllers\LoanChatController;
use Modules\LoanManagement\Http\Controllers\LoanCollectionController;
use Modules\LoanManagement\Http\Controllers\LoanCreateController;
use Modules\LoanManagement\Http\Controllers\LoanCustomerController;
use Modules\LoanManagement\Http\Controllers\LoanDashboardController;
use Modules\LoanManagement\Http\Controllers\LoanFromSellController;
use Modules\LoanManagement\Http\Controllers\LoanImportExportController;
use Modules\LoanManagement\Http\Controllers\LoanInstallmentListController;
use Modules\LoanManagement\Http\Controllers\LoanLocationController;
use Modules\LoanManagement\Http\Controllers\LoanCustomerReportController;
use Modules\LoanManagement\Http\Controllers\LoanTelegramReportController;
use Modules\LoanManagement\Http\Controllers\LoanPaymentController;
use Modules\LoanManagement\Http\Controllers\LoanProductController;
use Modules\LoanManagement\Http\Controllers\LoanRoleController;
use Modules\LoanManagement\Http\Controllers\LoanUserController;
use Modules\LoanManagement\Http\Controllers\MobileControlController;
use Modules\LoanManagement\Http\Controllers\PublicAppController;
use Modules\LoanManagement\Http\Controllers\SettingsController;
use Modules\LoanManagement\Http\Controllers\SystemHealthController;

Route::middleware(['web'])
    ->get('/loan-management/settings/business/login-background', [SettingsController::class, 'businessLoginBackground'])
    ->name('loan-management.settings.business.login-background');

Route::middleware(['web'])
    ->get('/loan-management/settings/business/public-logo', [SettingsController::class, 'businessPublicLogo'])
    ->name('loan-management.settings.business.public-logo');

Route::middleware(['web'])->group(function () {
    Route::get('/', [PublicAppController::class, 'home'])->name('loan-management.public.home');
    Route::get('/register', [PublicAppController::class, 'register'])->name('loan-management.public.register');
    Route::post('/register', [PublicAppController::class, 'storeRegistration'])->middleware('throttle:6,1')->name('loan-management.public.register.store');
    Route::get('/customer/login', [PublicAppController::class, 'customerLogin'])->name('loan-management.public.customer-login');
    Route::get('/loan-management/customer/login', fn () => redirect()->route('loan-management.public.customer-login'));
    Route::post('/customer/login', [PublicAppController::class, 'customerLoginStore'])->middleware('throttle:6,1')->name('loan-management.public.customer-login.store');
    Route::match(['get', 'post'], '/customer/logout', [PublicAppController::class, 'customerLogout'])->name('loan-management.public.customer-logout');
    Route::match(['get', 'post'], '/logout', [\App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');

    Route::get('/customer/dashboard', [PublicAppController::class, 'customerDashboard'])->name('loan-management.public.customer-dashboard');
    Route::post('/customer/profile-photo', [PublicAppController::class, 'updateProfilePhoto'])->name('loan-management.public.customer-profile-photo');
    Route::get('/customer/loan-request', [PublicAppController::class, 'customerLoanRequest'])->name('loan-management.public.customer-loan-request');
    Route::post('/customer/loan-request', [PublicAppController::class, 'storeCustomerLoanRequest'])->name('loan-management.public.customer-loan-request.store');
    Route::post('/customer/loan-request/{id}/cancel', [PublicAppController::class, 'cancelCustomerLoanRequest'])->name('loan-management.public.customer-loan-request.cancel');
});

Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'loan.user.sync', 'loan.activity'])
    ->prefix('loan-management')
    ->group(function () {
        require __DIR__.'/features.php';
        Route::middleware('loan.permission:loan_management.dashboard.view|loan_management.view')->group(function () {
            Route::get('/', fn () => redirect()->route('loan-management.dashboard'))->name('loan-management.dashboard.home');
            Route::get('/dashboard', [LoanDashboardController::class, 'index'])->name('loan-management.dashboard');
            Route::get('/dashboard/main', [LoanDashboardController::class, 'index'])->name('loan-management.dashboard.index');
            Route::get('/dashboard/data', [LoanDashboardController::class, 'data'])->name('loan-management.dashboard.data');
            Route::get('/dashboard/quick-search', [LoanDashboardController::class, 'quickSearch'])->name('loan-management.dashboard.quick-search');
            Route::get('/dashboard/collector-detail', [LoanDashboardController::class, 'collectorDetail'])->name('loan-management.dashboard.collector-detail');
        });
        Route::match(['get', 'post'], '/language', [SettingsController::class, 'switchLanguage'])->middleware('loan.permission:loan_management.view|loan_management.settings.view|loan_management.setting')->name('loan-management.language.switch');

        Route::middleware('loan.permission:loan_management.admin_loan.view|loan_management.view')->group(function () {
            Route::get('/admin-loan', [DashboardController::class, 'adminLoan'])->name('loan-management.admin-loan');
            Route::get('/admin-loan/export', [DashboardController::class, 'adminLoanExport'])->name('loan-management.admin-loan.export');
            Route::get('/admin-loan/details', [DashboardController::class, 'adminLoanDetails'])->name('loan-management.admin-loan.details');
        });
        Route::post('/admin-loan/details/{loan}/update', [DashboardController::class, 'adminLoanInlineUpdate'])
            ->where(['loan' => '[0-9]+'])
            ->middleware('loan.permission:loan_management.admin_loan.edit|loan_management.edit')
            ->name('loan-management.admin-loan.details.update');

        Route::middleware('loan.permission:loan_management.collection.view|loan_management.view')->group(function () {
            Route::get('/operations/{page}', [LoanCollectionController::class, 'index'])->whereIn('page', ['new-loans', 'active-loans', 'due-today', 'today-collection', 'partial-payments', 'closed-accounts'])->name('loan-management.operations.page');
            Route::get('/collection/{page}', [LoanCollectionController::class, 'index'])->whereIn('page', ['overdue-accounts', 'promise-to-pay', 'broken-promise', 'field-visit-required', 'skip-customers', 'delinquent-accounts', 'recovery-management', 'debt-collection'])->name('loan-management.collection.page');
            Route::get('/risk/{page}', [LoanCollectionController::class, 'index'])->whereIn('page', ['high-risk-customers', 'fraud-risk', 'legal-cases', 'blacklisted-customers', 'repossessions'])->name('loan-management.risk.page');
            Route::get('/communication/{page}', [LoanCollectionController::class, 'index'])->whereIn('page', ['voice-calls', 'notifications', 'sms-telegram-logs'])->name('loan-management.communication.page');
            Route::get('/customers-workflow/{page}', [LoanCollectionController::class, 'index'])->whereIn('page', ['contact-history'])->name('loan-management.customer-workflow.page');
            Route::get('/collection-reports', [LoanCollectionController::class, 'reports'])->name('loan-management.collection.reports');
            Route::get('/collection-reports/{report}', [LoanCollectionController::class, 'report'])->name('loan-management.collection.report');
            Route::get('/collection/loans/{loan}/action', [LoanCollectionController::class, 'actionModal'])->whereNumber('loan')->name('loan-management.collection.action.modal');
            Route::post('/collection/loans/{loan}/action', [LoanCollectionController::class, 'storeAction'])->whereNumber('loan')->name('loan-management.collection.action.store');
        });

        Route::middleware('loan.permission:loan_management.loans.create|loan_management.create')->group(function () {
            Route::get('/loans/create-from-sell', fn () => redirect()->route('loan-management.loans.create'))->name('loan-management.loans.create-from-sell');
            Route::get('/loans/search-sales', [LoanFromSellController::class, 'searchSales'])->name('loan-management.loans.search-sales');
            Route::get('/loans/search-sells', [LoanFromSellController::class, 'search'])->name('loan-management.loans.search-sells');
            Route::get('/loans/sales/{transaction_id}/clone-data', [LoanFromSellController::class, 'cloneData'])->name('loan-management.loans.sales.clone-data');
            Route::get('/loans/sell/{transaction_id}/clone', [LoanFromSellController::class, 'clone'])->name('loan-management.loans.clone-sell');
            Route::get('/loans/sell/{transaction_id}/check-duplicate', [LoanFromSellController::class, 'checkDuplicateLoan'])->name('loan-management.loans.check-duplicate');
            Route::post('/loans/preview-schedule', [LoanFromSellController::class, 'previewSchedule'])->name('loan-management.loans.preview-schedule');
            Route::post('/loans/store-from-sell', fn () => abort(404))->name('loan-management.loans.store-from-sell');

            Route::get('/loans/create', [LoanCreateController::class, 'index'])->name('loan-management.loans.create');
            Route::get('/loans/create-standalone-modal', [LoanCreateController::class, 'modal'])->name('loan-management.loans.create-standalone-modal');
            Route::get('/loans/ajax/search-loan-customers', [LoanCreateController::class, 'searchCustomers'])->name('loan-management.loans.ajax.search-customers');
            Route::get('/loans/ajax/check-customer-duplicate', [LoanCreateController::class, 'checkCustomerDuplicate'])->name('loan-management.loans.ajax.check-customer-duplicate');
            Route::get('/loans/ajax/product-by-serial', [LoanCreateController::class, 'lookupProductBySerial'])->name('loan-management.loans.ajax.product-by-serial');
            Route::post('/loans/ajax/scan-id-card', [LoanCreateController::class, 'scanIdCard'])->name('loan-management.loans.ajax.scan-id-card');
            Route::post('/loans/ajax/scan-product-photo', [LoanCreateController::class, 'scanProductPhoto'])->name('loan-management.loans.ajax.scan-product-photo');
            Route::post('/loans/preview-standalone-schedule', [LoanCreateController::class, 'previewSchedule'])->name('loan-management.loans.preview-standalone-schedule');
            Route::post('/loans/store-standalone', [LoanCreateController::class, 'store'])->name('loan-management.loans.store-standalone');
            Route::get('/loans/calculator', [LoanCreateController::class, 'calculator'])->name('loan-management.loans.calculator');
            Route::get('/loans/calculator/print', [LoanCreateController::class, 'calculatorPrint'])->name('loan-management.loans.calculator.print');
        });

        Route::middleware('loan.permission:loan_management.loans.create|loan_management.loans.edit|loan_management.create|loan_management.edit')->group(function () {
            Route::get('/cambodia-address/sync', [CambodiaAddressController::class, 'sync'])->name('loan-management.cambodia-address.sync');
            Route::get('/cambodia-address/provinces', [CambodiaAddressController::class, 'provinces'])->name('loan-management.cambodia-address.provinces');
            Route::get('/cambodia-address/districts', [CambodiaAddressController::class, 'districts'])->name('loan-management.cambodia-address.districts');
            Route::get('/cambodia-address/communes', [CambodiaAddressController::class, 'communes'])->name('loan-management.cambodia-address.communes');
            Route::get('/cambodia-address/villages', [CambodiaAddressController::class, 'villages'])->name('loan-management.cambodia-address.villages');
        });

        Route::middleware('loan.permission:loan_management.loans.view|loan_management.view')->group(function () {
            Route::get('/loans', [LoanInstallmentListController::class, 'index'])->name('loan-management.loans');
            Route::get('/loans/list', [LoanInstallmentListController::class, 'index'])->name('loan-management.loans.index');
            Route::get('/loans/list-data', [LoanInstallmentListController::class, 'data'])->name('loan-management.loans.list-data');
            Route::get('/loans/export-excel', [LoanInstallmentListController::class, 'exportExcel'])->name('loan-management.loans.export-excel');
            Route::get('/loans/{loan}/view', [LoanInstallmentListController::class, 'show'])->name('loan-management.loans.view');
            Route::get('/loans/{loan}/sections/show', [LoanInstallmentListController::class, 'showSections'])->name('loan-management.loans.sections.show');
            Route::get('/loans/{loan}/print-modal', [LoanInstallmentListController::class, 'printModal'])->name('loan-management.loans.print-modal');
            Route::get('/loans/{loan}/print', [LoanInstallmentListController::class, 'print'])->name('loan-management.loans.print');
            Route::get('/loans/{loan}/payment/copy-info', [LoanInstallmentListController::class, 'paymentCopyInfo'])->name('loan-management.loans.payment.copy-info');
        });
        Route::middleware('loan.permission:loan_management.loans.edit|loan_management.edit')->group(function () {
            Route::get('/loans/{loan}/edit', [LoanInstallmentListController::class, 'edit'])->name('loan-management.loans.edit');
            Route::get('/loans/{loan}/sections/edit', [LoanInstallmentListController::class, 'editSections'])->name('loan-management.loans.sections.edit');
            Route::put('/loans/{loan}', [LoanInstallmentListController::class, 'update'])->name('loan-management.loans.update');
            Route::post('/loans/{loan}/schedules/update-all', [LoanInstallmentListController::class, 'updateSchedulesFromEdit'])->name('loan-management.loans.schedules.update-all');
            Route::post('/loans/{loan}/schedules/refresh', [LoanInstallmentListController::class, 'refreshSchedules'])->name('loan-management.loans.schedules.refresh');
            Route::get('/loans/{loan}/schedules/reallocate', [\Modules\LoanManagement\Http\Controllers\LoanPaymentReallocationController::class, 'preview'])->where('loan', '[0-9]+')->name('loan-management.loans.schedules.reallocate');
            Route::post('/loans/{loan}/schedules/reallocate', [\Modules\LoanManagement\Http\Controllers\LoanPaymentReallocationController::class, 'apply'])->where('loan', '[0-9]+')->name('loan-management.loans.schedules.reallocate.apply');
            Route::get('/loans/{loan}/schedules/{schedule}/edit', [LoanInstallmentListController::class, 'editSchedule'])->where(['loan' => '[0-9]+', 'schedule' => '[0-9]+'])->name('loan-management.loans.schedules.edit');
            Route::post('/loans/{loan}/schedules/{schedule}', [LoanInstallmentListController::class, 'updateSchedule'])->where(['loan' => '[0-9]+', 'schedule' => '[0-9]+'])->name('loan-management.loans.schedules.update');
            Route::get('/loans/{loan}/items/create', [LoanInstallmentListController::class, 'createItem'])->name('loan-management.loans.items.create');
            Route::post('/loans/{loan}/items', [LoanInstallmentListController::class, 'storeItem'])->name('loan-management.loans.items.store');
            Route::get('/loans/{loan}/items/{item}/edit', [LoanInstallmentListController::class, 'editItem'])->name('loan-management.loans.items.edit');
            Route::post('/loans/{loan}/items/{item}', [LoanInstallmentListController::class, 'updateItem'])->name('loan-management.loans.items.update');
            Route::get('/loans/{loan}/workflow/edit', [LoanInstallmentListController::class, 'editWorkflow'])->name('loan-management.loans.workflow.edit');
            Route::post('/loans/{loan}/workflow', [LoanInstallmentListController::class, 'updateWorkflow'])->name('loan-management.loans.workflow.update');
            Route::post('/loans/{loan}/edit/scan-id-card', [LoanCreateController::class, 'scanIdCard'])->name('loan-management.loans.edit.scan-id-card');
            Route::post('/loans/{loan}/edit/scan-product-photo', [LoanCreateController::class, 'scanProductPhoto'])->name('loan-management.loans.edit.scan-product-photo');
            Route::get('/loans/{loan}/edit/cambodia-address/provinces', [CambodiaAddressController::class, 'provinces'])->name('loan-management.loans.edit.cambodia-address.provinces');
            Route::get('/loans/{loan}/edit/cambodia-address/districts', [CambodiaAddressController::class, 'districts'])->name('loan-management.loans.edit.cambodia-address.districts');
            Route::get('/loans/{loan}/edit/cambodia-address/communes', [CambodiaAddressController::class, 'communes'])->name('loan-management.loans.edit.cambodia-address.communes');
            Route::get('/loans/{loan}/edit/cambodia-address/villages', [CambodiaAddressController::class, 'villages'])->name('loan-management.loans.edit.cambodia-address.villages');
        });
        Route::delete('/loans/{loan}', [LoanInstallmentListController::class, 'destroy'])->middleware('loan.permission:loan_management.loans.delete|loan_management.delete')->name('loan-management.loans.destroy');
        Route::post('/loans/bulk-status', [LoanInstallmentListController::class, 'bulkChangeStatus'])->middleware('loan.permission:loan_management.loans.approve|loan_management.approve')->name('loan-management.loans.bulk-status');
        Route::post('/loans/{loan}/status', [LoanInstallmentListController::class, 'changeStatus'])->middleware('loan.permission:loan_management.loans.approve|loan_management.approve')->name('loan-management.loans.status');
        Route::get('/loans/{loan}/convert-to-pos', [LoanInstallmentListController::class, 'convertToPos'])->middleware('loan.permission:loan_management.sell_convert|loan_management.edit')->name('loan-management.loans.convert-to-pos');
        Route::middleware('loan.permission:loan_management.payments.create|loan_management.payment|loan_management.view')->group(function () {
            Route::get('/loans/{loan}/payment/create', [LoanInstallmentListController::class, 'createPayment'])->name('loan-management.loans.payment.create');
            Route::get('/loans/{loan}/payment/quick-pay', [LoanInstallmentListController::class, 'mobileQuickPay'])->name('loan-management.loans.payment.quick-pay');
            Route::post('/loans/{loan}/payment', [LoanInstallmentListController::class, 'storePayment'])->name('loan-management.loans.payment.store');
            Route::get('/loans/{loan}/payments/collection-modal', [LoanPaymentController::class, 'collectionModal'])->name('loan-management.loans.payments.collection-modal');
        });
        Route::delete('/loans/{loan}/schedules/{schedule}', [LoanInstallmentListController::class, 'destroySchedule'])->where(['loan' => '[0-9]+', 'schedule' => '[0-9]+'])->middleware('loan.permission:loan_management.loans.edit|loan_management.delete')->name('loan-management.loans.schedules.destroy');
        Route::delete('/loans/{loan}/items/{item}', [LoanInstallmentListController::class, 'destroyItem'])->middleware('loan.permission:loan_management.loans.edit|loan_management.delete')->name('loan-management.loans.items.destroy');

        Route::middleware('loan.permission:loan_management.customers.view|loan_management.view')->group(function () {
            Route::get('/customers', [LoanCustomerController::class, 'index'])->name('loan-management.customers');
            Route::get('/customers/index', [LoanCustomerController::class, 'index'])->name('loan-management.customers.index');
            Route::get('/customers/search-main-contacts', [LoanCustomerController::class, 'searchMainContacts'])->name('loan-management.customers.search-main-contacts');
            Route::get('/customers/{customer}/ledger', [LoanCustomerController::class, 'ledger'])->whereNumber('customer')->middleware('loan.permission:loan_management.loans.view|loan_management.payments.view|loan_management.payment|loan_management.view')->name('loan-management.customers.ledger');
            Route::get('/customers/{customer}', [LoanCustomerController::class, 'show'])->whereNumber('customer')->name('loan-management.customers.show');
        });
        Route::middleware('loan.permission:loan_management.customers.create|loan_management.create')->group(function () {
            Route::get('/customers/create', [LoanCustomerController::class, 'create'])->name('loan-management.customers.create');
            Route::post('/customers', [LoanCustomerController::class, 'store'])->name('loan-management.customers.store');
            Route::get('/customers/clone-from-pos', [LoanCustomerController::class, 'cloneFromUltimatePos'])->name('loan-management.customers.clone-from-pos');
            Route::post('/customers/clone-from-pos', [LoanCustomerController::class, 'cloneFromUltimatePosStore'])->name('loan-management.customers.clone-from-pos.store');
        });
        Route::middleware('loan.permission:loan_management.customers.edit|loan_management.edit')->group(function () {
            Route::get('/customers/{customer}/edit', [LoanCustomerController::class, 'edit'])->name('loan-management.customers.edit');
            Route::put('/customers/{customer}', [LoanCustomerController::class, 'update'])->name('loan-management.customers.update');
            Route::post('/customers/{customer}/login/enable', [LoanCustomerController::class, 'enableLogin'])->name('loan-management.customers.login.enable');
            Route::post('/customers/{customer}/login/disable', [LoanCustomerController::class, 'disableLogin'])->name('loan-management.customers.login.disable');
            Route::post('/customers/{customer}/reset-password', [LoanCustomerController::class, 'resetPassword'])->name('loan-management.customers.reset-password');
            Route::post('/customers/{customer}/sync-main-contact', [LoanCustomerController::class, 'syncFromUltimatePos'])->name('loan-management.customers.sync-main-contact');
        });
        Route::delete('/customers/{customer}', [LoanCustomerController::class, 'destroy'])->middleware('loan.permission:loan_management.customers.delete|loan_management.delete')->name('loan-management.customers.destroy');
        Route::post('/customers/{customer}/blacklist', [LoanCustomerController::class, 'blacklist'])->middleware('loan.permission:loan_management.blacklist.view|loan_management.edit')->name('loan-management.customers.blacklist');
        Route::post('/customers/{customer}/gps/enable', [LoanCustomerController::class, 'enableGpsTracking'])->middleware('loan.permission:loan_management.customer_gps.manage')->name('loan-management.customers.gps.enable');
        Route::post('/customers/{customer}/gps/disable', [LoanCustomerController::class, 'disableGpsTracking'])->middleware('loan.permission:loan_management.customer_gps.manage')->name('loan-management.customers.gps.disable');

        Route::middleware('loan.permission:loan_management.products.view|loan_management.view')->group(function () {
            Route::get('/products', [LoanProductController::class, 'index'])->name('loan-management.products');
            Route::get('/products/index', [LoanProductController::class, 'index'])->name('loan-management.products.index');
            Route::get('/products/export-csv', [LoanProductController::class, 'exportCsv'])->name('loan-management.products.export-csv');
            Route::get('/products/ajax-search', [LoanProductController::class, 'ajaxSearch'])->name('loan-management.products.ajax-search');
            Route::get('/products/{product}', [LoanProductController::class, 'show'])->whereNumber('product')->name('loan-management.products.show');
            Route::get('/products/{product}/calculator-data', [LoanProductController::class, 'calculatorData'])->whereNumber('product')->name('loan-management.products.calculator-data');
        });
        Route::middleware('loan.permission:loan_management.products.create|loan_management.create')->group(function () {
            Route::get('/products/create', [LoanProductController::class, 'create'])->name('loan-management.products.create');
            Route::post('/products', [LoanProductController::class, 'store'])->name('loan-management.products.store');
        });
        Route::middleware('loan.permission:loan_management.products.edit|loan_management.edit')->group(function () {
            Route::get('/products/{product}/edit', [LoanProductController::class, 'edit'])->name('loan-management.products.edit');
            Route::put('/products/{product}', [LoanProductController::class, 'update'])->name('loan-management.products.update');
            Route::post('/products/bulk-action', [LoanProductController::class, 'bulkAction'])->name('loan-management.products.bulk-action');
            Route::post('/products/{product}/stock-adjust', [LoanProductController::class, 'quickStockAdjust'])->name('loan-management.products.stock-adjust');
        });
        Route::delete('/products/{product}', [LoanProductController::class, 'destroy'])->middleware('loan.permission:loan_management.products.delete|loan_management.delete')->name('loan-management.products.destroy');

        Route::middleware('loan.permission:loan_management.customer_gps.manage|loan_management.gps.view')->group(function () {
            Route::get('/customer-tracking', [AdminCustomerTrackingController::class, 'index'])->name('loan-management.customer-tracking');
            Route::get('/customer-tracking/data', [AdminCustomerTrackingController::class, 'data'])->name('loan-management.customer-tracking.data');
            Route::get('/customer-tracking/{customerId}/history', [AdminCustomerTrackingController::class, 'history'])->name('loan-management.customer-tracking.history');
            Route::post('/customer-tracking/{customerId}/toggle', [AdminCustomerTrackingController::class, 'toggle'])->name('loan-management.customer-tracking.toggle');
        });

        Route::middleware('loan.permission:loan_management.payments.view|loan_management.payment|loan_management.view')->group(function () {
            Route::get('/payments', [LoanPaymentController::class, 'index'])->name('loan-management.payments');
            Route::get('/payments/index', [LoanPaymentController::class, 'index'])->name('loan-management.payments.index');
            Route::get('/payments/{payment}', [LoanPaymentController::class, 'show'])->whereNumber('payment')->name('loan-management.payments.show');
        });
        Route::middleware('loan.permission:loan_management.payment|loan_management.edit')->group(function () {
            Route::get('/payments/{payment}/edit', [LoanPaymentController::class, 'edit'])->name('loan-management.payments.edit');
            Route::put('/payments/{payment}', [LoanPaymentController::class, 'update'])->name('loan-management.payments.update');
        });
        Route::delete('/payments/{payment}', [LoanPaymentController::class, 'destroy'])->middleware('loan.permission:loan_management.payment|loan_management.delete')->name('loan-management.payments.destroy');

        Route::middleware('loan.permission:loan_management.chat.view')->group(function () {
            Route::get('/live-chat', [LoanChatController::class, 'webInbox'])->name('loan-management.live-chat');
            Route::get('/live-chat/{thread}', [LoanChatController::class, 'webDetail'])->whereNumber('thread')->name('loan-management.live-chat.detail');
            Route::get('/chat-files/{file}', [LoanChatController::class, 'serveFile'])->whereNumber('file')->name('loan-management.chat-files.show');
            Route::get('/chat', [LoanChatController::class, 'webInbox'])->name('loan-management.chat.index');
            Route::get('/chat/{thread}', [LoanChatController::class, 'webDetail'])->whereNumber('thread')->name('loan-management.chat.detail');
        });
        Route::delete('/chat/{thread}', [LoanChatController::class, 'destroy'])->middleware('loan.permission:loan_management.chat.delete')->name('loan-management.chat.destroy');
        Route::get('/chat-api/chats', [LoanChatController::class, 'index'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.index');
        Route::post('/chat-api/chats', [LoanChatController::class, 'store'])->middleware('loan.permission:loan_management.chat.reply|loan_management.chat.view')->name('loan-management.chat-api.store');
        Route::get('/chat-api/chats/{thread}', [LoanChatController::class, 'show'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.show');
        Route::post('/chat-api/chats/{thread}/messages', [LoanChatController::class, 'sendMessage'])->middleware('loan.permission:loan_management.chat.reply|loan_management.chat.view')->name('loan-management.chat-api.messages');
        Route::post('/chat-api/chats/{thread}/read', [LoanChatController::class, 'read'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.read');
        Route::post('/chat-api/chats/{thread}/unread', [LoanChatController::class, 'unread'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.unread');
        Route::post('/chat-api/chats/{thread}/assign', [LoanChatController::class, 'assign'])->middleware('loan.permission:loan_management.chat.assign')->name('loan-management.chat-api.assign');
        Route::post('/chat-api/chats/{thread}/transfer', [LoanChatController::class, 'transfer'])->middleware('loan.permission:loan_management.chat.transfer|loan_management.chat.assign')->name('loan-management.chat-api.transfer');
        Route::post('/chat-api/chats/{thread}/typing', [LoanChatController::class, 'typing'])->middleware('loan.permission:loan_management.chat.reply')->name('loan-management.chat-api.typing');
        Route::post('/chat-api/chats/{thread}/close', [LoanChatController::class, 'close'])->middleware('loan.permission:loan_management.chat.close')->name('loan-management.chat-api.close');
        Route::post('/chat-api/chats/{thread}/reopen', [LoanChatController::class, 'reopen'])->middleware('loan.permission:loan_management.chat.close')->name('loan-management.chat-api.reopen');
        Route::post('/chat-api/chats/{thread}/pin', [LoanChatController::class, 'pin'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.pin');
        Route::post('/chat-api/chats/{thread}/mute', [LoanChatController::class, 'mute'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.mute');
        Route::get('/chat-api/folders', [ChatFolderController::class, 'index'])->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.folders.index');
        Route::post('/chat-api/folders', [ChatFolderController::class, 'store'])->middleware('loan.permission:loan_management.chat.reply|loan_management.chat.view')->name('loan-management.chat-api.folders.store');
        Route::put('/chat-api/folders/{id}', [ChatFolderController::class, 'update'])->middleware('loan.permission:loan_management.chat.reply|loan_management.chat.view')->name('loan-management.chat-api.folders.update');
        Route::delete('/chat-api/folders/{id}', [ChatFolderController::class, 'destroy'])->middleware('loan.permission:loan_management.chat.reply|loan_management.chat.view')->name('loan-management.chat-api.folders.destroy');
        Route::get('/chat-api/customers/{customer}/folders', [ChatFolderController::class, 'customerFolders'])->whereNumber('customer')->middleware('loan.permission:loan_management.chat.view')->name('loan-management.chat-api.folders.customer');
        Route::post('/chat-api/customers/{customer}/folders', [ChatFolderController::class, 'updateCustomerFolders'])->whereNumber('customer')->middleware('loan.permission:loan_management.chat.reply|loan_management.chat.view')->name('loan-management.chat-api.folders.customer.update');
        Route::middleware('loan.permission:loan_management.settings.view|loan_management.setting|loan_management.view')->group(function () {
            Route::get('/locations', [LoanLocationController::class, 'index'])->name('loan-management.locations.index');
            Route::get('/locations/asset-gallery', [LoanLocationController::class, 'assetGalleryModal'])->name('loan-management.locations.asset-gallery');
            Route::get('/locations/export', [LoanLocationController::class, 'export'])->name('loan-management.locations.export');
            Route::get('/locations/template', [LoanLocationController::class, 'template'])->name('loan-management.locations.template');
        });
        Route::middleware('loan.permission:loan_management.setting')->group(function () {
            Route::post('/locations/import', [LoanLocationController::class, 'import'])->name('loan-management.locations.import');
            Route::post('/locations/sync-pos', [LoanLocationController::class, 'syncFromPos'])->name('loan-management.locations.sync-pos');
            Route::post('/locations', [LoanLocationController::class, 'store'])->name('loan-management.locations.store');
            Route::put('/locations/{location}', [LoanLocationController::class, 'updateDetails'])->name('loan-management.locations.update');
            Route::delete('/locations/{location}', [LoanLocationController::class, 'destroy'])->name('loan-management.locations.destroy');
            Route::post('/locations/{location}/assets', [LoanLocationController::class, 'update'])->name('loan-management.locations.assets.update');
            Route::post('/locations/{location}/telegram-test', [LoanLocationController::class, 'testTelegram'])->whereNumber('location')->name('loan-management.locations.telegram-test');
        });
        // The URL must not end in .jpg/.png: many web servers (nginx/Apache static rules)
        // answer such URLs themselves with 404 and never reach Laravel.
        Route::get('/location-assets/{location}/{filename}/view', [LoanLocationController::class, 'asset'])->whereNumber('location')->name('loan-management.locations.assets.show');
        Route::get('/location-assets/{location}/{filename}', [LoanLocationController::class, 'asset'])->whereNumber('location')->name('loan-management.locations.assets.legacy');

        Route::middleware('loan.permission:loan_management.settings.view|loan_management.setting|loan_management.view')->group(function () {
            Route::get('/settings', fn () => redirect()->route('loan-management.settings.business'))->name('loan-management.settings');
            Route::get('/settings/business', [SettingsController::class, 'business'])->name('loan-management.settings.business');
            Route::get('/settings/business/logo', [SettingsController::class, 'businessLogo'])->name('loan-management.settings.business.logo');
            Route::get('/settings/cms', [SettingsController::class, 'cms'])->name('loan-management.settings.cms');
            Route::get('/settings/payment-methods', [SettingsController::class, 'paymentMethods'])->name('loan-management.settings.payment-methods');
        });
        Route::middleware('loan.permission:loan_management.setting')->group(function () {
            Route::post('/settings/telegram/test', [SettingsController::class, 'testTelegram'])->middleware('throttle:10,1')->name('loan-management.settings.telegram.test');
            Route::post('/settings/business', [SettingsController::class, 'updateBusiness'])->name('loan-management.settings.business.update');
            Route::post('/settings/cms', [SettingsController::class, 'updateCms'])->name('loan-management.settings.cms.update');
            Route::post('/settings/invoice-prefix', fn () => redirect()->route('loan-management.locations.index'))->name('loan-management.settings.invoice-prefix');
            Route::post('/settings/payment-methods', [SettingsController::class, 'updatePaymentMethods'])->name('loan-management.settings.payment-methods.update');
            Route::post('/settings/currencies', fn () => redirect()->route('loan-management.settings.payment-methods'))->name('loan-management.settings.currencies.update');
        });

        Route::middleware('loan.permission:loan_management.setting')->group(function () {
            Route::get('/system-status', [SystemHealthController::class, 'status'])->name('loan-management.system.status');
            Route::get('/system-status/data', [SystemHealthController::class, 'data'])->name('loan-management.system.status.data');
            Route::get('/system-check', [SystemHealthController::class, 'status'])->name('loan-management.system.check');

            Route::get('/mobile-control', [MobileControlController::class, 'index'])->name('loan-management.mobile-control.index');
            Route::post('/mobile-control/version', [MobileControlController::class, 'updateVersionSettings'])->name('loan-management.mobile-control.version.update');
            Route::post('/mobile-control/alert', [MobileControlController::class, 'sendAlert'])->name('loan-management.mobile-control.alert.send');
            Route::post('/mobile-control/chat', [MobileControlController::class, 'sendLiveChat'])->name('loan-management.mobile-control.chat.send');
            Route::post('/mobile-control/devices/{session}/approve', [MobileControlController::class, 'approveDevice'])->whereNumber('session')->name('loan-management.mobile-control.device.approve');
            Route::post('/mobile-control/devices/{session}/reject', [MobileControlController::class, 'rejectDevice'])->whereNumber('session')->name('loan-management.mobile-control.device.reject');
            Route::post('/mobile-control/devices/{session}/terminate', [MobileControlController::class, 'terminateDevice'])->whereNumber('session')->name('loan-management.mobile-control.device.terminate');
        });

        Route::get('/activity-logs', [LoanActivityLogController::class, 'index'])->middleware('loan.permission:loan_management.setting|loan_management.view')->name('loan-management.activity-logs.index');

        Route::middleware('loan.permission:user.view|user.create')->group(function () {
            Route::get('/users/export', [LoanUserController::class, 'export'])->name('loan-management.users.export');
            Route::get('/users/import-template', [LoanUserController::class, 'downloadTemplate'])->name('loan-management.users.import-template');
            Route::get('/users', [LoanUserController::class, 'index'])->name('loan-management.users.index');
            Route::get('/users/{user}', [LoanUserController::class, 'show'])->where(['user' => '[0-9]+'])->name('loan-management.users.show');
        });
        Route::middleware('loan.permission:user.create')->group(function () {
            Route::post('/users/import', [LoanUserController::class, 'import'])->name('loan-management.users.import');
            Route::get('/users/create', [LoanUserController::class, 'create'])->name('loan-management.users.create');
            Route::post('/users', [LoanUserController::class, 'store'])->name('loan-management.users.store');
        });
        Route::middleware('loan.permission:user.update')->group(function () {
            Route::get('/users/{user}/edit', [LoanUserController::class, 'edit'])->where(['user' => '[0-9]+'])->name('loan-management.users.edit');
            Route::put('/users/{user}', [LoanUserController::class, 'update'])->where(['user' => '[0-9]+'])->name('loan-management.users.update');
            Route::post('/users/{user}/toggle-status', [LoanUserController::class, 'toggleStatus'])->where(['user' => '[0-9]+'])->name('loan-management.users.toggle-status');
            Route::post('/users/{user}/reset-password', [LoanUserController::class, 'resetPassword'])->where(['user' => '[0-9]+'])->name('loan-management.users.reset-password');
        });
        Route::delete('/users/{user}', [LoanUserController::class, 'destroy'])->where(['user' => '[0-9]+'])->middleware('loan.permission:user.delete')->name('loan-management.users.destroy');

        Route::middleware('loan.permission:roles.view|roles.create')->group(function () {
            Route::get('/roles/export', [LoanRoleController::class, 'export'])->name('loan-management.roles.export');
            Route::get('/roles/import-template', [LoanRoleController::class, 'downloadTemplate'])->name('loan-management.roles.import-template');
            Route::get('/roles', [LoanRoleController::class, 'index'])->name('loan-management.roles.index');
        });
        Route::middleware('loan.permission:roles.create')->group(function () {
            Route::post('/roles/import', [LoanRoleController::class, 'import'])->name('loan-management.roles.import');
            Route::get('/roles/create', [LoanRoleController::class, 'create'])->name('loan-management.roles.create');
            Route::post('/roles', [LoanRoleController::class, 'store'])->name('loan-management.roles.store');
        });
        Route::middleware('loan.permission:roles.update')->group(function () {
            Route::get('/roles/{role}/edit', [LoanRoleController::class, 'edit'])->where(['role' => '[0-9]+'])->name('loan-management.roles.edit');
            Route::put('/roles/{role}', [LoanRoleController::class, 'update'])->where(['role' => '[0-9]+'])->name('loan-management.roles.update');
        });
        Route::delete('/roles/{role}', [LoanRoleController::class, 'destroy'])->where(['role' => '[0-9]+'])->middleware('loan.permission:roles.delete')->name('loan-management.roles.destroy');

        Route::middleware('loan.permission:loan_management.import.view|loan_management.export.view|loan_management.view')->group(function () {
            Route::get('/tools/import-export', [LoanImportExportController::class, 'index'])->name('loan-management.import.index');
            Route::get('/tools/import/{batch}/progress', [LoanImportExportController::class, 'importProgress'])->name('loan-management.import.progress');
            Route::get('/tools/import/{batch}/invalid-rows', [LoanImportExportController::class, 'invalidRows'])->name('loan-management.import.invalid-rows');
            Route::get('/tools/template/{type}', [LoanImportExportController::class, 'template'])->name('loan-management.import.template');
            Route::get('/tools/export', [LoanImportExportController::class, 'export'])->name('loan-management.export.download');
            Route::get('/tools/monthly-import-export', [LoanImportExportController::class, 'payments'])->name('loan-management.tools.monthly-import-export');
            Route::get('/tools/loan-import-export', [LoanImportExportController::class, 'loans'])->name('loan-management.tools.loan-import-export');
            Route::get('/tools/send-notification', [DashboardController::class, 'placeholder'])->defaults('page', 'Send Notification')->name('loan-management.tools.send-notification');
        });
        Route::middleware('loan.permission:loan_management.import.view')->group(function () {
            Route::post('/tools/import', [LoanImportExportController::class, 'import'])->name('loan-management.import.upload');
            Route::post('/tools/import/store', [LoanImportExportController::class, 'import'])->name('loan-management.import.store');
            Route::post('/tools/import/start', [LoanImportExportController::class, 'startImport'])->name('loan-management.import.start');
            Route::post('/tools/import/process', [LoanImportExportController::class, 'processImport'])->name('loan-management.import.process');
        });

        Route::middleware('loan.permission:loan_management.schedules.view|loan_management.view')->group(function () {
            Route::get('/schedules', [DashboardController::class, 'loanSchedules'])->name('loan-management.schedules.index');
            Route::get('/schedules/calendar', [DashboardController::class, 'installmentCalendar'])->name('loan-management.schedules.calendar');
            Route::get('/schedules/calendar-day-details', [DashboardController::class, 'installmentCalendarDayDetails'])->name('loan-management.schedules.calendar-day-details');
        });
        Route::get('/monthly-payments', [DashboardController::class, 'placeholder'])->middleware('loan.permission:loan_management.monthly_payments.view|loan_management.view')->defaults('page', 'Monthly Payments')->name('loan-management.monthly-payments.index');
        Route::get('/overdue', [DashboardController::class, 'overdue'])->middleware('loan.permission:loan_management.overdue.view|loan_management.view')->name('loan-management.overdue.index');
        Route::post('/overdue/batch-telegram', [DashboardController::class, 'sendOverdueTelegramReminders'])->middleware('loan.permission:loan_management.overdue.view|loan_management.collection.view|loan_management.view')->name('loan-management.overdue.batch-telegram');
        Route::get('/collection-visits', [DashboardController::class, 'collectionVisits'])->middleware('loan.permission:loan_management.collection_visits.view|loan_management.collection.view|loan_management.view')->name('loan-management.collection-visits.index');
        Route::get('/gps', [AdminCustomerTrackingController::class, 'index'])->middleware('loan.permission:loan_management.gps.view|loan_management.customer_gps.manage')->name('loan-management.gps.index');
        Route::get('/finance/aba-transactions', [DashboardController::class, 'placeholder'])->middleware('loan.permission:loan_management.aba.view|loan_management.view')->defaults('page', 'ABA Transactions')->name('loan-management.aba.index');
        Route::get('/aba', [DashboardController::class, 'placeholder'])->middleware('loan.permission:loan_management.aba.view|loan_management.view')->defaults('page', 'ABA Transactions')->name('loan-management.aba');
        Route::middleware('loan.permission:loan_management.reports.view|loan_management.report|loan_management.view')->group(function () {
            Route::get('/reports', [DashboardController::class, 'placeholder'])->defaults('page', 'Reports')->name('loan-management.reports');
            Route::get('/reports/index', [DashboardController::class, 'installmentReports'])->name('loan-management.reports.index');
            Route::get('/reports/dashboard', [DashboardController::class, 'dashboardReports'])->name('loan-management.reports.dashboard');
            Route::get('/reports/daily-loan-summary', [DashboardController::class, 'dailyLoanSummary'])->name('loan-management.reports.daily-loan-summary');
            Route::get('/reports/monthly-loan-summary', [DashboardController::class, 'monthlyLoanSummary'])->name('loan-management.reports.monthly-loan-summary');
            Route::get('/reports/yearly-loan-summary', [DashboardController::class, 'yearlyLoanSummary'])->name('loan-management.reports.yearly-loan-summary');
            Route::get('/reports/payment-summary-by-type', [DashboardController::class, 'paymentSummaryByType'])->name('loan-management.reports.payment-summary-by-type');
            Route::get('/reports/payments', [DashboardController::class, 'paymentSummaryByType'])->name('loan-management.reports.payments');
            Route::get('/reports/customers', [LoanCustomerReportController::class, 'index'])->name('loan-management.reports.customers');
            Route::get('/reports/customers/export', [LoanCustomerReportController::class, 'export'])->name('loan-management.reports.customers.export');
            Route::get('/reports/customers/list/{list}', [LoanCustomerReportController::class, 'customers'])
                ->where('list', 'new|repaid|active|closed|late|bad|grade_[ABCDN]')->name('loan-management.reports.customers.list');
        });
        // Telegram reports: view / manage groups and schedule / send now.
        $tgView = 'loan.permission:loan_management.telegram_reports.view|loan_management.telegram_reports.manage|loan_management.telegram_reports.send|loan_management.setting';
        $tgManage = 'loan.permission:loan_management.telegram_reports.manage|loan_management.setting';
        $tgSend = 'loan.permission:loan_management.telegram_reports.send|loan_management.telegram_reports.manage|loan_management.setting';
        Route::get('/reports/telegram', [LoanTelegramReportController::class, 'index'])->middleware($tgView)->name('loan-management.reports.telegram');
        Route::get('/reports/telegram/logs', [LoanTelegramReportController::class, 'logs'])->middleware($tgView)->name('loan-management.reports.telegram.logs');
        Route::get('/reports/telegram/preview', [LoanTelegramReportController::class, 'preview'])->middleware($tgView)->name('loan-management.reports.telegram.preview');
        Route::post('/reports/telegram/groups', [LoanTelegramReportController::class, 'storeGroup'])->middleware($tgManage)->name('loan-management.reports.telegram.groups.store');
        Route::put('/reports/telegram/groups/{id}', [LoanTelegramReportController::class, 'updateGroup'])->whereNumber('id')->middleware($tgManage)->name('loan-management.reports.telegram.groups.update');
        Route::post('/reports/telegram/groups/{id}/toggle', [LoanTelegramReportController::class, 'toggleGroup'])->whereNumber('id')->middleware($tgManage)->name('loan-management.reports.telegram.groups.toggle');
        Route::delete('/reports/telegram/groups/{id}', [LoanTelegramReportController::class, 'destroyGroup'])->whereNumber('id')->middleware($tgManage)->name('loan-management.reports.telegram.groups.destroy');
        Route::post('/reports/telegram/install', [LoanTelegramReportController::class, 'install'])->middleware($tgManage)->name('loan-management.reports.telegram.install');
        Route::post('/reports/telegram/schedules', [LoanTelegramReportController::class, 'saveSchedules'])->middleware($tgManage)->name('loan-management.reports.telegram.schedules');
        Route::post('/reports/telegram/groups/{id}/test', [LoanTelegramReportController::class, 'testGroup'])->whereNumber('id')->middleware($tgSend)->name('loan-management.reports.telegram.groups.test');
        Route::post('/reports/telegram/send', [LoanTelegramReportController::class, 'sendNow'])->middleware($tgSend)->name('loan-management.reports.telegram.send');
        Route::middleware('loan.permission:loan_management.blacklist.view|loan_management.view')->group(function () {
            Route::get('/blacklist/export-csv', [DashboardController::class, 'blacklistExportCsv'])->name('loan-management.blacklist.export-csv');
            Route::get('/blacklist/search-customers', [LoanCustomerController::class, 'blacklistSearchCustomers'])->name('loan-management.blacklist.search-customers');
            Route::get('/blacklist', [DashboardController::class, 'blacklistIndex'])->name('loan-management.blacklist.index');
        });
        Route::post('/blacklist', [LoanCustomerController::class, 'blacklistStore'])->middleware('loan.permission:loan_management.blacklist.view|loan_management.edit')->name('loan-management.blacklist.store');
    });

Route::middleware('web')->group(function () {
    Route::get('/loan-management/settings/business/public-stamp', [SettingsController::class, 'businessPublicStamp'])->name('loan-management.settings.business.public-stamp');
    Route::get('/loan-management/cms/home-image', [PublicAppController::class, 'homeImage'])->name('loan-management.public.home-image');
    Route::match(['get', 'post'], '/loan-management/public/language', [SettingsController::class, 'switchLanguage'])->name('loan-management.public.language.switch');
});

Route::middleware(['web', 'auth', 'loan.user.sync'])->prefix('loan-management/payway')->group(function () {
    Route::post('/create', [\Modules\LoanManagement\Http\Controllers\LoanAbaPaywayController::class, 'create'])->name('loan-management.payway.create');
    Route::post('/check-status', [\Modules\LoanManagement\Http\Controllers\LoanAbaPaywayController::class, 'checkStatus'])->name('loan-management.payway.check-status');
    Route::get('/{ref}', [\Modules\LoanManagement\Http\Controllers\LoanAbaPaywayController::class, 'checkout'])->name('loan-management.payway.checkout');
    Route::post('/{ref}/simulate', [\Modules\LoanManagement\Http\Controllers\LoanAbaPaywayController::class, 'simulateSuccess'])->name('loan-management.payway.simulate');
});
