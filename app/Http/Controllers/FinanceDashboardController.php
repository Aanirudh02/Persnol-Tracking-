<?php

namespace App\Http\Controllers;

use App\Models\CreditDebt;
use App\Models\Friend;
use App\Models\Setting;
use App\Services\FinanceHubService;
use App\Services\FinanceService;
use App\Services\FriendBalanceService;
use App\Services\SpendingLimitService;
use App\Services\WalletService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceDashboardController extends Controller
{
    /** The parts of the page that Settings → Dashboard shows or hides for everybody */
    public const SECTIONS = [
        'show_wallet_balances' => true,
        'show_total_expense' => true,
        'show_current_balance' => true,
        'show_expense_by_payment_type' => true,
        'show_expense_by_category' => true,
        'show_friend_overview' => true,
    ];

    public function index(
        Request $request,
        FinanceService $financeService,
        WalletService $walletService,
        FriendBalanceService $balanceService,
        FinanceHubService $hub,
        SpendingLimitService $spendingLimits
    ): View {
        $user = $request->user();
        $view = array_key_exists((string) $request->string('view'), FinanceHubService::VIEWS) ? (string) $request->string('view') : 'all';
        $picked = (string) $request->string('month');
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $picked) === 1 && $picked <= today()->format('Y-m') ? Carbon::parse($picked.'-01') : today()->startOfMonth();
        $stats = $financeService->getMonthlyStats($user->id, $month->year, $month->month);
        $weeklyStats = $financeService->getWeeklyStats($user->id);

        $friends = Friend::query()
            ->where('user_id', $user->id)
            ->with(['friendSplits', 'creditDebts.payments', 'settlements'])
            ->get();

        $friendBalances = [];
        $totalOwedToMe = 0;
        $totalIOwe = 0;

        foreach ($friends as $friend) {
            $balance = $balanceService->forFriend($friend);
            $friendBalances[] = [
                'friend' => $friend,
                'balance' => $balance,
            ];

            if ($balance['net'] > 0) {
                $totalOwedToMe += $balance['net'];
            } elseif ($balance['net'] < 0) {
                $totalIOwe += abs($balance['net']);
            }
        }

        $wallets = $walletService->displayWallets($user->id);
        $currentBalance = $walletService->currentBalanceTotal($user->id);
        $openCredits = (float) CreditDebt::query()->where('user_id', $user->id)->where('type', 'credit')->get()->sum(fn ($item) => $item->remaining());
        $openDebts = (float) CreditDebt::query()->where('user_id', $user->id)->where('type', 'debt')->get()->sum(fn ($item) => $item->remaining());

        $sections = array_merge(self::SECTIONS, Setting::getVal('finance_dashboard_sections', []));

        $spent = $hub->month($user->id, $view, $month);
        $next = $hub->next($user->id, $view, $currentBalance);
        $attention = $hub->attention($user->id, $view, $next, $totalOwedToMe, $totalIOwe);

        // Shown only in the running month, by book: normal, personal
        $limits = collect(array_keys(SpendingLimitService::BOOKS))
            ->filter(fn (string $book): bool => in_array($view, ['all', $book], true) && $month->isSameMonth(today()))
            ->mapWithKeys(fn (string $book): array => [$book => [
                'all' => $spendingLimits->status($user->id, [], $book),
                'categories' => $spendingLimits->categoryStatus($user->id, $book),
            ]]);

        // How last week and last month went, until closed
        $limitResults = $limits->keys()->flatMap(fn (string $book): array => $spendingLimits->results($user->id, $book)->all());

        return view('finance.index', compact(
            'view',
            'limitResults',
            'limits',
            'month',
            'spent',
            'next',
            'attention',
            'stats',
            'weeklyStats',
            'friendBalances',
            'totalOwedToMe',
            'totalIOwe',
            'wallets',
            'currentBalance',
            'openCredits',
            'openDebts',
            'sections'
        ));
    }
}
