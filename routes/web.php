<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AllExpensesController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ApproximateExpenseController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BulkEntryController;
use App\Http\Controllers\BulkExpenseController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CreditDebtController;
use App\Http\Controllers\DailyBalanceController;
use App\Http\Controllers\DailyRecordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EntryPaymentController;
use App\Http\Controllers\ExpenseClassificationController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FamilyMemberController;
use App\Http\Controllers\FamilyMoneyController;
use App\Http\Controllers\FinanceDashboardController;
use App\Http\Controllers\FoodController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\FriendSplitController;
use App\Http\Controllers\GeoController;
use App\Http\Controllers\GPayAuditorController;
use App\Http\Controllers\IncomeController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\MediaUploadController;
use App\Http\Controllers\MistakeController;
use App\Http\Controllers\MoneyBackController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NoteSectionController;
use App\Http\Controllers\OdometerController;
use App\Http\Controllers\OldEntryFixController;
use App\Http\Controllers\OptionController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PersonalExpenseController;
use App\Http\Controllers\PetrolController;
use App\Http\Controllers\PlannedEntryController;
use App\Http\Controllers\RecurringController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SavedPlaceController;
use App\Http\Controllers\SavingsController;
use App\Http\Controllers\SavingsGoalController;
use App\Http\Controllers\ScooterController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SleepController;
use App\Http\Controllers\SpendingLimitController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\WalletController;
use App\Http\Middleware\CheckAccess;
use App\Http\Middleware\KeepApproximateInItsSection;
use App\Models\RecurringMark;
use App\Services\ReportService;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

