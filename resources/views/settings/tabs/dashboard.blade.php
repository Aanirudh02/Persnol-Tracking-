<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Finance Dashboard</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Choose which sections show on the finance dashboard. This counts for everybody.</p>
            </div>
            <form action="{{ route('settings.system') }}" method="POST" class="p-6 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                @csrf
                @foreach([
                    'show_wallet_balances' => 'Wallet balances',
                    'show_total_expense' => 'Total expense card',
                    'show_current_balance' => 'Current balance card',
                    'show_expense_by_payment_type' => 'Expense by payment type',
                    'show_expense_by_category' => 'Expense by category',
                    'show_friend_overview' => 'Friend overview',
                ] as $key => $label)
                    <label class="flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 px-3 py-3 text-slate-800 dark:text-slate-200">
                        <input type="hidden" name="finance_dashboard_sections[{{ $key }}]" value="0">
                        <input type="checkbox" name="finance_dashboard_sections[{{ $key }}]" value="1" @checked($financeDashboardSections[$key] ?? false)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach

                <div class="sm:col-span-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <label class="flex items-center gap-3 rounded-xl border border-pink-200 dark:border-pink-900 bg-pink-50/60 dark:bg-pink-950/40 p-3.5 text-slate-900 dark:text-white cursor-pointer">
                        <input type="hidden" name="show_personal_expenses_in_dashboard" value="0">
                        <input type="checkbox" name="show_personal_expenses_in_dashboard" value="1" @checked($showPersonalInDashboard)>
                        <div>
                            <span class="font-bold text-xs text-pink-700 dark:text-pink-300">Show Personal Expenses in Main Dashboard</span>
                            <span class="block text-[10px] text-slate-500 dark:text-slate-400">By default, personal & family expenses stay separate and hidden from dashboard totals. Enable this if you want them included.</span>
                        </div>
                    </label>
                </div>

                <div class="sm:col-span-2">
                    <label class="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/50 p-3.5 text-slate-900 dark:text-white cursor-pointer">
                        <input type="hidden" name="allow_statement_deletion" value="0">
                        <input type="checkbox" name="allow_statement_deletion" value="1" @checked($allowStatementDeletion)>
                        <div>
                            <span class="font-bold text-xs text-slate-900 dark:text-white">Allow Statement Deletion</span>
                            <span class="block text-[10px] text-slate-500 dark:text-slate-400">Enabled by default. If disabled, delete buttons are hidden across statements to prevent accidental deletion.</span>
                        </div>
                    </label>
                </div>

                <button class="sm:col-span-2 rounded-xl bg-slate-900 dark:bg-slate-800 py-2.5 font-semibold text-white">Save dashboard settings</button>
            </form>
        </div>
