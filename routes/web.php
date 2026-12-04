<?php

use App\Http\Controllers\Billing\CashDepositController;
use App\Http\Controllers\Billing\ClientPackageController;
use App\Http\Controllers\Billing\CollectionAttemptController;
use App\Http\Controllers\Billing\CollectionScheduleController;
use App\Http\Controllers\Billing\CollectorController;
use App\Http\Controllers\Billing\CollectorListController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\PaymentCancellationController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\PaymentHistoryController;
use App\Http\Controllers\BugReportController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientImportController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\CommissionPayrollController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DamageItemController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Developer\BugReportController as DeveloperBugReportController;
use App\Http\Controllers\Developer\ChangelogController;
use App\Http\Controllers\Developer\ErrorLogController;
use App\Http\Controllers\Developer\GenieAcsController;
use App\Http\Controllers\Developer\ImpersonationController;
use App\Http\Controllers\Finance\BudgetItemController;
use App\Http\Controllers\Finance\DashboardController as FinanceDashboardController;
use App\Http\Controllers\Finance\ExpenseCategoryController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\Finance\InvestmentController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Network\ClientSimulationController;
use App\Http\Controllers\Network\JointBoxController;
use App\Http\Controllers\Network\NodePhotoController;
use App\Http\Controllers\Network\OdcController;
use App\Http\Controllers\Network\OdpController;
use App\Http\Controllers\Network\OdpPortController;
use App\Http\Controllers\Network\OltController;
use App\Http\Controllers\Network\OltPonPortController;
use App\Http\Controllers\Network\PowerMeasurementController;
use App\Http\Controllers\Network\TopologyColorController;
use App\Http\Controllers\Network\TopologyController;
use App\Http\Controllers\Network\TopologyPositionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\Portal\AuthenticatedSessionController;
use App\Http\Controllers\Portal\ComplaintController as PortalComplaintController;
use App\Http\Controllers\Portal\InvoiceController as PortalInvoiceController;
use App\Http\Controllers\Portal\ProfileController as PortalProfileController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesClientController;
use App\Http\Controllers\SalesCommissionRuleController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SalesTeamController;
use App\Http\Controllers\Teknisi\ClientTechnicalController;
use App\Http\Controllers\Teknisi\ProspectController;
use App\Http\Controllers\Teknisi\TeknisiController;
use App\Http\Controllers\Teknisi\WorkOrderController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Webhooks\MidtransWebhookController;
use App\Http\Controllers\WebsiteSettingController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle'])->name('webhooks.midtrans');

