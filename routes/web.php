<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountPortalOfferController;
use App\Http\Controllers\AccountUserController;
use App\Http\Controllers\Admin\AdminApartmentController;
use App\Http\Controllers\Admin\AdminArchivedApartmentController;
use App\Http\Controllers\Admin\AdminBankAccountController;
use App\Http\Controllers\Admin\AdminCommercialController;
use App\Http\Controllers\Admin\AdminCustomerBillingProfileController;
use App\Http\Controllers\Admin\AdminCustomerController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDataOperationController;
use App\Http\Controllers\Admin\AdminImpersonateController;
use App\Http\Controllers\Admin\AdminManagerController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminOrderInvoiceController;
use App\Http\Controllers\Admin\AdminOrderInvoiceXmlController;
use App\Http\Controllers\Admin\AdminPackageController;
use App\Http\Controllers\Admin\AdminQuoteRequestController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminSubscriptionItemController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\ApartmentController;
use App\Http\Controllers\ApartmentSelectionController;
use App\Http\Controllers\ApartmentSwitchController;
use App\Http\Controllers\ApartmentWizardController;
use App\Http\Controllers\AssessmentPlanController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashBoxController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DueController;
use App\Http\Controllers\DuePlanController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpensePlanController;
use App\Http\Controllers\FinancialPlanController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\ManagementOfferController;
use App\Http\Controllers\MembershipConsentController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PaymentAllocationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResidenceController;
use App\Http\Controllers\Subscriber\SubscriberApartmentController;
use App\Http\Controllers\Subscriber\SubscriberApartmentCreateController;
use App\Http\Controllers\Subscriber\SubscriberBillingProfileController;
use App\Http\Controllers\Subscriber\SubscriberCardPaymentController;
use App\Http\Controllers\Subscriber\SubscriberDashboardController;
use App\Http\Controllers\Subscriber\SubscriberSubscriptionController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('landing');
Route::get('fiyatlandirma', [LandingController::class, 'pricing'])->name('pricing');
Route::view('sss', 'microsite.faq')->name('faq');

Route::view('yasal/daire-sakini-verisi', 'legal.placeholder', [
    'title' => 'Kat Maliki ve Kiracı Verileri Bildirimi',
    'body' => 'legal.content.resident-data',
])->name('legal.resident-data');
Route::view('yasal/uyelik-sozlesmesi', 'legal.placeholder', [
    'title' => 'Üyelik Sözleşmesi',
    'body' => 'legal.content.membership',
])->name('legal.membership');
Route::view('yasal/mesafeli-satis-sozlesmesi', 'legal.placeholder', [
    'title' => 'Mesafeli Satış Sözleşmesi',
    'body' => 'legal.content.distance-sales',
])->name('legal.distance-sales');
Route::view('yasal/on-bilgilendirme-formu', 'legal.placeholder', [
    'title' => 'Ön Bilgilendirme Formu',
    'body' => 'legal.content.pre-information',
])->name('legal.pre-information');
Route::view('yasal/gizlilik-ve-kvkk', 'legal.placeholder', [
    'title' => 'Gizlilik ve KVKK',
    'body' => 'legal.content.privacy',
])->name('legal.privacy');
Route::view('yasal/cerez-aydinlatma', 'legal.placeholder', [
    'title' => 'Çerez Aydınlatma',
])->name('legal.cookies');
Route::view('yasal/iptal-ve-iade', 'legal.placeholder', [
    'title' => 'İptal ve İade',
])->name('legal.cancellation');