// Authentication (Private App: Strictly NO Public Registration)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLinkEmail'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Protected Application Routes
Route::middleware(['auth', CheckAccess::class])->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'))->name('home');
    Route::get('/records-of/{person}', [PermissionController::class, 'person'])->whereNumber('person')->name('access.person');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/chart-data', [DashboardController::class, 'chartData'])->name('dashboard.chart-data');
    Route::get('/dashboard/chart-breakdown', [DashboardController::class, 'chartBreakdown'])->name('dashboard.chart-breakdown');

    // Daily Life & Prompts
    Route::post('/daily/wakeup', [DailyRecordController::class, 'recordWakeup'])->name('daily.wakeup');
    Route::post('/daily/sleep', [DailyRecordController::class, 'recordSleep'])->name('daily.sleep');
    Route::post('/daily/dismiss/{type}', [DailyRecordController::class, 'dismissPrompt'])->name('daily.dismiss')->whereIn('type', ['wakeup', 'sleep', 'petrol']);
    Route::get('/calendar', [DailyRecordController::class, 'calendar'])->name('calendar');
    Route::get('/timeline/{date?}', [DailyRecordController::class, 'timeline'])->name('timeline');

    // Finance Module
    Route::prefix('finance')->middleware(KeepApproximateInItsSection::class)->group(function () {
        Route::get('/', [FinanceDashboardController::class, 'index'])->name('finance.index');

        // All Expenses overview
        Route::get('/all-expenses', [AllExpensesController::class, 'index'])->name('all-expenses.index');

        // Bulk add expenses, personal expenses and income
        Route::get('/bulk-entry', [BulkEntryController::class, 'create'])->name('bulk-entry.create');
        Route::post('/bulk-entry', [BulkEntryController::class, 'store'])->name('bulk-entry.store');

        // Personal Expenses
        Route::get('/personal-expense-groups/unassigned-expenses', [PersonalExpenseController::class, 'unassignedExpenses'])->name('personal-expense-groups.unassigned');
        Route::post('/personal-expense-groups/{personalExpenseGroup}/expenses/attach', [PersonalExpenseController::class, 'attachExpenses'])->name('personal-expense-groups.expenses.attach');
        Route::post('/personal-expenses/{personalExpense}/convert-to-normal', [PersonalExpenseController::class, 'convertToNormal'])->name('personal-expenses.convert-to-normal');
        Route::post('/personal-expenses/group', [PersonalExpenseController::class, 'group'])->name('personal-expenses.group');
        Route::put('/personal-expense-groups/{personalExpenseGroup}', [PersonalExpenseController::class, 'renameGroup'])->name('personal-expense-groups.update');
        Route::delete('/personal-expense-groups/{personalExpenseGroup}', [PersonalExpenseController::class, 'ungroup'])->name('personal-expense-groups.destroy');
        Route::delete('/personal-expense-groups/{personalExpenseGroup}/expenses/{personalExpense}', [PersonalExpenseController::class, 'detachFromGroup'])->name('personal-expense-groups.expenses.detach');
        Route::post('/personal-expenses/bulk/preview', [BulkExpenseController::class, 'preview'])->name('personal-expenses.bulk.preview')->defaults('type', 'personal');
        Route::post('/personal-expenses/bulk', [BulkExpenseController::class, 'apply'])->name('personal-expenses.bulk.apply')->defaults('type', 'personal');
        Route::post('/personal-expenses/bulk/undo/{log}', [BulkExpenseController::class, 'undo'])->name('personal-expenses.bulk.undo')->defaults('type', 'personal');
        Route::post('/personal-expenses/{personalExpense}/archive', [PersonalExpenseController::class, 'archive'])->name('personal-expenses.archive')->withTrashed();
        Route::post('/personal-expenses/{personalExpense}/restore', [PersonalExpenseController::class, 'restore'])->name('personal-expenses.restore')->withTrashed();
        Route::post('/personal-expenses/{personalExpense}/close', [PersonalExpenseController::class, 'close'])->name('personal-expenses.close');
        Route::post('/personal-expenses/{personalExpense}/reopen', [PersonalExpenseController::class, 'reopen'])->name('personal-expenses.reopen');
        Route::resource('personal-expenses', PersonalExpenseController::class)->withTrashed(['destroy'])->names('personal-expenses');

        // Statements Module
        Route::patch('statements/{statement}/items', [StatementController::class, 'updateItems'])->name('statements.update-items');
        Route::resource('statements', StatementController::class)->except(['edit'])->names('statements');

        // Expense Classification Module
        Route::get('/classification', [ExpenseClassificationController::class, 'index'])->name('classification.index');
        Route::post('/classification/save', [ExpenseClassificationController::class, 'save'])->name('classification.save');
        Route::get('/classification/print', [ExpenseClassificationController::class, 'printReport'])->name('classification.print');

        // Expenses
        Route::get('/expense-groups/unassigned-expenses', [ExpenseController::class, 'unassignedExpenses'])->name('expense-groups.unassigned');
        Route::post('/expense-groups/{expenseGroup}/expenses/attach', [ExpenseController::class, 'attachExpenses'])->name('expense-groups.expenses.attach');
        Route::get('/expenses/breakdown', [ExpenseController::class, 'breakdown'])->name('expenses.breakdown');
        Route::get('/expenses/calculate-category', [ExpenseController::class, 'calculateByCategory'])->name('expenses.calculate-category');
        Route::resource('expenses', ExpenseController::class)->withTrashed(['show', 'edit', 'update', 'restore', 'destroy'])->names('expenses');
        Route::post('/expenses/group', [ExpenseController::class, 'group'])->name('expenses.group');
        Route::post('/expenses/bulk/preview', [BulkExpenseController::class, 'preview'])->name('expenses.bulk.preview')->defaults('type', 'normal');
        Route::post('/expenses/bulk', [BulkExpenseController::class, 'apply'])->name('expenses.bulk.apply')->defaults('type', 'normal');
        Route::post('/expenses/bulk/undo/{log}', [BulkExpenseController::class, 'undo'])->name('expenses.bulk.undo')->defaults('type', 'normal');
        Route::put('/expense-groups/{expenseGroup}', [ExpenseController::class, 'renameGroup'])->name('expense-groups.update');
        Route::delete('/expense-groups/{expenseGroup}', [ExpenseController::class, 'ungroup'])->name('expense-groups.destroy');
        Route::delete('/expense-groups/{expenseGroup}/expenses/{expense}', [ExpenseController::class, 'detachFromGroup'])->name('expense-groups.expenses.detach');
        Route::post('/expenses/{expense}/archive', [ExpenseController::class, 'archive'])->name('expenses.archive')->withTrashed();
        Route::post('/expenses/{expense}/restore', [ExpenseController::class, 'restore'])->name('expenses.restore')->withTrashed();
        Route::put('/expense-groups/{expenseGroup}/expenses/{expense}/payment-method', [ExpenseController::class, 'updateGroupPaymentMethod'])->name('expense-groups.expenses.payment-method');
        Route::post('/expenses/{expense}/link-food', [ExpenseController::class, 'linkFood'])->name('expenses.link-food');
        Route::post('/expenses/{expense}/close', [ExpenseController::class, 'close'])->name('expenses.close');
        Route::post('/expenses/{expense}/reopen', [ExpenseController::class, 'reopen'])->name('expenses.reopen');

        // Savings Module
        Route::resource('savings', SavingsController::class)->except(['create', 'show'])->names('savings');
        Route::post('/savings-goals', [SavingsGoalController::class, 'store'])->name('savings-goals.store');
        Route::post('/savings-goals/{goal}', [SavingsGoalController::class, 'update'])->name('savings-goals.update');
        Route::delete('/savings-goals/{goal}', [SavingsGoalController::class, 'destroy'])->name('savings-goals.destroy');
        Route::post('/savings/{saving}/withdraw', [SavingsController::class, 'withdraw'])->name('savings.withdraw');

        // Daily Balances & Cash Register
        Route::get('/daily-balances', [DailyBalanceController::class, 'index'])->name('daily-balances.index');
        Route::get('/daily-balances/today', [DailyBalanceController::class, 'today'])->name('daily-balances.today');
        Route::get('/daily-balances/statement', [DailyBalanceController::class, 'statement'])->name('daily-balances.statement');
        Route::post('/daily-balances', [DailyBalanceController::class, 'update'])->name('daily-balances.update');
        Route::post('/daily-balances/categories', [DailyBalanceController::class, 'updateCategories'])->name('daily-balances.categories');
        Route::post('/daily-balances/reconcile', [DailyBalanceController::class, 'reconcile'])->name('daily-balances.reconcile');

        // Money back: given back, refund, paid back (not expense, not income)
        Route::get('/money-back/waiting', [MoneyBackController::class, 'waiting'])->name('money-back.waiting');
        Route::post('/income/{income}/money-back', [MoneyBackController::class, 'storeForIncome'])->name('money-back.income');
        Route::post('/expenses/{expense}/money-back', [MoneyBackController::class, 'storeForExpense'])->name('money-back.expense');
        Route::post('/personal-expenses/{personalExpense}/money-back', [MoneyBackController::class, 'storeForPersonal'])->name('money-back.personal');
        Route::post('/expenses/{expense}/expect-pay-back', [MoneyBackController::class, 'expectForExpense'])->name('money-back.expect-expense');
        Route::post('/personal-expenses/{personalExpense}/expect-pay-back', [MoneyBackController::class, 'expectForPersonal'])->name('money-back.expect-personal');
        Route::delete('/money-back/{moneyBack}', [MoneyBackController::class, 'destroy'])->name('money-back.destroy');

        // Income
        Route::resource('income', IncomeController::class)->names('income');
        Route::post('/income/{income}/tally', [IncomeController::class, 'tallyExpense'])->name('income.tally');
        Route::delete('/income/{income}/tally/{tally}', [IncomeController::class, 'untallyExpense'])->name('income.untally');
        Route::post('/income/{income}/close', [IncomeController::class, 'close'])->name('income.close');
        Route::post('/income/{income}/reopen', [IncomeController::class, 'reopen'])->name('income.reopen');

        // Family money: balance per member and money moves
        Route::get('/family', [FamilyMoneyController::class, 'index'])->name('family-money.index');
        Route::get('/family/members/{familyMember}', [FamilyMoneyController::class, 'show'])->name('family-money.show');
        Route::post('/family/members/{familyMember}', [FamilyMoneyController::class, 'settings'])->name('family-money.settings');
        Route::post('/family/members/{familyMember}/in-hand', [FamilyMoneyController::class, 'inHand'])->name('family-money.in-hand');
        Route::delete('/family/corrections/{correction}', [FamilyMoneyController::class, 'destroyCorrection'])->name('family-money.correction.destroy');
        Route::post('/family/name', [FamilyMoneyController::class, 'name'])->name('family-money.name');
        Route::post('/family/moves', [FamilyMoneyController::class, 'store'])->name('family-moves.store');
        Route::post('/family/moves/{move}', [FamilyMoneyController::class, 'update'])->name('family-moves.update');
        Route::delete('/family/moves/{move}', [FamilyMoneyController::class, 'destroy'])->name('family-moves.destroy');

        // Approximation: expenses with an amount that is not exact
        Route::get('/approximations', [ApproximateExpenseController::class, 'index'])->name('approximations.index');
        Route::get('/approximations/create', [ApproximateExpenseController::class, 'create'])->name('approximations.create');
        Route::post('/approximations', [ApproximateExpenseController::class, 'store'])->name('approximations.store');
        Route::get('/approximations/{key}/edit', [ApproximateExpenseController::class, 'edit'])->name('approximations.edit');
        Route::post('/approximations/{key}', [ApproximateExpenseController::class, 'update'])->name('approximations.update');
        Route::delete('/approximations/{key}', [ApproximateExpenseController::class, 'destroy'])->name('approximations.destroy');

        // Recurring (normal, family, income) and Coming up
        Route::get('/limits', [SpendingLimitController::class, 'index'])->name('limits.index');
        Route::post('/limits', [SpendingLimitController::class, 'store'])->name('limits.store');
        Route::post('/limits/seen', [SpendingLimitController::class, 'seen'])->name('limits.seen');
        Route::get('/coming-up', [RecurringController::class, 'comingUp'])->name('coming-up.index');
        Route::post('/coming-up/planned', [PlannedEntryController::class, 'store'])->name('planned.store');
        Route::post('/coming-up/planned/{planned}', [PlannedEntryController::class, 'update'])->name('planned.update');
        Route::delete('/coming-up/planned/{planned}', [PlannedEntryController::class, 'destroy'])->name('planned.destroy');
        Route::prefix('recurring/items/{mark}')->group(function () {
            Route::get('/', [RecurringController::class, 'show'])->name('recurring.show');
            Route::get('/edit', [RecurringController::class, 'edit'])->name('recurring.edit');
            Route::put('/', [RecurringController::class, 'update'])->name('recurring.update');
            Route::delete('/', [RecurringController::class, 'destroy'])->name('recurring.destroy');
            Route::post('/timing', [RecurringController::class, 'timing'])->name('recurring.timing');
            Route::post('/stop', [RecurringController::class, 'stop'])->name('recurring.stop');
            Route::post('/running', [RecurringController::class, 'running'])->name('recurring.running');
            Route::post('/pause', [RecurringController::class, 'pause'])->name('recurring.pause');
            Route::post('/resume', [RecurringController::class, 'resume'])->name('recurring.resume');
            Route::post('/skip', [RecurringController::class, 'skip'])->name('recurring.skip');
            Route::delete('/skip', [RecurringController::class, 'undoSkip'])->name('recurring.undo-skip');
            Route::post('/start-again', [RecurringController::class, 'startAgain'])->name('recurring.start-again');
            Route::post('/same', [RecurringController::class, 'same'])->name('recurring.same');
            Route::delete('/entries/{entry}', [RecurringController::class, 'takeOut'])->name('recurring.entries.take-out');
            Route::put('/entries/{entry}/reason', [RecurringController::class, 'reason'])->name('recurring.entries.reason');
        });
        Route::prefix('recurring/{book}')->whereIn('book', RecurringMark::BOOKS)->group(function () {
            Route::post('/', [RecurringController::class, 'store'])->name('recurring.store');
            Route::get('/add', [RecurringController::class, 'create'])->name('recurring.create');
            Route::post('/refuse', [RecurringController::class, 'refuse'])->name('recurring.refuse');
            Route::get('/hint', [RecurringController::class, 'hint'])->name('recurring.hint');
            Route::get('/history', [RecurringController::class, 'history'])->name('recurring.history');
        });
        Route::get('/recurring/{book?}', [RecurringController::class, 'index'])->name('recurring.index')->whereIn('book', RecurringMark::BOOKS);

        // GPay statement auditor
        Route::get('/reconcile/gpay-auditor', [GPayAuditorController::class, 'index'])->name('finance.gpay-auditor.index');
        Route::post('/reconcile/gpay-auditor', [GPayAuditorController::class, 'audit'])->name('finance.gpay-auditor.audit');
        Route::post('/reconcile/gpay-auditor/action', [GPayAuditorController::class, 'quickAction'])->name('finance.gpay-auditor.action');

        // Friends & Settlements
        Route::get('/friends', [FriendController::class, 'index'])->name('friends.index');
        Route::post('/friends/store', [FriendController::class, 'storeFriend'])->name('friends.store');
        Route::post('/friends/transactions', [FriendController::class, 'storeTransaction'])->name('friends.transactions.store');
        Route::get('/friends/{friend}', [FriendController::class, 'show'])->whereNumber('friend')->name('friends.show');
        Route::get('/friends/{friend}/edit', [FriendController::class, 'edit'])->name('friends.edit');
        Route::put('/friends/{friend}', [FriendController::class, 'update'])->name('friends.update');
        Route::delete('/friends/{friend}', [FriendController::class, 'destroy'])->name('friends.destroy');
        Route::post('/friends/{friend}/save-as-friend', [FriendController::class, 'saveAsFriend'])->name('friends.save-as-friend');
        Route::post('/friends/{friend}/settle', [FriendController::class, 'settle'])->name('friends.settle');
        Route::post('/friends/{friend}/settlements/{settlement}/assign', [FriendController::class, 'assignSettlement'])->name('friends.settlements.assign');
        Route::resource('friend-splits', FriendSplitController::class)->except(['show', 'create']);
        Route::post('/friend-splits/{friendSplit}/payments', [EntryPaymentController::class, 'store'])->name('friend-splits.payments.store');
        Route::put('/friend-splits/{friendSplit}/payments/{payment}', [EntryPaymentController::class, 'update'])->name('friend-splits.payments.update');
        Route::delete('/friend-splits/{friendSplit}/payments/{payment}', [EntryPaymentController::class, 'destroy'])->name('friend-splits.payments.destroy');

        // Credits & Debts
        Route::get('/credits', [CreditDebtController::class, 'index'])->name('credits.index');
        Route::post('/credits', [CreditDebtController::class, 'store'])->name('credits.store');
        Route::get('/credits/{creditDebt}/edit', [CreditDebtController::class, 'edit'])->name('credits.edit');
        Route::put('/credits/{creditDebt}', [CreditDebtController::class, 'update'])->name('credits.update');
        Route::delete('/credits/{creditDebt}', [CreditDebtController::class, 'destroy'])->name('credits.destroy');
        Route::post('/credits/{creditDebt}/payments', [CreditDebtController::class, 'addPayment'])->name('credits.payments');
        Route::put('/credits/{creditDebt}/payments/{payment}', [CreditDebtController::class, 'updatePayment'])->name('credits.payments.update');
        Route::delete('/credits/{creditDebt}/payments/{payment}', [CreditDebtController::class, 'deletePayment'])->name('credits.payments.destroy');
        Route::post('/credits/{creditDebt}/payments/{payment}/register-expense', [CreditDebtController::class, 'registerPaymentAsExpense'])->name('credits.payments.register-expense');
        Route::post('/credits/{creditDebt}/payments/{payment}/register-income', [CreditDebtController::class, 'registerPaymentAsIncome'])->name('credits.payments.register-income');
        Route::post('/credits/{creditDebt}/record-as-expense', [CreditDebtController::class, 'recordAsExpense'])->name('credits.record-as-expense');
        Route::post('/credits/{creditDebt}/record-as-personal-expense', [CreditDebtController::class, 'recordAsPersonalExpense'])->name('credits.record-as-personal-expense');
        Route::post('/credits/{creditDebt}/record-as-income', [CreditDebtController::class, 'recordAsIncome'])->name('credits.record-as-income');
        Route::post('/credits/{creditDebt}/settle-discounted', [CreditDebtController::class, 'settleDiscounted'])->name('credits.settle-discounted');
        Route::post('/credits/{creditDebt}/settle-no-pay', [CreditDebtController::class, 'settleNoPay'])->name('credits.settle-no-pay');
        Route::post('/credits/{creditDebt}/close', [CreditDebtController::class, 'close'])->name('credits.close');
    });

    // Petrol Statement Route
    Route::get('/petrol/statement', [PetrolController::class, 'statement'])->name('petrol.statement');

    // Categories (user-defined)
    Route::post('/categories/expense', [CategoryController::class, 'storeExpense'])->name('categories.expense.store');
    Route::put('/categories/expense/{category}', [CategoryController::class, 'updateExpense'])->name('categories.expense.update');
    Route::delete('/categories/expense/{category}', [CategoryController::class, 'destroyExpense'])->name('categories.expense.destroy');
    Route::post('/categories/personal', [CategoryController::class, 'storePersonal'])->name('categories.personal.store');
    Route::put('/categories/personal/{category}', [CategoryController::class, 'updatePersonal'])->name('categories.personal.update');
    Route::delete('/categories/personal/{category}', [CategoryController::class, 'destroyPersonal'])->name('categories.personal.destroy');
    Route::post('/categories/food', [CategoryController::class, 'storeFood'])->name('categories.food.store');
    Route::delete('/categories/food/{category}', [CategoryController::class, 'destroyFood'])->name('categories.food.destroy');
    Route::post('/categories/activity', [CategoryController::class, 'storeActivity'])->name('categories.activity.store');
    Route::delete('/categories/activity/{category}', [CategoryController::class, 'destroyActivity'])->name('categories.activity.destroy');
    Route::post('/categories/{type}/{id}/archive', [SettingController::class, 'archiveCategory'])->name('categories.archive');
    Route::get('/categories/{type}/{id}/move-preview', [CategoryController::class, 'movePreview'])->whereIn('type', ['expense', 'personal'])->whereNumber('id')->name('categories.move.preview');
    Route::post('/categories/{type}/{id}/move', [CategoryController::class, 'move'])->whereIn('type', ['expense', 'personal'])->whereNumber('id')->name('categories.move');
    Route::get('/categories/{type}/{id}/merge-preview', [CategoryController::class, 'mergePreview'])->whereIn('type', ['expense', 'personal'])->whereNumber('id')->name('categories.merge.preview');
    Route::post('/categories/{type}/{id}/merge', [CategoryController::class, 'merge'])->whereIn('type', ['expense', 'personal'])->whereNumber('id')->name('categories.merge');
    Route::post('/categories/{type}/{id}/bring-back', [CategoryController::class, 'bringBack'])->whereIn('type', ['expense', 'personal'])->whereNumber('id')->name('categories.bring-back');
    Route::post('/categories/{type}/moves/{auditLog}/undo', [CategoryController::class, 'undoMove'])->whereIn('type', ['expense', 'personal'])->name('categories.move.undo');

    Route::post('/options', [OptionController::class, 'store'])->name('options.store');
    Route::put('/options/{option}', [OptionController::class, 'update'])->name('options.update');
    Route::delete('/options/{option}', [OptionController::class, 'destroy'])->name('options.destroy');
    Route::post('/wallets', [WalletController::class, 'update'])->name('wallets.update');

    Route::get('/geo/search', [GeoController::class, 'search'])->name('geo.search');
    Route::get('/geo/route', [GeoController::class, 'route'])->name('geo.route');
    Route::get('/geo/reverse', [GeoController::class, 'reverse'])->name('geo.reverse');

    Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
    Route::get('/vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
    Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
    Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
    Route::get('/vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])->name('vehicles.edit');
    Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
    Route::post('/vehicles/{vehicle}/toggle-active', [VehicleController::class, 'toggleActive'])->name('vehicles.toggle-active');
    Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');
    Route::resource('family-members', FamilyMemberController::class)->except(['create', 'show', 'edit'])->names('family-members');

    Route::get('/food', [FoodController::class, 'index'])->name('food.index');
    Route::post('/food', [FoodController::class, 'store'])->name('food.store');
    Route::put('/food/{food}', [FoodController::class, 'update'])->name('food.update');
    Route::delete('/food/{food}', [FoodController::class, 'destroy'])->name('food.destroy');

    Route::get('/sleep', [SleepController::class, 'index'])->name('sleep.index');
    Route::post('/sleep', [SleepController::class, 'store'])->name('sleep.store');

    // Activities
    Route::get('/activities', [ActivityController::class, 'index'])->name('activities.index');
    Route::get('/activities/create', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('/activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::delete('/activities/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');

    // Scooter & Geolocation
    Route::get('/scooter', [ScooterController::class, 'index'])->name('scooter.index');
    Route::get('/scooter/create', [ScooterController::class, 'create'])->name('scooter.create');
    Route::get('/scooter/plan', [ScooterController::class, 'plan'])->name('scooter.plan');
    Route::get('/scooter/places', [SavedPlaceController::class, 'index'])->name('scooter.places.index');
    Route::post('/scooter/places', [SavedPlaceController::class, 'store'])->name('scooter.places.store');
    Route::put('/scooter/places/{place}', [SavedPlaceController::class, 'update'])->name('scooter.places.update');
    Route::delete('/scooter/places/{place}', [SavedPlaceController::class, 'destroy'])->name('scooter.places.destroy');
    Route::post('/scooter/plan', [ScooterController::class, 'storePlanned'])->name('scooter.plan.store');
    Route::get('/scooter/{trip}/edit', [ScooterController::class, 'edit'])->name('scooter.edit');
    Route::put('/scooter/{trip}', [ScooterController::class, 'update'])->name('scooter.update');
    Route::delete('/scooter/{trip}', [ScooterController::class, 'destroy'])->name('scooter.destroy');
    Route::post('/scooter/start', [ScooterController::class, 'startTrip'])->name('scooter.start');
    Route::post('/scooter/{trip}/end', [ScooterController::class, 'endTrip'])->name('scooter.end');

    // Petrol
    Route::post('/petrol/{petrol}/link-expense', [PetrolController::class, 'linkExpense'])->name('petrol.link-expense');
    Route::resource('petrol', PetrolController::class)->except(['create', 'show'])->names('petrol');

    // Odometer & Mileage Cycles
    Route::get('/odometer', [OdometerController::class, 'index'])->name('odometer.index');
    Route::post('/odometer', [OdometerController::class, 'store'])->name('odometer.store');
    Route::get('/odometer/{group}', [OdometerController::class, 'show'])->name('odometer.show');
    Route::put('/odometer/readings/{reading}', [OdometerController::class, 'updateReading'])->name('odometer.readings.update');
    Route::delete('/odometer/readings/{reading}', [OdometerController::class, 'destroyReading'])->name('odometer.readings.destroy');
    Route::put('/odometer/groups/{group}', [OdometerController::class, 'updateGroup'])->name('odometer.groups.update');
    Route::delete('/odometer/groups/{group}', [OdometerController::class, 'destroyGroup'])->name('odometer.groups.destroy');

    // Mistakes & Lessons
    Route::resource('mistakes', MistakeController::class)->names('mistakes');
    Route::resource('lessons', LessonController::class)->except(['show'])->names('lessons');

    // Notes
    Route::get('/notes', [NoteController::class, 'index'])->name('notes.index');
    Route::get('/notes/create', [NoteController::class, 'create'])->name('notes.create');
    Route::post('/notes/day', [NoteController::class, 'saveMyDay'])->name('notes.day');
    Route::post('/notes/sections', [NoteSectionController::class, 'store'])->name('note-sections.store');
    Route::put('/notes/sections/{section}', [NoteSectionController::class, 'update'])->name('note-sections.update');
    Route::delete('/notes/sections/{section}', [NoteSectionController::class, 'destroy'])->name('note-sections.destroy');
    Route::get('/notes/{note}/edit', [NoteController::class, 'edit'])->name('notes.edit');
    Route::get('/notes/{note}', [NoteController::class, 'show'])->whereNumber('note')->name('notes.show');
    Route::post('/notes/{note}/move', [NoteController::class, 'move'])->name('notes.move');
    Route::post('/notes', [NoteController::class, 'store'])->name('notes.store');
    Route::put('/notes/{note}', [NoteController::class, 'update'])->name('notes.update');
    Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->name('notes.destroy');
    Route::post('/notes/{note}/pin', [NoteController::class, 'togglePin'])->name('notes.pin');

    Route::get('/todos', [TodoController::class, 'index'])->name('todos.index');
    Route::get('/todos/create', [TodoController::class, 'create'])->name('todos.create');
    Route::post('/todos', [TodoController::class, 'store'])->name('todos.store');
    Route::get('/todos/{task}', [TodoController::class, 'show'])->name('todos.show');
    Route::get('/todos/{task}/edit', [TodoController::class, 'edit'])->name('todos.edit');
    Route::put('/todos/{task}', [TodoController::class, 'update'])->name('todos.update');
    Route::post('/todos/{task}/status', [TodoController::class, 'status'])->name('todos.status');
    Route::delete('/todos/{task}', [TodoController::class, 'destroy'])->name('todos.destroy');

    // Analytics
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/analytics/drilldown', [AnalyticsController::class, 'drilldown'])->name('analytics.drilldown');

    // Reports
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/make', [ReportController::class, 'make'])->name('reports.make');
    Route::get('/reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/reports/pdf/{list}', [ReportController::class, 'list'])->whereIn('list', array_keys(ReportService::PAGES))->name('reports.list');
    Route::get('/reports/export', [ReportController::class, 'exportCsv'])->name('reports.export');

    // Global Media Upload (Cloudinary)
    Route::post('/media/upload', [MediaUploadController::class, 'upload'])->name('media.upload');

    // Global Search
    Route::get('/search', [SearchController::class, 'search'])->name('search');

    // Settings
    Route::prefix('settings')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->name('settings.index');
        Route::get('/export/json', [SettingController::class, 'exportJson'])->name('settings.export.json');
        Route::get('/export/csv', [SettingController::class, 'exportCsv'])->name('settings.export.csv');
        Route::post('/profile', [SettingController::class, 'updateProfile'])->name('settings.profile');
        Route::post('/password', [SettingController::class, 'updatePassword'])->name('settings.password');
        Route::post('/system', [SettingController::class, 'updateSettings'])->name('settings.system');
        Route::post('/choices', [SettingController::class, 'updateChoices'])->name('settings.choices');
        Route::post('/income-close-out', [SettingController::class, 'updateIncomeCloseOut'])->name('settings.income-close-out');
        Route::post('/test-cloudinary', [SettingController::class, 'testCloudinary'])->name('settings.test-cloudinary');
        Route::post('/resync-friends', [SettingController::class, 'resyncFriends'])->name('settings.resync-friends');
        Route::get('/old-entries', [OldEntryFixController::class, 'index'])->name('old-entries.index');
        Route::get('/old-entries/preview', [OldEntryFixController::class, 'preview'])->name('old-entries.preview');
        Route::post('/old-entries/convert', [OldEntryFixController::class, 'convert'])->name('old-entries.convert');
        Route::post('/old-entries/{log}/undo', [OldEntryFixController::class, 'undo'])->name('old-entries.undo');
        Route::post('/custom-answer/{question}', [SettingController::class, 'saveCustomAnswer'])->name('settings.custom-answer');
        Route::post('/users', [SettingController::class, 'storeUser'])->name('settings.users')->middleware('role:Admin');
        Route::get('/permissions', [PermissionController::class, 'index'])->name('access.index')->middleware('role:Admin');
        Route::post('/permissions', [PermissionController::class, 'save'])->name('access.save')->middleware('role:Admin');
    });
});

// Fallback image route for storage files when public/storage symlink is missing in container
Route::get('/storage/{path}', function (string $path) {
    // Only serve files that really live inside storage/app/public (blocks ../ traversal to .env etc.)
    $publicRoot = realpath(storage_path('app/public'));
    $fullPath = realpath(storage_path('app/public/'.$path));

    if ($publicRoot === false || $fullPath === false || ! is_file($fullPath)
        || ! str_starts_with($fullPath, $publicRoot.DIRECTORY_SEPARATOR)) {
        abort(404);
    }

    return response()->file($fullPath);
})->where('path', '.*')->name('storage.public-fallback');