Route::get('/', [LandingController::class, 'index'])->name('landing');

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('portal.login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('portal.login.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('portal.logout');

Route::middleware('auth:client')->group(function () {
    Route::get('/dashboard', [PortalInvoiceController::class, 'index'])->name('portal.dashboard');
    Route::post('/invoices/{invoice}/pay', [PortalInvoiceController::class, 'pay'])->name('portal.invoices.pay');

    Route::get('/keluhan', [PortalComplaintController::class, 'index'])->name('portal.complaints.index');
    Route::post('/keluhan', [PortalComplaintController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('portal.complaints.store');

    Route::get('/profil', [PortalProfileController::class, 'edit'])->name('portal.profile.edit');
    Route::put('/profil/password', [PortalProfileController::class, 'updatePassword'])->name('portal.profile.password.update');
});

Route::redirect('/adminstb', '/adminstb/dashboard');

Route::middleware(['auth', 'verified', 'two-factor.required'])->prefix('adminstb')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('search', [GlobalSearchController::class, 'index'])->name('search.index');
    Route::get('search/clients/{client}', [GlobalSearchController::class, 'client'])->can('clients.view')->name('search.client');

    Route::inertia('panduan', 'guide/Index')->name('guide.index');
    Route::get('reports', [ReportController::class, 'index'])->can('reports.view')->name('reports.index');

    Route::prefix('regions')->name('regions.')->group(function () {
        Route::get('/provinces', [RegionController::class, 'provinces'])->name('provinces');
        Route::get('/provinces/{province}/regencies', [RegionController::class, 'regencies'])->name('regencies');
        Route::get('/regencies/{regency}/districts', [RegionController::class, 'districts'])->name('districts');
        Route::get('/districts/{district}/villages', [RegionController::class, 'villages'])->name('villages');
    });

    // Any staff user can send one from the header's "Laporkan Error" button.
    Route::post('bug-reports', [BugReportController::class, 'store'])->middleware('throttle:10,1')->name('bug-reports.store');

    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::patch('/{notification}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    });

    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->can('roles.view')->name('index');
        Route::get('/create', [RoleController::class, 'create'])->can('roles.create')->name('create');
        Route::post('/', [RoleController::class, 'store'])->can('roles.create')->name('store');
        Route::get('/{role}/edit', [RoleController::class, 'edit'])->can('roles.view')->name('edit');
        Route::put('/{role}', [RoleController::class, 'update'])->can('roles.update')->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->can('roles.delete')->name('destroy');
    });

    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/dashboard', [FinanceDashboardController::class, 'index'])->can('finance.view')->name('dashboard');
        Route::get('/operasional', [ExpenseController::class, 'index'])->can('expenses.view')->name('operasional');
        Route::post('/expenses', [ExpenseController::class, 'store'])->can('expenses.create')->name('expenses.store');
        Route::post('/expenses/copy-recurring', [ExpenseController::class, 'copyRecurring'])->can('expenses.create')->name('expenses.copy-recurring');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->can('expenses.update')->name('expenses.update');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->can('expenses.delete')->name('expenses.destroy');
        Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->can('expenses.update')->name('expense-categories.store');
        Route::put('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->can('expenses.update')->name('expense-categories.update');
        Route::post('/budget-items', [BudgetItemController::class, 'store'])->can('expenses.update')->name('budget-items.store');
        Route::post('/budget-items/from-month', [BudgetItemController::class, 'fromMonth'])->can('expenses.update')->name('budget-items.from-month');
        Route::put('/budget-items/{budgetItem}', [BudgetItemController::class, 'update'])->can('expenses.update')->name('budget-items.update');
        Route::delete('/budget-items/{budgetItem}', [BudgetItemController::class, 'destroy'])->can('expenses.update')->name('budget-items.destroy');
        Route::get('/investasi', [InvestmentController::class, 'index'])->can('finance.view')->name('investasi');
        Route::post('/materials', [InvestmentController::class, 'storeMaterial'])->can('expenses.update')->name('materials.store');
        Route::put('/materials/{material}', [InvestmentController::class, 'updateMaterial'])->can('expenses.update')->name('materials.update');
        Route::delete('/materials/{material}', [InvestmentController::class, 'destroyMaterial'])->can('expenses.update')->name('materials.destroy');
        Route::patch('/clients/{client}/bandwidth-source', [InvestmentController::class, 'updateClientBandwidthSource'])->can('expenses.update')->name('clients.bandwidth-source');
        Route::post('/bandwidth-sources', [InvestmentController::class, 'storeBandwidthSource'])->can('expenses.update')->name('bandwidth-sources.store');
        Route::put('/bandwidth-sources/{bandwidthSource}', [InvestmentController::class, 'updateBandwidthSource'])->can('expenses.update')->name('bandwidth-sources.update');
        Route::delete('/bandwidth-sources/{bandwidthSource}', [InvestmentController::class, 'destroyBandwidthSource'])->can('expenses.update')->name('bandwidth-sources.destroy');
    });

    Route::prefix('complaints')->name('complaints.')->group(function () {
        Route::get('/', [ComplaintController::class, 'index'])->can('complaints.view')->name('index');
        Route::post('/', [ComplaintController::class, 'store'])->can('complaints.create')->name('store');
        Route::patch('/{complaint}/status', [ComplaintController::class, 'updateStatus'])->can('complaints.update_status')->name('status.update');
    });

    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->can('sales.view')->name('index');
        Route::put('/{sale}', [SalesController::class, 'update'])->can('sales.update')->name('update');
        Route::delete('/{sale}', [SalesController::class, 'destroy'])->can('sales.delete')->middleware('password.confirm')->name('destroy');
        Route::patch('/commissions/mark-paid', [CommissionController::class, 'markManyPaid'])->can('commissions.mark_paid')->name('commissions.mark-many-paid');
        Route::patch('/commissions/{commission}/mark-paid', [CommissionController::class, 'markPaid'])->can('commissions.mark_paid')->name('commissions.mark-paid');

        Route::get('/commission-rules', [SalesCommissionRuleController::class, 'index'])->can('commission_rules.view')->name('commission-rules');
        Route::put('/{sale}/commission-rules', [SalesCommissionRuleController::class, 'upsert'])
            ->can('commission_rules.update')
            ->middleware('password.confirm')
            ->name('commission-rules.upsert');
        Route::get('/commissions', [CommissionController::class, 'index'])->can('commissions.view')->name('commissions');
        Route::get('/commissions/clients/{client}', [CommissionController::class, 'client'])->can('commissions.view')->name('commissions.client');

        Route::get('/payroll', [CommissionPayrollController::class, 'index'])->can('commission_payroll.view')->name('payroll');
        Route::get('/payroll/export', [CommissionPayrollController::class, 'export'])->can('commission_payroll.export')->name('payroll.export');
        Route::post('/payroll/pay', [CommissionPayrollController::class, 'pay'])
            ->can('commission_payroll.pay')
            ->middleware('password.confirm')
            ->name('payroll.pay');
        Route::post('/payroll/settle-history', [CommissionPayrollController::class, 'settleHistory'])
            ->can('commission_payroll.pay')
            ->middleware('password.confirm')
            ->name('payroll.settle-history');

        Route::prefix('team')->name('team.')->group(function () {
            Route::get('/', [SalesTeamController::class, 'index'])->can('my_team.view')->name('index');
            Route::post('/', [SalesTeamController::class, 'store'])->can('my_team.create')->name('store');
        });

        Route::prefix('clients')->name('clients.')->group(function () {
            Route::get('/', [SalesClientController::class, 'index'])->can('my_clients.view')->name('index');
            Route::post('/', [SalesClientController::class, 'store'])->can('my_clients.create')->name('store');
            Route::get('/{client}', [SalesClientController::class, 'show'])->can('my_clients.view')->name('show');
            Route::put('/{client}', [SalesClientController::class, 'update'])->can('my_clients.update')->name('update');
            Route::delete('/{client}/photos/{photo}', [SalesClientController::class, 'destroyPhoto'])->can('my_clients.update')->name('photos.destroy');
        });
    });

    Route::prefix('clients')->name('clients.')->group(function () {
        Route::get('/', [ClientController::class, 'index'])->can('clients.view')->name('index');
        Route::post('/', [ClientController::class, 'store'])->can('clients.create')->name('store');
        Route::get('/import/template', [ClientImportController::class, 'template'])->can('clients.import')->name('import.template');
        Route::post('/import', [ClientImportController::class, 'store'])->can('clients.import')->name('import.store');
        Route::get('/{client}', [ClientController::class, 'show'])->can('clients.view')->name('show');
        Route::put('/{client}', [ClientController::class, 'update'])->can('clients.update')->name('update');
        Route::delete('/{client}', [ClientController::class, 'destroy'])->can('clients.delete')->name('destroy');
        Route::patch('/{client}/restore', [ClientController::class, 'restore'])->withTrashed()->can('clients.delete')->name('restore');
        Route::delete('/{client}/force', [ClientController::class, 'forceDestroy'])
            ->withTrashed()
            ->can('clients.force_delete')
            ->middleware('password.confirm')
            ->name('force-destroy');
        Route::delete('/{client}/photos/{photo}', [ClientController::class, 'destroyPhoto'])->can('clients.update')->name('photos.destroy');
    });

    Route::prefix('packages')->name('packages.')->group(function () {
        Route::get('/', [PackageController::class, 'index'])->can('packages.view')->name('index');
        Route::post('/', [PackageController::class, 'store'])->can('packages.create')->name('store');
        Route::match(['put', 'patch'], '/{package}', [PackageController::class, 'update'])->can('packages.update')->name('update');
        Route::delete('/{package}', [PackageController::class, 'destroy'])->can('packages.delete')->name('destroy');
    });

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->can('users.view')->name('index');
        Route::post('/', [UserController::class, 'store'])->can('users.create')->name('store');
        Route::match(['put', 'patch'], '/{user}', [UserController::class, 'update'])->can('users.update')->name('update');
        Route::delete('/{user}', [UserController::class, 'destroy'])->can('users.delete')->name('destroy');
    });

    Route::get('website', [WebsiteSettingController::class, 'edit'])->can('website.view')->name('website.edit');
    Route::post('website', [WebsiteSettingController::class, 'update'])->can('website.update')->name('website.update');

    Route::prefix('damage-items')->name('damage-items.')->group(function () {
        Route::get('/', [DamageItemController::class, 'index'])->can('damage_items.view')->name('index');
        Route::post('/', [DamageItemController::class, 'store'])->can('damage_items.create')->name('store');
        Route::match(['put', 'patch'], '/{damage_item}', [DamageItemController::class, 'update'])->can('damage_items.update')->name('update');
        Route::delete('/{damage_item}', [DamageItemController::class, 'destroy'])->can('damage_items.delete')->name('destroy');
    });

    Route::prefix('developer')->name('developer.')->group(function () {
        Route::get('/error-logs', [ErrorLogController::class, 'index'])->can('developer.error_logs')->name('error-logs.index');
        Route::get('/error-logs/source', [ErrorLogController::class, 'source'])->can('developer.error_logs')->name('error-logs.source');
        Route::delete('/error-logs', [ErrorLogController::class, 'destroy'])
            ->can('developer.error_logs_delete')
            ->middleware('password.confirm')
            ->name('error-logs.destroy');
        Route::prefix('bug-reports')->name('bug-reports.')->group(function () {
            Route::get('/', [DeveloperBugReportController::class, 'index'])->can('developer.bug_reports')->name('index');
            Route::get('/{bugReport}/screenshot', [DeveloperBugReportController::class, 'screenshot'])->can('developer.bug_reports')->name('screenshot');
            Route::patch('/{bugReport}', [DeveloperBugReportController::class, 'update'])->can('developer.bug_reports_manage')->name('update');
            Route::delete('/{bugReport}', [DeveloperBugReportController::class, 'destroy'])->can('developer.bug_reports_manage')->name('destroy');
        });
        Route::get('/changelog', [ChangelogController::class, 'index'])->can('developer.changelog')->name('changelog.index');
        Route::prefix('genieacs')->name('genieacs.')->middleware('can:developer.genieacs')->group(function () {
            Route::get('/', [GenieAcsController::class, 'index'])->name('index');
            Route::get('/devices', [GenieAcsController::class, 'devices'])->name('devices');
            Route::delete('/devices', [GenieAcsController::class, 'destroyDevice'])->name('devices.destroy');
            Route::post('/device-tasks', [GenieAcsController::class, 'enqueueTask'])->name('tasks.enqueue');
            Route::post('/device-tags', [GenieAcsController::class, 'addTag'])->name('tags.add');
            Route::delete('/device-tags', [GenieAcsController::class, 'removeTag'])->name('tags.remove');
            Route::post('/retry-task', [GenieAcsController::class, 'retryTask'])->name('tasks.retry');
            Route::post('/upload-file', [GenieAcsController::class, 'uploadFile'])->name('files.upload');
            Route::get('/collections/{collection}', [GenieAcsController::class, 'collection'])->whereIn('collection', GenieAcsController::COLLECTIONS)->name('collection');
            Route::put('/collections/{collection}', [GenieAcsController::class, 'save'])->whereIn('collection', GenieAcsController::COLLECTIONS)->name('collection.save');
            Route::delete('/collections/{collection}', [GenieAcsController::class, 'destroyItem'])->whereIn('collection', GenieAcsController::COLLECTIONS)->name('collection.destroy');
        });
        Route::get('/impersonate', [ImpersonationController::class, 'index'])->can('developer.impersonate')->name('impersonate.index');
        Route::post('/impersonate/{user}', [ImpersonationController::class, 'store'])
            ->can('developer.impersonate')
            ->middleware('password.confirm')
            ->name('impersonate.store');
    });

    Route::prefix('teknisi')->name('teknisi.')->group(function () {
        Route::get('/', [TeknisiController::class, 'index'])->can('teknisi.view')->name('index');
        Route::get('work-orders', [WorkOrderController::class, 'index'])->can('work_orders.view')->name('work-orders.index');
        Route::post('work-orders', [WorkOrderController::class, 'store'])->can('work_orders.create')->name('work-orders.store');
        Route::put('work-orders/{work_order}', [WorkOrderController::class, 'update'])->can('work_orders.update')->name('work-orders.update');
        Route::patch('work-orders/{work_order}/approve', [WorkOrderController::class, 'approve'])->can('work_orders.approve')->name('work-orders.approve');
        Route::patch('work-orders/{work_order}/reject', [WorkOrderController::class, 'reject'])->can('work_orders.approve')->name('work-orders.reject');
        Route::delete('work-orders/{work_order}', [WorkOrderController::class, 'destroy'])->can('work_orders.delete')->name('work-orders.destroy');
        Route::post('prospects', [ProspectController::class, 'store'])->can('work_orders.create')->name('prospects.store');
        Route::put('work-orders/{work_order}/prospect', [ProspectController::class, 'update'])->can('work_orders.update')->name('work-orders.prospect.update');
        Route::get('work-orders/{work_order}/pon-diagram', [WorkOrderController::class, 'ponDiagram'])->can('work_orders.view')->name('work-orders.pon-diagram');
        Route::get('work-orders/{work_order}/house-photo', [ProspectController::class, 'photo'])->can('work_orders.view')->name('work-orders.house-photo');
        Route::get('clients', [ClientTechnicalController::class, 'index'])->can('network_clients.view')->name('clients.index');
        Route::put('clients/{client}', [ClientTechnicalController::class, 'update'])->can('network_clients.update')->name('clients.update');
        Route::put('{teknisi}', [TeknisiController::class, 'update'])->can('teknisi.update')->name('update');
    });

    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index'])->can('invoices.view')->name('invoices');
        Route::post('/invoices/generate', [InvoiceController::class, 'generate'])->can('invoices.generate')->name('invoices.generate');
        Route::get('/invoices/generate/preview', [InvoiceController::class, 'generatePreview'])->can('invoices.generate')->name('invoices.generate-preview');
        Route::get('/payments/{payment}/proof', [PaymentController::class, 'proof'])->name('payments.proof');
        Route::get('/invoices/{invoice}/client-history', [InvoiceController::class, 'clientHistoryFor'])->name('invoices.client-history');
        Route::post('/invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->can('invoices.pay_online')->name('invoices.pay');
        Route::post('/invoices/{invoice}/pay-cash', [InvoiceController::class, 'payCash'])->can('collector.collect_cash')->name('invoices.pay-cash');
        Route::post('/invoices/{invoice}/collection-attempts', [CollectionAttemptController::class, 'store'])->can('collector.collect_cash')->name('invoices.collection-attempts.store');
        Route::put('/invoices/bulk', [InvoiceController::class, 'bulkUpdate'])
            ->can('invoices.update')
            ->middleware('password.confirm')
            ->name('invoices.bulk-update');
        Route::patch('/invoices/bulk/mark-paid', [InvoiceController::class, 'bulkMarkPaid'])
            ->can('invoices.mark_paid')
            ->middleware('password.confirm')
            ->name('invoices.bulk-mark-paid');
        Route::delete('/invoices/bulk', [InvoiceController::class, 'bulkDestroy'])
            ->can('invoices.delete')
            ->middleware('password.confirm')
            ->name('invoices.bulk-destroy');
        Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])
            ->can('invoices.update')
            ->middleware('password.confirm')
            ->name('invoices.update');
        Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])
            ->can('invoices.delete')
            ->middleware('password.confirm')
            ->name('invoices.destroy');
        Route::get('/payments', [PaymentController::class, 'index'])->can('payments.view')->name('payments');
        Route::post('/clients/{client}/payment-history', [PaymentHistoryController::class, 'store'])->can('payments.record_history')->name('clients.payment-history.store');
        Route::put('/payments/{payment}', [PaymentController::class, 'update'])
            ->can('payments.update')
            ->middleware('password.confirm')
            ->name('payments.update');
        Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])
            ->can('payments.delete')
            ->middleware('password.confirm')
            ->name('payments.destroy');
        Route::post('/payments/{payment}/cancellation-requests', [PaymentCancellationController::class, 'store'])
            ->can('collector.request_cancellation')
            ->name('payments.cancellation-requests.store');
        Route::patch('/payment-cancellations/{cancellation}/approve', [PaymentCancellationController::class, 'approve'])
            ->can('payments.delete')
            ->middleware('password.confirm')
            ->name('payment-cancellations.approve');
        Route::patch('/payment-cancellations/{cancellation}/reject', [PaymentCancellationController::class, 'reject'])
            ->can('payments.delete')
            ->name('payment-cancellations.reject');
        Route::patch('/clients/{client}/package', [ClientPackageController::class, 'update'])
            ->can('invoices.change_package')
            ->middleware('password.confirm')
            ->name('clients.package.update');

        Route::post('/collectors/{collector}/deposits', [CashDepositController::class, 'store'])->can('collector.receive_deposits')->name('deposits.store');

        Route::prefix('collector-lists')->name('collector-lists.')->group(function () {
            Route::get('/', [CollectorListController::class, 'index'])->can('collector_lists.view')->name('index');
            Route::post('/', [CollectorListController::class, 'store'])->can('collector_lists.create')->name('store');
            Route::put('/{collectorList}', [CollectorListController::class, 'update'])->can('collector_lists.update')->name('update');
            Route::delete('/{collectorList}', [CollectorListController::class, 'destroy'])->can('collector_lists.delete')->name('destroy');
            Route::post('/{collectorList}/clients', [CollectorListController::class, 'syncClients'])->can('collector_lists.assign_clients')->name('clients.sync');
            Route::delete('/{collectorList}/clients/{client}', [CollectorListController::class, 'removeClient'])->can('collector_lists.assign_clients')->name('clients.remove');
        });
    });

    Route::prefix('collector')->name('collector.')->group(function () {
        Route::get('/', [CollectorController::class, 'index'])->can('collector.view')->name('index');
        Route::get('/recap', [CollectorController::class, 'recap'])->can('collector.recap')->name('recap');
        Route::get('/schedule', [CollectionScheduleController::class, 'index'])->can('collector.view')->name('schedule');

        Route::prefix('deposits')->name('deposits.')->group(function () {
            Route::get('/', [CashDepositController::class, 'index'])->name('index');
            Route::post('/', [CashDepositController::class, 'submit'])->can('collector.submit_deposits')->name('submit');
            Route::get('/{deposit}/proof', [CashDepositController::class, 'proof'])->name('proof');
            Route::patch('/{deposit}/approve', [CashDepositController::class, 'approve'])->can('collector.receive_deposits')->name('approve');
            Route::patch('/{deposit}/reject', [CashDepositController::class, 'reject'])->can('collector.receive_deposits')->name('reject');
            Route::delete('/{deposit}', [CashDepositController::class, 'cancel'])->can('collector.submit_deposits')->name('cancel');
        });
    });

    Route::prefix('network')->name('network.')->group(function () {
        Route::get('/olts', [OltController::class, 'index'])->can('network.view')->name('olts.index');
        Route::post('/olts', [OltController::class, 'store'])->can('network.create')->name('olts.store');
        Route::match(['put', 'patch'], '/olts/{olt}', [OltController::class, 'update'])->can('network.update')->name('olts.update');
        Route::delete('/olts/{olt}', [OltController::class, 'destroy'])->can('network.delete')->name('olts.destroy');
        Route::prefix('olts/{olt}/pon-ports')->name('olts.pon-ports.')->group(function () {
            Route::post('/', [OltPonPortController::class, 'store'])->can('network.create')->name('store');
            Route::patch('/{ponPort}', [OltPonPortController::class, 'update'])->can('network.update')->name('update');
            Route::delete('/{ponPort}', [OltPonPortController::class, 'destroy'])->can('network.delete')->name('destroy');
        });
        Route::get('/odcs', [OdcController::class, 'index'])->can('network.view')->name('odcs.index');
        Route::post('/odcs', [OdcController::class, 'store'])->can('network.create')->name('odcs.store');
        Route::match(['put', 'patch'], '/odcs/{odc}', [OdcController::class, 'update'])->can('network.update')->name('odcs.update');
        Route::delete('/odcs/{odc}', [OdcController::class, 'destroy'])->can('network.delete')->name('odcs.destroy');
        Route::post('/odcs/{odc}/photo', [NodePhotoController::class, 'storeOdc'])->can('network.update')->name('odcs.photo.store');
        Route::delete('/odcs/{odc}/photo', [NodePhotoController::class, 'destroyOdc'])->can('network.update')->name('odcs.photo.destroy');
        Route::get('/odps', [OdpController::class, 'index'])->can('network.view')->name('odps.index');
        Route::post('/odps', [OdpController::class, 'store'])->can('network.create')->name('odps.store');
        Route::match(['put', 'patch'], '/odps/{odp}', [OdpController::class, 'update'])->can('network.update')->name('odps.update');
        Route::delete('/odps/{odp}', [OdpController::class, 'destroy'])->can('network.delete')->name('odps.destroy');
        Route::post('/odps/{odp}/photo', [NodePhotoController::class, 'storeOdp'])->can('network.update')->name('odps.photo.store');
        Route::delete('/odps/{odp}/photo', [NodePhotoController::class, 'destroyOdp'])->can('network.update')->name('odps.photo.destroy');
        Route::prefix('odps/{odp}/ports')->name('odps.ports.')->group(function () {
            Route::post('/', [OdpPortController::class, 'store'])->can('network.create')->name('store');
            Route::put('/{port}', [OdpPortController::class, 'update'])->can('network.update')->name('update');
            Route::delete('/{port}', [OdpPortController::class, 'destroy'])->can('network.delete')->name('destroy');
        });
        Route::post('/joint-boxes', [JointBoxController::class, 'store'])->can('network.create')->name('joint-boxes.store');
        Route::match(['put', 'patch'], '/joint-boxes/{jointBox}', [JointBoxController::class, 'update'])->can('network.update')->name('joint-boxes.update');
        Route::delete('/joint-boxes/{jointBox}', [JointBoxController::class, 'destroy'])->can('network.delete')->name('joint-boxes.destroy');
        Route::get('/topology-test', fn () => redirect()->route('network.topology'))->name('topology-test');

        Route::get('/topology', [TopologyController::class, 'index'])->can('network.view')->name('topology');

        Route::prefix('topology')->name('topology.')->group(function () {
            Route::patch('/olts/{olt}/position', [TopologyPositionController::class, 'olt'])->can('network.update')->name('olts.position');
            Route::patch('/joint-boxes/{jointBox}/position', [TopologyPositionController::class, 'jointBox'])->can('network.update')->name('joint-boxes.position');
            Route::patch('/odcs/{odc}/position', [TopologyPositionController::class, 'odc'])->can('network.update')->name('odcs.position');
            Route::patch('/odps/{odp}/position', [TopologyPositionController::class, 'odp'])->can('network.update')->name('odps.position');
            Route::patch('/clients/{client}/position', [TopologyPositionController::class, 'client'])->can('network.update')->name('clients.position');
            Route::delete('/positions', [TopologyPositionController::class, 'reset'])->can('network.update')->name('positions.reset');
            Route::put('/colors', TopologyColorController::class)->can('network.update')->name('colors.update');

            Route::post('/odcs/{odc}/measurements', [PowerMeasurementController::class, 'storeForOdc'])->can('network.update')->name('odcs.measurements.store');
            Route::post('/odps/{odp}/measurements', [PowerMeasurementController::class, 'storeForOdp'])->can('network.update')->name('odps.measurements.store');
            Route::post('/ports/{port}/measurements', [PowerMeasurementController::class, 'storeForPort'])->can('network.update')->name('ports.measurements.store');
            Route::delete('/measurements/{measurement}', [PowerMeasurementController::class, 'destroy'])->can('network.delete')->name('measurements.destroy');
            Route::get('/odps/{odp}/simulate-client', ClientSimulationController::class)->can('network.view')->name('odps.simulate-client');
        });
    });
});

// Outside the role/2FA groups on purpose: while impersonating, the logged-in
// user is the (non-admin) target, who may also be held at the 2FA enrolment
// page — the way back to the admin account must stay reachable regardless.
Route::post('adminstb/impersonate/stop', [ImpersonationController::class, 'destroy'])
    ->middleware('auth')
    ->name('impersonate.stop');

Route::prefix('adminstb')->group(function () {
    require __DIR__.'/settings.php';
});