Route::get('davet/{token}', [InviteController::class, 'show'])->name('invite.show');
Route::post('davet/{token}', [InviteController::class, 'accept'])->name('invite.accept');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login']);
    Route::get('sifremi-unuttum', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('sifremi-unuttum', [PasswordResetController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('sifre-sifirla/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('sifre-sifirla', [PasswordResetController::class, 'update'])->name('password.update');
    Route::get('register/{package?}', [AuthController::class, 'showRegister'])->name('register');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::view('logout', 'auth.logout')->name('logout.confirm');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('sozlesme/uyelik', [MembershipConsentController::class, 'show'])->name('legal.membership.accept');
    Route::post('sozlesme/uyelik', [MembershipConsentController::class, 'store'])->name('legal.membership.accept.store');
    Route::get('hesabim', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('hesabim', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('hesabim/parola', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('hesabim/apartman', [ProfileController::class, 'openApartment'])->name('profile.open-apartment');
    Route::get('yonetici-kabul/{offer}', [ManagementOfferController::class, 'show'])->name('management-offers.show');
    Route::post('yonetici-kabul/{offer}', [ManagementOfferController::class, 'accept'])->name('management-offers.accept');
    Route::post('yonetici-kabul/{offer}/ret', [ManagementOfferController::class, 'reject'])->name('management-offers.reject');
    Route::post('portal-davet/{offer}/kabul', [AccountPortalOfferController::class, 'accept'])->name('portal-offers.accept');
    Route::post('portal-davet/{offer}/ret', [AccountPortalOfferController::class, 'reject'])->name('portal-offers.reject');

    // Onboarding routes - no apartment required
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');

    // Apartment creation - no apartment required
    Route::get('apartments/create', [ApartmentController::class, 'create'])->name('apartments.create');
    Route::post('apartments', [ApartmentController::class, 'store'])->name('apartments.store');

    // Apartment setup wizard
    Route::prefix('apartments/{apartment}/wizard')->name('apartments.wizard.')->middleware('building.panel')->group(function () {
        Route::get('manager', [ApartmentWizardController::class, 'managerStep'])->name('manager');
        Route::post('manager', [ApartmentWizardController::class, 'storeManager'])->name('manager.store');
        Route::get('cash-box', [ApartmentWizardController::class, 'cashBoxStep'])->name('cash-box');
        Route::post('cash-box', [ApartmentWizardController::class, 'storeCashBox'])->name('cash-box.store');
        Route::get('units', [ApartmentWizardController::class, 'unitsStep'])->name('units');
        Route::post('units', [ApartmentWizardController::class, 'storeUnits'])->name('units.store');
        Route::post('units/skip', [ApartmentWizardController::class, 'skipUnits'])->name('units.skip');
        Route::get('categories', [ApartmentWizardController::class, 'categoriesStep'])->name('categories');
        Route::post('categories', [ApartmentWizardController::class, 'storeCategory'])->name('categories.store');
        Route::post('finish', [ApartmentWizardController::class, 'finish'])->name('finish');
    });
});

Route::middleware(['auth', 'apartment'])->group(function () {
    Route::get('current-apartment/select', ApartmentSelectionController::class)->name('current-apartment.select');
    Route::post('current-apartment', ApartmentSwitchController::class)->name('current-apartment.update');

    // Üye + Yönetici erişimi
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/dairem', ResidenceController::class)->name('residence.home');
    Route::get('/dairem/{account}', ResidenceController::class)->name('residence.account');
    Route::get('reports/account-statement', [ReportController::class, 'accountStatement'])->name('reports.account-statement');
    Route::get('reports/account-statement/export/{type}', [ReportController::class, 'accountStatementExport'])->middleware('feature.export')->name('reports.account-statement.export');

    // Raporlar - Tüm kullanıcılar
    Route::prefix('reports')->name('reports.')->middleware('building.panel')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('income-expense', [ReportController::class, 'incomeExpense'])->name('income-expense');
        Route::get('income-expense/export/{type}', [ReportController::class, 'incomeExpenseExport'])->middleware('feature.export')->name('income-expense.export');
        Route::get('debt-list', [ReportController::class, 'overdue2'])->name('debt-list');
        Route::get('debt-list/export/{type}', [ReportController::class, 'overdue2Export'])->middleware('feature.export')->name('debt-list.export');
        Route::get('receivable-list', [ReportController::class, 'receivableList'])->name('receivable-list');
        Route::get('receivable-list/export/{type}', [ReportController::class, 'receivableListExport'])->middleware('feature.export')->name('receivable-list.export');
        Route::get('due-collection', [ReportController::class, 'dueCollection'])->middleware('feature:report_due_matrix')->name('due-collection');
        Route::get('due-collection/export/{type}', [ReportController::class, 'dueCollectionExport'])->middleware(['feature:report_due_matrix', 'feature.export'])->name('due-collection.export');
        Route::get('overdue', [ReportController::class, 'overdue'])->middleware('feature:report_overdue')->name('overdue');
        Route::get('overdue/export/{type}', [ReportController::class, 'overdueExport'])->middleware(['feature:report_overdue', 'feature.export'])->name('overdue.export');
        Route::get('annual-activity', [ReportController::class, 'annualActivity'])->middleware('feature:report_annual')->name('annual-activity');
        Route::get('annual-activity/export/{type}', [ReportController::class, 'annualActivityExport'])->middleware(['feature:report_annual', 'feature.export'])->name('annual-activity.export');
        Route::get('budget', [ReportController::class, 'budget'])->middleware('feature:report_budget')->name('budget');
        Route::get('budget/export/{type}', [ReportController::class, 'budgetExport'])->middleware(['feature:report_budget', 'feature.export'])->name('budget.export');
        Route::get('expenses', [ReportController::class, 'expenses'])->name('expenses');
        Route::get('expenses/export/{type}', [ReportController::class, 'expensesExport'])->middleware('feature.export')->name('expenses.export');
        Route::get('monthly-board', [ReportController::class, 'monthlyBoard'])->middleware('feature:report_monthly_board')->name('monthly-board');
        Route::get('monthly-board/export/{type}', [ReportController::class, 'monthlyBoardExport'])->middleware(['feature:report_monthly_board', 'feature.export'])->name('monthly-board.export');
    });

    Route::middleware('building.panel')->group(function () {
        Route::resource('expenses', ExpenseController::class);
        Route::get('expenses/{expense}/payment', [ExpenseController::class, 'createPayment'])->name('expenses.payment.create');
        Route::post('expenses/{expense}/payment', [ExpenseController::class, 'storePayment'])->name('expenses.payment.store');
        Route::delete('expenses/{expense}/payment', [ExpenseController::class, 'destroyPayment'])->name('expenses.payment.destroy');
        Route::post('expenses/{expense}/documents', [ExpenseController::class, 'storeDocument'])->name('expenses.documents.store');
        Route::delete('expenses/{expense}/documents/{document}', [ExpenseController::class, 'destroyDocument'])->name('expenses.documents.destroy');
        Route::get('expenses/{expense}/documents/{document}/download', [ExpenseController::class, 'downloadDocument'])->name('expenses.documents.download');
    });

    // Aidatlar - Üye ve Yönetici erişimi
    Route::get('dues', [DueController::class, 'index'])->name('dues.index');
    Route::get('dues/export', [DueController::class, 'export'])->middleware(['building.panel', 'feature.export'])->name('dues.export');
    Route::get('dues/account-eligibility', [DueController::class, 'accountEligibility'])->middleware('building.panel')->name('dues.account-eligibility');
    Route::get('dues/create', [DueController::class, 'create'])->middleware('building.panel')->name('dues.create');
    Route::post('dues', [DueController::class, 'store'])->name('dues.store');
    Route::get('dues/expenses-by-period', [DueController::class, 'getExpensesForPeriod'])->middleware('building.panel')->name('dues.expenses.by-period');
    Route::get('dues/{due}', [DueController::class, 'show'])->name('dues.show');

    // Yönetici zorunlu
    Route::middleware('owner')->group(function () {
        Route::post('plan-reminders/dismiss', [\App\Http\Controllers\PlanReminderController::class, 'dismiss'])->name('plan-reminders.dismiss');

        Route::get('apartments/late-compensation', [ApartmentController::class, 'lateCompensation'])->name('apartments.late-compensation');
        Route::get('apartments/data-and-setup', [ApartmentController::class, 'dataAndSetup'])->name('apartments.data-and-setup');
        Route::redirect('apartments/data-import', '/apartments/data-and-setup')->name('apartments.data-import');
        Route::resource('apartments', ApartmentController::class)->except(['create', 'store']);
        Route::put('apartments/{apartment}/late-compensation', [ApartmentController::class, 'updateLateCompensation'])->name('apartments.late-compensation.update');
        Route::post('apartments/{apartment}/late-compensation/enrollments/{enrollment}/cancel', [ApartmentController::class, 'cancelLateCompensationEnrollment'])->whereNumber('enrollment')->name('apartments.late-compensation.enrollments.cancel');
        Route::post('apartments/{apartment}/destroy-all', [ApartmentController::class, 'destroyAll'])->name('apartments.destroy-all');
        Route::get('apartments/{apartment}/renew-setup', [ApartmentController::class, 'renewForm'])->name('apartments.renew-setup.create');
        Route::post('apartments/{apartment}/renew-setup', [ApartmentController::class, 'renewSetup'])->name('apartments.renew-setup');
        Route::post('apartments/{apartment}/trigger-aidat', [SubscriberApartmentController::class, 'triggerAidatGeneration'])->name('apartments.trigger-aidat');
        Route::resource('units', UnitController::class);
        Route::prefix('meters')->name('meters.')->middleware('building.panel')->controller(\App\Http\Controllers\MeterController::class)->group(function () {
            Route::get('/', 'readings')->name('index');
            Route::get('readings', 'readings')->name('readings');
            Route::post('readings', 'storeReadings')->name('readings.store');
            Route::get('settings', 'settings')->name('settings');
            Route::put('settings', 'updateSettings')->name('settings.update');
            Route::get('history', 'history')->name('history');
            Route::get('history/{period}', 'historyDetail')->name('history.detail');
        });

        Route::prefix('meters/types')->name('meters.types.')->middleware('building.panel')->controller(\App\Http\Controllers\ConsumptionTypeController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::patch('{type}', 'updateStatus')->name('status');
            Route::delete('{type}', 'destroy')->name('destroy');
        });

        // Bulk account import from Excel - MUST be before resource route
        Route::get('accounts/bulk-import', [AccountController::class, 'bulkImportForm'])->name('accounts.bulk-import');
        Route::get('accounts/bulk-import/sample', [AccountController::class, 'bulkImportSample'])->name('accounts.bulk-import-sample');
        Route::post('accounts/bulk-import/preview', [AccountController::class, 'bulkImportPreview'])->name('accounts.bulk-import-preview');
        Route::get('accounts/bulk-import/preview', [AccountController::class, 'bulkImportPreviewPage'])->name('accounts.bulk-import-preview-page');
        Route::post('accounts/bulk-import/confirm', [AccountController::class, 'bulkImportConfirm'])->name('accounts.bulk-import-confirm');

        Route::resource('accounts', AccountController::class);
        Route::put('accounts/{account}/opening-balance', [AccountController::class, 'updateOpeningBalance'])->name('accounts.opening-balance.update');
        Route::delete('accounts/{account}/opening-balance', [AccountController::class, 'destroyOpeningBalance'])->name('accounts.opening-balance.destroy');
        Route::get('accounts/{id}/statement', [AccountController::class, 'statement'])->name('accounts.statement');
        Route::get('accounts/{id}/statement/export/{type}', [AccountController::class, 'statementExport'])->middleware('feature.export')->name('accounts.statement.export');

        Route::delete('accounts/{id}/transactions/{transaction}', [AccountController::class, 'destroyTransaction'])->name('accounts.transactions.destroy');
        Route::post('accounts/imported-transactions', [AccountController::class, 'destroyAllImported'])->name('accounts.imported.destroy-all');
        Route::patch('accounts/{account}/terminate-tenancy', [AccountController::class, 'terminateTenancy'])->name('accounts.terminate-tenancy');
        Route::patch('accounts/{account}/terminate-ownership', [AccountController::class, 'terminateOwnership'])->name('accounts.terminate-ownership');
        Route::get('users', [AccountUserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [AccountUserController::class, 'show'])->name('users.show');
        Route::get('users/{user}/edit', [AccountUserController::class, 'edit'])->name('users.edit');
        Route::patch('users/{user}', [AccountUserController::class, 'update'])->name('users.update');
        Route::patch('users/{user}/password', [AccountUserController::class, 'updatePassword'])->name('users.password');
        Route::post('users/{user}/invite', [AccountUserController::class, 'refreshInvite'])->name('users.invite');
        Route::post('accounts/{account}/user', [AccountUserController::class, 'store'])->name('accounts.user.store');
        Route::post('accounts/{account}/user/invite', [AccountUserController::class, 'refreshAccountInvite'])->name('accounts.user.invite');
        Route::patch('accounts/{account}/user/access', [AccountUserController::class, 'manageAccess'])->name('accounts.user.access');
        Route::post('accounts/{account}/user/identity', [AccountUserController::class, 'applyIdentity'])->name('accounts.user.identity');
        Route::patch('accounts/{account}/user/role', [AccountUserController::class, 'updateRole'])->name('accounts.user.role');
        Route::patch('users/{user}/role', [AccountUserController::class, 'updateUserRole'])->name('users.role');
        Route::patch('users/{user}/toggle-active', [AccountUserController::class, 'toggleActive'])->name('users.toggle-active');
        Route::delete('accounts/{account}/user', [AccountUserController::class, 'destroy'])->name('accounts.user.destroy');
        Route::post('categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::get('payments/create', [PaymentController::class, 'create'])->name('payments.create');
        Route::get('payments/amount-suggestion', [PaymentController::class, 'amountSuggestion'])->name('payments.amount-suggestion');
        Route::get('payments/preview-allocations', [PaymentController::class, 'previewAllocations'])->name('payments.preview-allocations');
        Route::post('payments/discounted-settlement', [PaymentController::class, 'discountedSettlement'])->name('payments.discounted-settlement');
        Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('ledger', [LedgerController::class, 'index'])->name('ledger.index');
        Route::get('ledger/late-compensation/{transaction}', [LedgerController::class, 'showLateCompensation'])
            ->whereNumber('transaction')->name('ledger.late-compensation.show');
        Route::get('ledger/late-compensation/receipts/{payment}', [LedgerController::class, 'showLateCompensationGroup'])
            ->whereNumber('payment')->name('ledger.late-compensation.group');
        Route::get('dues/{due}/payment', [DueController::class, 'createPayment'])->name('dues.payment.create');
        Route::post('dues/{due}/payment', [DueController::class, 'storePayment'])->name('dues.payment.store');
        Route::post('accounts/{account}/dues/bulk-pay', [DueController::class, 'bulkPay'])->name('accounts.dues.bulk-pay');
        Route::get('payments/{payment}/allocations/create', [PaymentAllocationController::class, 'create'])->name('payments.allocations.create');
        Route::post('payments/{payment}/allocations', [PaymentAllocationController::class, 'store'])->name('payments.allocations.store');
        Route::get('payments/{payment}/supplier-allocations/create', [PaymentAllocationController::class, 'supplierCreate'])->name('payments.supplier-allocations.create');
        Route::post('payments/{payment}/supplier-allocations', [PaymentAllocationController::class, 'supplierStore'])->name('payments.supplier-allocations.store');
        Route::delete('payments/{payment}/allocations/bulk', [PaymentAllocationController::class, 'bulkDestroy'])->name('payments.allocations.bulk-destroy');
        Route::delete('payments/{payment}/allocations/{allocation}', [PaymentAllocationController::class, 'destroy'])->name('payments.allocations.destroy');
        Route::match(['get', 'post'], 'accounts/{account}/payments/multi-allocate', [PaymentAllocationController::class, 'multiCreate'])->name('accounts.payments.multi-allocate');
        Route::post('accounts/{account}/payments/multi-allocate/preview', [PaymentAllocationController::class, 'multiPreview'])->name('accounts.payments.multi-allocate.preview');
        Route::post('accounts/{account}/payments/multi-allocate/store', [PaymentAllocationController::class, 'multiStore'])->name('accounts.payments.multi-allocate.store');
        Route::match(['get', 'post'], 'accounts/{account}/payments/multi-supplier-allocate', [PaymentAllocationController::class, 'multiSupplierCreate'])->name('accounts.payments.multi-supplier-allocate');
        Route::post('accounts/{account}/payments/multi-supplier-allocate/store', [PaymentAllocationController::class, 'multiSupplierStore'])->name('accounts.payments.multi-supplier-allocate.store');
        Route::get('accounts/{account}/payment/create', [AccountController::class, 'createSupplierPayment'])->name('accounts.supplier-payment.create');
        Route::get('accounts/{account}/payment/preview-allocations', [AccountController::class, 'previewSupplierAllocations'])->name('accounts.supplier-payment.preview-allocations');
        Route::post('accounts/{account}/payment', [AccountController::class, 'storeSupplierPayment'])->name('accounts.supplier-payment.store');
        Route::post('accounts/{account}/expenses/multi-pay', [AccountController::class, 'multiPayExpenses'])->name('accounts.expenses.multi-pay');
        Route::post('accounts/{account}/expenses/multi-pay/store', [AccountController::class, 'storeMultiPayExpenses'])->name('accounts.expenses.multi-pay.store');
        Route::get('payments/{payment}/edit', [PaymentController::class, 'edit'])->name('payments.edit');
        Route::put('payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::get('payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
        Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])->name('payments.destroy');
        Route::get('financial-plans', [FinancialPlanController::class, 'index'])->name('financial-plans.index');
        Route::get('financial-plans/create', [FinancialPlanController::class, 'create'])->name('financial-plans.create');
        Route::post('financial-plans/select-type', [FinancialPlanController::class, 'selectType'])->name('financial-plans.select-type');

        Route::middleware('feature:auto_dues')->group(function () {
            Route::get('due-plans/distribution-preview', [DuePlanController::class, 'previewDistribution'])->name('due-plans.distribution-preview');
            Route::get('due-plans/{duePlan}/periods/{period}', [DuePlanController::class, 'periodDetail'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->name('due-plans.period-detail');
            Route::post('due-plans/{duePlan}/periods/{period}/complete', [DuePlanController::class, 'completeInspectedPeriod'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->name('due-plans.period-complete');
            Route::post('due-plans/{duePlan}/generate-month', [DuePlanController::class, 'generateMonth'])->name('due-plans.generate-month');
            Route::post('due-plans/{duePlan}/regenerate-period', [DuePlanController::class, 'regeneratePeriod'])->name('due-plans.regenerate-period');
            Route::post('due-plans/{duePlan}/confirm-past-periods', [DuePlanController::class, 'confirmPastPeriods'])->name('due-plans.confirm-past-periods');
            Route::patch('due-plans/{duePlan}/deactivate', [DuePlanController::class, 'deactivate'])->name('due-plans.deactivate');
            Route::patch('due-plans/{duePlan}/activate', [DuePlanController::class, 'activate'])->name('due-plans.activate');
            Route::resource('due-plans', DuePlanController::class);
        });

        Route::middleware('feature:expense_plans')->group(function () {
            Route::get('expense-plans/create', [ExpensePlanController::class, 'create'])->name('expense-plans.create');
            Route::post('expense-plans', [ExpensePlanController::class, 'store'])->name('expense-plans.store');
            Route::post('expense-plans/confirm', [ExpensePlanController::class, 'confirm'])->block(60, 10)->name('expense-plans.confirm');
            Route::get('expense-plans/{expensePlan}', [ExpensePlanController::class, 'show'])->name('expense-plans.show');
            Route::put('expense-plans/{expensePlan}', [ExpensePlanController::class, 'update'])->name('expense-plans.update');
            Route::patch('expense-plans/{expensePlan}/deactivate', [ExpensePlanController::class, 'deactivate'])->name('expense-plans.deactivate');
            Route::post('expense-plans/{expensePlan}/generate-month', [ExpensePlanController::class, 'generateMonth'])->name('expense-plans.generate-month');
        });

        Route::middleware('feature:assessment_plans')->group(function () {
            Route::get('assessment-plans/create', [AssessmentPlanController::class, 'create'])->name('assessment-plans.create');
            Route::post('assessment-plans/distribution-preview', [AssessmentPlanController::class, 'previewDistribution'])->name('assessment-plans.distribution-preview');
            Route::post('assessment-plans', [AssessmentPlanController::class, 'store'])->name('assessment-plans.store');
            Route::post('assessment-plans/confirm', [AssessmentPlanController::class, 'confirm'])->block(60, 10)->name('assessment-plans.confirm');
            Route::get('assessment-plans/{assessmentPlan}', [AssessmentPlanController::class, 'show'])->name('assessment-plans.show');
            Route::get('assessment-plans/{assessmentPlan}/installments/{installment}', [AssessmentPlanController::class, 'installmentDetail'])->name('assessment-plans.installment-detail');
            Route::post('assessment-plans/{assessmentPlan}/installments/{installment}/regenerate', [AssessmentPlanController::class, 'regenerateInstallment'])->name('assessment-plans.regenerate-installment');
            Route::put('assessment-plans/{assessmentPlan}', [AssessmentPlanController::class, 'update'])->name('assessment-plans.update');
            Route::patch('assessment-plans/{assessmentPlan}/deactivate', [AssessmentPlanController::class, 'deactivate'])->name('assessment-plans.deactivate');
            Route::get('assessment-plans/{assessmentPlan}/cancel-preview', [AssessmentPlanController::class, 'previewCancel'])->name('assessment-plans.cancel-preview');
            Route::post('assessment-plans/{assessmentPlan}/cancel-future', [AssessmentPlanController::class, 'cancelFuture'])->name('assessment-plans.cancel-future');
        });
        Route::get('dues/batch/create', [DueController::class, 'createBatch'])->name('dues.batch.create');
        Route::post('dues/batch/preview-distribution', [DueController::class, 'store'])->name('dues.batch.preview-distribution');
        Route::post('dues/consumption/confirm', [DueController::class, 'confirmConsumption'])->name('dues.consumption.confirm');
        Route::post('dues/consumption/{batch}/cancel', [DueController::class, 'cancelConsumptionBatch'])->name('dues.consumption.cancel');
        Route::post('dues/consumption/{batch}/repair-preview', [\App\Http\Controllers\ConsumptionRepairController::class, 'preview'])->name('dues.consumption.repair-preview');
        Route::post('dues/consumption/repair-confirm', [\App\Http\Controllers\ConsumptionRepairController::class, 'confirm'])->name('dues.consumption.repair-confirm');
        Route::delete('dues/bulk-destroy', [DueController::class, 'bulkDestroy'])->name('dues.bulk-destroy');
        Route::get('dues/{due}/edit', [DueController::class, 'edit'])->name('dues.edit');
        Route::patch('dues/{due}', [DueController::class, 'update'])->name('dues.update');
        Route::delete('dues/{due}', [DueController::class, 'destroy'])->name('dues.destroy');
        Route::post('dues/{due}/transfer', [DueController::class, 'transfer'])->name('dues.transfer');
        Route::get('supplier-refunds/create', [PaymentController::class, 'createSupplierRefund'])->name('supplier-refunds.create');
        Route::post('supplier-refunds', [PaymentController::class, 'storeSupplierRefund'])->name('supplier-refunds.store');
        Route::resource('cash-boxes', CashBoxController::class)->except(['index']);
        Route::resource('cash', CashController::class);
    });
});

Route::post('admin/impersonate/leave', [AdminImpersonateController::class, 'leave'])
    ->name('admin.impersonate.leave')
    ->middleware('auth');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::prefix('contracts')->name('contracts.')->controller(\App\Http\Controllers\Admin\AdminContractController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{contract}/edit', 'edit')->name('edit');
        Route::put('{contract}', 'update')->name('update');
        Route::post('{contract}/preview', 'preview')->name('preview');
        Route::post('{contract}/publish', 'publish')->name('publish');
        Route::get('{contract}/versions/{version}', 'show')->name('versions.show');
    });
    Route::get('checkout-journeys', [\App\Http\Controllers\Admin\AdminCheckoutJourneyController::class, 'index'])->name('checkout-journeys.index');
    Route::get('checkout-journeys/{journey}', [\App\Http\Controllers\Admin\AdminCheckoutJourneyController::class, 'show'])->name('checkout-journeys.show');
    Route::get('card-transactions', [\App\Http\Controllers\Admin\AdminCardTransactionController::class, 'index'])->name('card-transactions.index');
    Route::get('card-transactions/{attempt}', [\App\Http\Controllers\Admin\AdminCardTransactionController::class, 'show'])->name('card-transactions.show');
    Route::prefix('customers/{customer}/billing-profiles')->name('customers.billing-profiles.')->controller(AdminCustomerBillingProfileController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{billingProfile}/edit', 'edit')->name('edit');
        Route::put('{billingProfile}', 'update')->name('update');
        Route::patch('{billingProfile}/active', 'active')->name('active');
    });
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('apartments', [AdminApartmentController::class, 'index'])->name('apartments.index');
    Route::get('apartments/{apartment}', [AdminApartmentController::class, 'show'])->withTrashed()->name('apartments.show');
    Route::get('archived-apartments', [AdminArchivedApartmentController::class, 'index'])->name('archived-apartments.index');

    Route::get('customers', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/create', [AdminCustomerController::class, 'create'])->name('customers.create');
    Route::post('customers', [AdminCustomerController::class, 'store'])->name('customers.store');
    Route::get('customers/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');
    Route::patch('customers/{customer}', [AdminCustomerController::class, 'update'])->name('customers.update');
    Route::patch('customers/{customer}/quota', [AdminCustomerController::class, 'updateQuota'])->name('customers.quota.update');
    Route::patch('customers/{customer}/test-status', [AdminCustomerController::class, 'updateTestStatus'])->name('customers.test-status.update');
    Route::patch('customers/{customer}/payment-settings', [AdminCustomerController::class, 'updatePaymentSettings'])->name('customers.payment-settings.update');
    Route::patch('customers/{customer}/password', [AdminCustomerController::class, 'updatePassword'])->name('customers.password.update');
    Route::patch('customers/{customer}/deactivate', [AdminCustomerController::class, 'deactivate'])->name('customers.deactivate');
    Route::patch('customers/{customer}/activate', [AdminCustomerController::class, 'activate'])->name('customers.activate');
    Route::delete('customers/{customer}/apartments/{apartment}', [AdminCustomerController::class, 'destroyApartment'])->name('customers.apartments.destroy');
    Route::delete('customers/{customer}', [AdminCustomerController::class, 'destroy'])->name('customers.destroy');
    Route::get('managers', [\App\Http\Controllers\Admin\PermanentSubscriptionController::class, 'index'])->name('managers.index');
    Route::view('rules', 'admin.rules')->name('rules');
    Route::post('orders/{order}/invoice', [AdminOrderInvoiceController::class, 'store'])->name('orders.invoice.store');
    Route::get('order-invoices/xml/upload', [AdminOrderInvoiceXmlController::class, 'create'])->name('order-invoices.xml.create');
    Route::post('order-invoices/xml/upload', [AdminOrderInvoiceXmlController::class, 'upload'])->name('order-invoices.xml.upload');
    Route::get('order-invoices/xml/preview', [AdminOrderInvoiceXmlController::class, 'preview'])->name('order-invoices.xml.preview');
    Route::post('order-invoices/xml/confirm', [AdminOrderInvoiceXmlController::class, 'confirm'])->name('order-invoices.xml.confirm');
    Route::post('order-invoices/xml/cancel', [AdminOrderInvoiceXmlController::class, 'cancel'])->name('order-invoices.xml.cancel');
    Route::get('order-invoices/{invoice}/xml', [AdminOrderInvoiceXmlController::class, 'download'])->name('order-invoices.xml.download');
    Route::get('order-invoices/{invoice}', [AdminOrderInvoiceController::class, 'show'])->name('order-invoices.show');
    Route::get('orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [AdminOrderController::class, 'show'])->withTrashed()->name('orders.show');
    Route::post('orders/{order}/close-test', [AdminOrderController::class, 'closeTest'])->withTrashed()->name('orders.close-test');
    Route::delete('orders/{order}/payments/{payment}', [AdminOrderController::class, 'destroyPayment'])->name('orders.payments.destroy');
    Route::delete('orders/{order}', [AdminOrderController::class, 'destroy'])->name('orders.destroy');
    Route::get('subscriptions/{subscription}', [\App\Http\Controllers\Admin\PermanentSubscriptionController::class, 'show'])->name('subscriptions.show');
    Route::get('subscription-items/{subscriptionItem}', [AdminSubscriptionItemController::class, 'show'])->name('subscription-items.show');
    Route::get('managers/{manager}', [AdminManagerController::class, 'show'])->name('managers.show');
    Route::patch('managers/{manager}/subscription/{subscription}/approve', [AdminManagerController::class, 'approveSubscriptionOrder'])->name('managers.subscription.approve');
    Route::patch('managers/{manager}/subscription/{subscription}/reject', [AdminManagerController::class, 'rejectSubscriptionOrder'])->name('managers.subscription.reject');
    Route::patch('managers/{manager}/subscription/{subscription}/reactivate', [AdminManagerController::class, 'reactivateSubscription'])->name('managers.subscription.reactivate');
    Route::post('managers/{manager}/subscription/{subscription}/cancel', [AdminManagerController::class, 'cancelSubscription'])->name('managers.subscription.cancel');
    Route::delete('managers/{manager}', [AdminManagerController::class, 'destroy'])->name('managers.destroy');

    Route::get('quote-requests', [AdminQuoteRequestController::class, 'index'])->name('quote-requests.index');
    Route::patch('quote-requests/{quoteRequest}', [AdminQuoteRequestController::class, 'update'])->name('quote-requests.update');
    Route::get('apartment-quota-requests', [\App\Http\Controllers\Admin\AdminApartmentQuotaRequestController::class, 'index'])->name('apartment-quota-requests.index');
    Route::patch('apartment-quota-requests/{quotaRequest}', [\App\Http\Controllers\Admin\AdminApartmentQuotaRequestController::class, 'resolve'])->name('apartment-quota-requests.resolve');

    Route::get('commercial', [AdminCommercialController::class, 'index'])->name('commercial.index');
    Route::patch('commercial/management-sales', [AdminCommercialController::class, 'updateManagementSales'])->name('commercial.management-sales.update');
    Route::patch('commercial/management-prices', [AdminCommercialController::class, 'updateManagementPrices'])->name('commercial.management-prices.update');
    Route::patch('commercial/tax', [AdminCommercialController::class, 'updateTax'])->name('commercial.tax.update');
    Route::patch('commercial/bands/{band}', [AdminCommercialController::class, 'updateBand'])->name('commercial.bands.update');
    Route::post('commercial/campaigns', [AdminCommercialController::class, 'storeCampaign'])->name('commercial.campaigns.store');
    Route::patch('commercial/features/{feature}', [AdminCommercialController::class, 'updateFeature'])->name('commercial.features.update');
    Route::patch('apartments/{apartment}/price', [AdminManagerController::class, 'updateApartmentPrice'])->name('apartments.price');
    Route::post('apartments/{apartment}/complimentary', [AdminManagerController::class, 'grantComplimentary'])->name('apartments.complimentary');

    Route::resource('packages', AdminPackageController::class);
    Route::patch('packages/{package}/features', [AdminPackageController::class, 'updateFeatures'])->name('packages.features.update');

    Route::resource('bank-accounts', AdminBankAccountController::class);

    Route::get('data-operations', [AdminDataOperationController::class, 'index'])->name('data-operations.index');
    Route::get('data-operations/{dataOperation}', [AdminDataOperationController::class, 'show'])->name('data-operations.show');

    Route::get('settings', [AdminSettingsController::class, 'index'])->name('settings.index');
    Route::patch('settings', [AdminSettingsController::class, 'update'])->name('settings.update');
    Route::patch('settings/registration', [AdminSettingsController::class, 'updateRegistration'])->name('settings.registration.update');

    Route::resource('admin-users', AdminUserController::class)
        ->except(['show'])
        ->middleware('super_admin');

    Route::post('impersonate/{manager}', [AdminImpersonateController::class, 'start'])->name('impersonate.start');
});

Route::prefix('subscriber')->name('subscriber.')->middleware(['auth'])->group(function () {
    Route::post('free-management-apartment', [\App\Http\Controllers\Subscriber\FreeManagementApartmentController::class, 'store'])->name('free-management-apartment.store');
    Route::get('/', SubscriberDashboardController::class)->name('dashboard');
    Route::post('apartments/{apartment}/plus-trial', [\App\Http\Controllers\Subscriber\ApartmentTrialController::class, 'store'])->middleware('throttle:10,1')->name('apartments.plus-trial');
    Route::post('apartment-quota-requests', [\App\Http\Controllers\Subscriber\SubscriberApartmentQuotaRequestController::class, 'store'])
        ->middleware('throttle:5,1')->name('apartment-quota-requests.store');

    Route::middleware('subscription.access')->group(function () {
        Route::get('apartments', [SubscriberApartmentController::class, 'index'])->name('apartments.index');
        Route::post('apartment', [SubscriberApartmentController::class, 'update'])->name('apartment.update');
        Route::post('apartments/{apartment}/trigger-aidat', [SubscriberApartmentController::class, 'triggerAidatGeneration'])->name('apartments.trigger-aidat');

        // Apartment creation for subscribers - no apartment required
        Route::get('apartments/create', [SubscriberApartmentCreateController::class, 'create'])->middleware('subscriber')->name('apartments.create');
        Route::post('apartments', [SubscriberApartmentCreateController::class, 'store'])->middleware('subscriber')->name('apartments.store');

        // Apartment editing for subscribers
        Route::get('apartments/{apartment}', [SubscriberApartmentController::class, 'show'])->name('apartments.show');
        Route::get('apartments/{apartment}/edit', [ApartmentController::class, 'edit'])->name('apartments.edit');
        Route::put('apartments/{apartment}', [ApartmentController::class, 'update'])->name('apartments.update');
    });

    Route::middleware('subscriber.commerce')->group(function () {
        Route::patch('checkout-contact', [\App\Http\Controllers\Subscriber\CheckoutContactController::class, 'update'])->middleware('throttle:20,1')->name('checkout-contact.update');
        Route::post('checkout-journeys/{uuid}/events', [\App\Http\Controllers\Subscriber\CheckoutJourneyController::class, 'store'])->middleware('throttle:120,1')->name('checkout-journeys.events');
        Route::get('billing-profiles', [SubscriberBillingProfileController::class, 'index'])->name('billing-profiles.index');
        Route::get('billing-profiles/create', [SubscriberBillingProfileController::class, 'create'])->name('billing-profiles.create');
        Route::post('billing-profiles', [SubscriberBillingProfileController::class, 'store'])->name('billing-profiles.store');
        Route::get('billing-profiles/{billingProfile}/edit', [SubscriberBillingProfileController::class, 'edit'])->name('billing-profiles.edit');
        Route::put('billing-profiles/{billingProfile}', [SubscriberBillingProfileController::class, 'update'])->name('billing-profiles.update');
        Route::patch('billing-profiles/{billingProfile}/active', [SubscriberBillingProfileController::class, 'active'])->name('billing-profiles.active');

        // Subscription renewal / upgrade orders
        Route::prefix('subscriptions')->name('subscriptions.')->group(function () {
            Route::get('/', [SubscriberSubscriptionController::class, 'index'])->name('index');
            Route::get('create', [SubscriberSubscriptionController::class, 'create'])->name('create');
            Route::post('/', [SubscriberSubscriptionController::class, 'store'])->name('store');
            Route::get('permanent/{permanent}', [SubscriberSubscriptionController::class, 'detail'])->name('detail');
            Route::get('{subscription}/invoice.xml', [SubscriberSubscriptionController::class, 'invoiceXml'])->name('invoice-xml');
            Route::get('{subscription}/receipt', [SubscriberSubscriptionController::class, 'receipt'])->name('receipt');
            Route::post('{subscription}/card', [SubscriberCardPaymentController::class, 'start'])->middleware('throttle:10,1')->name('card.start');
            Route::get('{subscription}/card', [SubscriberCardPaymentController::class, 'show'])->name('card');
            Route::post('{subscription}/card-abandon', [SubscriberCardPaymentController::class, 'abandon'])->name('card-abandon');
            Route::post('{subscription}/card-timer', [SubscriberCardPaymentController::class, 'timer'])->middleware('throttle:10,1')->name('card-timer');
            Route::get('{subscription}/card-result', [SubscriberCardPaymentController::class, 'result'])->name('card-result');
            Route::get('{subscription}/card-status', [SubscriberCardPaymentController::class, 'status'])->middleware('throttle:30,1')->name('card-status');
            Route::post('{subscription}/cancel', [SubscriberSubscriptionController::class, 'cancel'])->name('cancel');
            Route::post('{subscription}/payment-info', [SubscriberSubscriptionController::class, 'paymentInfo'])->name('payment-info');
        });
    });
});
