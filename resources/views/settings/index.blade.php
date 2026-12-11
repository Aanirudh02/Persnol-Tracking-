<x-app-layout title="Settings">
    <div class="space-y-8">
        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Settings</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Manage your profile, security, and system preferences.</p>
            </div>
            <div>
                <form action="{{ route('settings.resync-friends') }}" method="POST" onsubmit="return confirm('Run one-time friend transaction & split resync now?');">
                    @csrf
                    @if(!empty($friendsResyncedAt))
                        <button type="button" disabled class="inline-flex items-center gap-2 px-4 py-2 bg-slate-100 dark:bg-slate-800 text-slate-400 dark:text-slate-500 rounded-xl text-xs font-semibold cursor-not-allowed border border-slate-200 dark:border-slate-700 shadow-sm" title="Already resynced on {{ $friendsResyncedAt }}">
                            <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span>Friends Resynced</span>
                            <span class="text-[10px] text-slate-400">({{ \Carbon\Carbon::parse($friendsResyncedAt)->diffForHumans() }})</span>
                        </button>
                    @else
                        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-semibold shadow-md shadow-indigo-500/20 transition active:scale-95">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span>Resync Friends</span>
                        </button>
                    @endif
                </form>
            </div>
        </div>

        @if(session('resync_output'))
            <div class="p-4 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 text-xs font-mono overflow-x-auto shadow-inner">
                <div class="flex items-center justify-between pb-2 mb-2 border-b border-slate-800 text-slate-400 font-sans text-xs">
                    <span class="font-bold text-emerald-400">Resync Execution Report</span>
                    <span>Just now</span>
                </div>
                <pre class="whitespace-pre-wrap">{{ session('resync_output') }}</pre>
            </div>
        @endif

        <a href="{{ route('old-entries.index') }}" id="old-entries" class="flex items-center justify-between gap-4 rounded-2xl border border-teal-200 bg-teal-50 p-5 shadow-sm hover:bg-teal-100">
            <div>
                <h2 class="text-base font-bold text-teal-950">↩ Fix old entries</h2>
                <p class="mt-1 text-xs leading-5 text-teal-800">"Change" or "returned money" recorded as income, or money handed back recorded as a voluntary expense? Convert them to change, paid back, refund or given back, one by one. The cash register closing stays the same and every fix can be undone.</p>
            </div>
            <span class="text-sm font-semibold text-teal-800">Open →</span>
        </a>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-bold text-emerald-950">Full data backup</h2>
                        <p class="mt-1 text-xs leading-5 text-emerald-800">Download your personal records as portable JSON. Passwords, sessions, and secrets are excluded.</p>
                    </div>
                    <span class="text-xl">↓</span>
                </div>
                <a href="{{ route('settings.export.json') }}" class="mt-4 inline-flex rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-800">Download JSON backup</a>
            </div>

            <div class="rounded-2xl border border-sky-200 bg-sky-50 p-5 shadow-sm">
                <div>
                    <h2 class="text-base font-bold text-sky-950">Excel-friendly exports</h2>
                    <p class="mt-1 text-xs leading-5 text-sky-800">CSV files open directly in Excel and contain one module at a time.</p>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach(['expenses' => 'Expenses', 'income' => 'Income', 'petrol' => 'Petrol', 'friends' => 'Friends', 'notes' => 'Notes', 'trips' => 'Trips'] as $module => $label)
                        <a href="{{ route('settings.export.csv', ['module' => $module]) }}" class="rounded-xl border border-sky-200 bg-white px-3 py-2 text-xs font-semibold text-sky-800 transition hover:bg-sky-100">{{ $label }} CSV</a>
                    @endforeach
                </div>
            </div>

            <!-- Cloudinary Tester -->
            <div class="rounded-2xl border border-purple-200 bg-gradient-to-br from-purple-50 to-indigo-50/50 p-5 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-bold text-purple-950 flex items-center gap-1.5">
                            <span>☁️</span> Cloudinary Service
                        </h2>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-purple-200 text-purple-800">
                            {{ config('services.cloudinary.cloud_name') ? 'Configured' : 'Not Set' }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs leading-5 text-purple-800">
                        Cloud: <strong class="font-mono text-purple-950">{{ config('services.cloudinary.cloud_name', 'None') }}</strong> · Folder: <span class="font-mono">{{ config('services.cloudinary.folder', 'odometer') }}</span>
                    </p>
                    <p class="text-[11px] text-purple-600 mt-0.5">Test real API connection and sample upload.</p>
                </div>
                <form action="{{ route('settings.test-cloudinary') }}" method="POST" class="mt-4">
                    @csrf
                    <button type="submit" class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl bg-purple-700 px-4 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-purple-800 active:scale-95 cursor-pointer">
                        <span>⚡</span> Test Cloudinary Upload
                    </button>
                </form>
            </div>
        </div>

        <!-- Profile Section -->
        <div id="profile" class="scroll-mt-20 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    Profile Information
                </h2>
            </div>
            <form action="{{ route('settings.profile') }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label for="name" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Full Name</label>
                        <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="email" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Email</label>
                        <input type="email" name="email" id="email" value="{{ old('email', $user->email) }}" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="phone" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Phone Number</label>
                        <input type="text" name="phone" id="phone" value="{{ old('phone', $user->phone) }}" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="timezone" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Timezone</label>
                        <select name="timezone" id="timezone" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition">
                            <option value="Asia/Kolkata" {{ $user->timezone === 'Asia/Kolkata' ? 'selected' : '' }}>Asia/Kolkata (IST)</option>
                            <option value="UTC" {{ $user->timezone === 'UTC' ? 'selected' : '' }}>UTC</option>
                            <option value="America/New_York" {{ $user->timezone === 'America/New_York' ? 'selected' : '' }}>America/New_York (EST)</option>
                            <option value="Europe/London" {{ $user->timezone === 'Europe/London' ? 'selected' : '' }}>Europe/London (GMT)</option>
                        </select>
                    </div>
                    <div>
                        <label for="currency" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Currency</label>
                        <select name="currency" id="currency" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition">
                            <option value="INR" {{ $user->currency === 'INR' ? 'selected' : '' }}>₹ INR</option>
                            <option value="USD" {{ $user->currency === 'USD' ? 'selected' : '' }}>$ USD</option>
                            <option value="EUR" {{ $user->currency === 'EUR' ? 'selected' : '' }}>€ EUR</option>
                            <option value="GBP" {{ $user->currency === 'GBP' ? 'selected' : '' }}>£ GBP</option>
                        </select>
                    </div>
                    <div>
                        <label for="profile_photo" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Profile Photo</label>
                        <input type="file" name="profile_photo" id="profile_photo" accept="image/*" class="w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-950/50 dark:file:text-indigo-300 hover:file:bg-indigo-100 dark:hover:file:bg-indigo-900/50 transition" />
                        @if($user->profile_photo)
                            <div class="mt-3 flex items-center gap-3">
                                <button type="button" onclick="window.openImageModal(@js($user->profilePhotoUrl()), @js($user->name), 'Profile photo')" title="View full photo" class="shrink-0 rounded-full ring-4 ring-indigo-50 transition hover:scale-105 cursor-pointer">
                                    <img src="{{ $user->profilePhotoUrl() }}" alt="Profile Photo" class="w-20 h-20 rounded-full object-cover border border-indigo-200">
                                </button>
                                <span class="text-xs text-slate-500">Current profile photo — tap to view</span>
                            </div>
                        @endif
                        <label class="mt-3 flex items-center gap-2 cursor-pointer select-none">
                            <input type="hidden" name="use_photo_as_logo" value="0">
                            <input type="checkbox" name="use_photo_as_logo" value="1" @checked(old('use_photo_as_logo', data_get($user->preferences, 'use_photo_as_logo', false))) class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-xs font-medium text-slate-700 dark:text-slate-300">Use profile photo as app logo (phone home-screen icon)</span>
                        </label>
                        <div class="mt-3">
                            <label for="app_logo" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Separate app logo (used when the option above is off)</label>
                            <input type="file" name="app_logo" id="app_logo" accept="image/*" class="w-full text-sm text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 transition" />
                            @if(data_get($user->preferences, 'app_logo'))
                                <div class="mt-2 flex items-center gap-2">
                                    <img src="{{ \App\Services\CloudinaryService::url(data_get($user->preferences, 'app_logo')) }}" alt="App logo" class="w-12 h-12 rounded-xl object-cover border border-slate-200">
                                    <span class="text-xs text-slate-500">Current app logo</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="pt-2">
                    <button type="submit" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-md shadow-indigo-500/20 transition active:scale-95">Save Profile</button>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Sleep & wake reminders</h2>
                <p class="text-sm text-slate-500 mt-1">Morning (default 7:00–9:00): ask last night's sleep + wake time. Night (default 8:50–10:00 PM): sleep reminder.</p>
            </div>
            <form action="{{ route('settings.system') }}" method="POST" class="p-6 grid grid-cols-2 gap-4 text-sm">
                @csrf
                @php $flat = ($settings ?? collect())->flatten(1)->keyBy('key'); @endphp
                <div>
                    <label class="font-semibold text-slate-700">Morning start</label>
                    <input type="time" name="morning_prompt_start" value="{{ $flat['morning_prompt_start']->value ?? '07:00' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="font-semibold text-slate-700">Morning end</label>
                    <input type="time" name="morning_prompt_end" value="{{ $flat['morning_prompt_end']->value ?? '09:00' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="font-semibold text-slate-700">Night start</label>
                    <input type="time" name="night_prompt_start" value="{{ $flat['night_prompt_start']->value ?? '20:50' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <div>
                    <label class="font-semibold text-slate-700">Night end</label>
                    <input type="time" name="night_prompt_end" value="{{ $flat['night_prompt_end']->value ?? '22:00' }}" class="w-full mt-1 px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-xl">
                </div>
                <button class="col-span-2 py-2.5 rounded-xl bg-slate-900 text-white font-semibold">Save reminder windows</button>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Wallets & balances</h2>
                <p class="text-sm text-slate-500 mt-1">Each active payment method can have its own opening balance and current wallet calculation.</p>
            </div>
            <div class="p-6 space-y-4">
                @foreach($wallets ?? [] as $wallet)
                    <form action="{{ route('wallets.update') }}" method="POST" class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm items-end border border-slate-100 rounded-xl p-4">
                        @csrf
                        <input type="hidden" name="payment_method" value="{{ $wallet->payment_method }}">
                        <div class="sm:col-span-4 font-bold text-slate-900">{{ $wallet->payment_method }}</div>
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_enabled" value="1" @checked($wallet->is_enabled)> Enable</label>
                        <div>
                            <label class="text-xs font-semibold text-slate-600">Opening ₹</label>
                            <input type="number" step="0.01" name="opening_balance" value="{{ $wallet->opening_balance }}" class="w-full mt-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-slate-600">As of</label>
                            <input type="date" name="opening_as_of" value="{{ optional($wallet->opening_as_of)->toDateString() ?? date('Y-m-d') }}" class="w-full mt-1 px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl">
                        </div>
                        <button class="px-3 py-2 rounded-xl bg-slate-900 text-white font-semibold">Save</button>
                    </form>
                @endforeach
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Payment Types</h2>
                <p class="text-sm text-slate-500 mt-1">Manage the dynamic payment methods used across expenses, credits, payments, and dashboard totals.</p>
            </div>
            <div class="p-6 space-y-4">
                <form action="{{ route('options.store') }}" method="POST" class="flex gap-2">
                    @csrf
                    <input type="hidden" name="type" value="payment_method">
                    <input type="text" name="name" required placeholder="New payment method..." class="flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Add</button>
                </form>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach($paymentMethods as $method)
                        <div class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 text-sm">
                            <div>
                                <span class="font-medium text-slate-800">{{ $method['name'] }}</span>
                                @if($method['is_system'])
                                    <span class="ml-2 text-[10px] text-slate-400">System</span>
                                @endif
                            </div>
                            @if(!$method['is_system'])
                                <form action="{{ route('options.destroy', $method['id']) }}" method="POST" onsubmit="return confirm('Delete this payment method?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Expense Classifications</h2>
                <p class="text-sm text-slate-500 mt-1">Manage dynamic classification tags (e.g. Necessary, Unnecessary, Luxury, Emergency) used on the dedicated classification page.</p>
            </div>
            <div class="p-6 space-y-4">
                <form action="{{ route('options.store') }}" method="POST" class="flex gap-2">
                    @csrf
                    <input type="hidden" name="type" value="expense_classification">
                    <input type="text" name="name" required placeholder="New classification tag (e.g. Fixed, Variable)..." class="flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-sm">
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Add</button>
                </form>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach($expenseClassifications as $cls)
                        <div class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 text-sm">
                            <div class="flex items-center gap-2">
                                <span class="w-3 h-3 rounded-full flex-shrink-0" style="background-color: {{ $cls['color'] ?? '#6366f1' }}"></span>
                                <span class="font-medium text-slate-800">{{ $cls['name'] }}</span>
                                @if(!empty($cls['is_system']))
                                    <span class="ml-2 text-[10px] text-slate-400">System</span>
                                @endif
                            </div>
                            @if(empty($cls['is_system']))
                                <form action="{{ route('options.destroy', $cls['id']) }}" method="POST" onsubmit="return confirm('Delete this classification?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Finance Dashboard</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Choose which sections show on the finance dashboard.</p>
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

        @php
            $categoryTree = app(\App\Services\CategoryTreeService::class);
            $mainChoices = fn ($categories) => $categories
                ->filter(fn ($category) => $category->parent_id === null && ! $category->is_archived && ! $categoryTree->isProtected($category))
                ->values();
            $expenseMainCategories = $mainChoices($expenseCategories);
            $personalMainCategories = $mainChoices($personalExpenseCategories);
        @endphp

        @if(session('category_move_undo'))
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-3 text-xs text-amber-900">
                <span>{{ session('success') }}</span>
                <form action="{{ route('categories.move.undo', ['type' => session('category_move_undo.type'), 'auditLog' => session('category_move_undo.log')]) }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-xl bg-amber-600 hover:bg-amber-700 px-4 py-2 font-bold text-white cursor-pointer">Undo this move</button>
                </form>
            </div>
        @endif

        <!-- Expense Categories Management -->
        <div id="expense-categories" class="scroll-mt-20 bg-white dark:bg-slate-900 rounded-2xl border border-indigo-100 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <span>💸</span> Dynamic Expense Categories
                </h2>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Money buckets for normal expenses (Food, Snacks, Petrol...). Categories that already have expenses cannot be deleted, archive them instead.</p>
            </div>
            <div class="p-6 space-y-4">
                <form action="{{ route('categories.expense.store') }}" method="POST" class="flex flex-wrap sm:flex-nowrap gap-2 items-center">
                    @csrf
                    <input type="text" name="name" required maxlength="80" placeholder="Category name (e.g. Groceries, Rent)..." class="flex-1 min-w-0 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                    <select name="parent_id" title="Add as a main category, or as a subcategory under one" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <option value="">Main category</option>
                        @foreach($expenseMainCategories as $mainCategory)
                            <option value="{{ $mainCategory->id }}">Under {{ $mainCategory->name }}</option>
                        @endforeach
                    </select>
                    <input type="color" name="color" value="#6366f1" title="Category Color" class="h-10 w-12 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 p-1 cursor-pointer">
                    <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition whitespace-nowrap cursor-pointer">
                        + Add Category
                    </button>
                </form>

                @include('settings._category_tree', [
                    'categories' => $expenseCategories,
                    'type' => 'expense',
                    'countField' => 'expenses_count',
                    'editFunction' => 'openEditExpenseCatModal',
                    'destroyRoute' => 'categories.expense.destroy',
                ])
            </div>
        </div>

        <!-- Edit Expense Category Modal -->
        <div id="edit-expense-cat-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target === this) closeEditExpenseCatModal()">
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-sm w-full border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 class="font-bold text-base text-slate-900 dark:text-white">Edit Expense Category</h3>
                    <button type="button" onclick="closeEditExpenseCatModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>
                <form id="edit-expense-cat-form" action="" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit-expense-cat-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Category Name</label>
                        <input type="text" name="name" id="edit-expense-cat-name" required maxlength="80" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label for="edit-expense-cat-color" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Color Theme</label>
                        <input type="color" name="color" id="edit-expense-cat-color" class="h-10 w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 p-1 cursor-pointer">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" onclick="closeEditExpenseCatModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition cursor-pointer">Update Category</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openEditExpenseCatModal(id, name, color) {
                document.getElementById('edit-expense-cat-form').action = @js(url('/categories/expense')) + '/' + id;
                document.getElementById('edit-expense-cat-name').value = name;
                document.getElementById('edit-expense-cat-color').value = color || '#6366f1';
                document.getElementById('edit-expense-cat-modal').classList.remove('hidden');
            }
            function closeEditExpenseCatModal() {
                document.getElementById('edit-expense-cat-modal').classList.add('hidden');
            }
        </script>

        <!-- Personal Expense Categories Management -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-pink-100 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                        <span>🛍️</span> Dynamic Personal Expense Categories
                    </h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Manage categories for family, hotel, shopping, tour, and personal spending.</p>
                </div>
            </div>
            <div class="p-6 space-y-4">
                <form action="{{ route('categories.personal.store') }}" method="POST" class="flex flex-wrap sm:flex-nowrap gap-2 items-center">
                    @csrf
                    <input type="text" name="name" required placeholder="Category name (e.g. Tour, Hotel, Family)..." class="flex-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                    <select name="parent_id" title="Add as a main category, or as a subcategory under one" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <option value="">Main category</option>
                        @foreach($personalMainCategories as $mainCategory)
                            <option value="{{ $mainCategory->id }}">Under {{ $mainCategory->name }}</option>
                        @endforeach
                    </select>
                    <input type="color" name="color" value="#ec4899" title="Category Color" class="h-10 w-12 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 p-1 cursor-pointer">
                    <button type="submit" style="background-color: #db2777; color: #ffffff;" class="rounded-xl bg-pink-600 hover:bg-pink-700 px-5 py-2.5 text-xs font-bold text-white shadow-sm transition whitespace-nowrap cursor-pointer">
                        + Add Category
                    </button>
                </form>

                @include('settings._category_tree', [
                    'categories' => $personalExpenseCategories,
                    'type' => 'personal',
                    'countField' => 'personal_expenses_count',
                    'editFunction' => 'openEditPersonalCatModal',
                    'destroyRoute' => 'categories.personal.destroy',
                ])
            </div>
        </div>

        <!-- Edit Personal Category Modal -->
        <div id="edit-personal-cat-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target === this) closeEditPersonalCatModal()">
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-sm w-full border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 class="font-bold text-base text-slate-900 dark:text-white">Edit Category</h3>
                    <button type="button" onclick="closeEditPersonalCatModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>
                <form id="edit-personal-cat-form" action="" method="POST" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Category Name</label>
                        <input type="text" name="name" id="edit-personal-cat-name" required class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Color Theme</label>
                        <input type="color" name="color" id="edit-personal-cat-color" class="h-10 w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 p-1 cursor-pointer">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" onclick="closeEditPersonalCatModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                        <button type="submit" style="background-color: #db2777; color: #ffffff;" class="px-5 py-2.5 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold shadow-sm transition cursor-pointer">
                            Update Category
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openEditPersonalCatModal(id, name, color) {
                document.getElementById('edit-personal-cat-form').action = '/categories/personal/' + id;
                document.getElementById('edit-personal-cat-name').value = name;
                document.getElementById('edit-personal-cat-color').value = color || '#ec4899';
                document.getElementById('edit-personal-cat-modal').classList.remove('hidden');
            }
            function closeEditPersonalCatModal() {
                document.getElementById('edit-personal-cat-modal').classList.add('hidden');
            }
        </script>

        <!-- Move Category Modal (normal and personal) -->
        <div id="move-cat-modal" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target === this) closeMoveCategoryModal()">
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 max-w-md w-full border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4" onclick="event.stopPropagation()">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 class="font-bold text-base text-slate-900 dark:text-white">Move <span id="move-cat-name"></span></h3>
                    <button type="button" onclick="closeMoveCategoryModal()" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>
                <form id="move-cat-form" action="" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="move-cat-parent" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Move to</label>
                        <select name="parent_id" id="move-cat-parent" onchange="previewCategoryMove()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white"></select>
                    </div>
                    <div id="move-cat-preview" class="hidden rounded-2xl border px-4 py-3 text-xs leading-relaxed"></div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button type="button" onclick="closeMoveCategoryModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                        <button type="submit" id="move-cat-confirm" disabled class="px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold shadow-sm transition cursor-pointer">Confirm move</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            const categoryMainChoices = {
                expense: @js($expenseMainCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()),
                personal: @js($personalMainCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()),
            };
            let categoryMoveState = null;

            function openMoveCategoryModal(type, id, name, parentId, childCount) {
                categoryMoveState = { type, id, parentId };
                document.getElementById('move-cat-name').textContent = name;
                document.getElementById('move-cat-form').action = @js(url('/categories')) + '/' + type + '/' + id + '/move';

                const select = document.getElementById('move-cat-parent');
                select.innerHTML = '';
                select.add(new Option('— Choose where to move it —', '__none'));
                if (parentId !== null) {
                    select.add(new Option('Make it a main category', ''));
                }
                categoryMainChoices[type]
                    .filter((choice) => choice.id !== id && choice.id !== parentId)
                    .forEach((choice) => select.add(new Option('Under ' + choice.name + (childCount > 0 ? ' (its ' + childCount + ' subcategories come along)' : ''), choice.id)));

                document.getElementById('move-cat-preview').classList.add('hidden');
                document.getElementById('move-cat-confirm').disabled = true;
                document.getElementById('move-cat-modal').classList.remove('hidden');
            }

            function closeMoveCategoryModal() {
                document.getElementById('move-cat-modal').classList.add('hidden');
            }

            async function previewCategoryMove() {
                const select = document.getElementById('move-cat-parent');
                const box = document.getElementById('move-cat-preview');
                const confirmButton = document.getElementById('move-cat-confirm');
                confirmButton.disabled = true;
                if (select.value === '__none') {
                    box.classList.add('hidden');
                    return;
                }

                const { type, id } = categoryMoveState;
                const url = @js(url('/categories')) + '/' + type + '/' + id + '/move-preview?parent_id=' + encodeURIComponent(select.value);
                box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-slate-200 bg-slate-50 text-slate-600';
                box.textContent = 'Checking…';

                try {
                    const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const data = await response.json();
                    if (!response.ok) {
                        box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-rose-200 bg-rose-50 text-rose-700';
                        box.textContent = data.error || data.message || 'This move is not allowed.';
                        return;
                    }

                    const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(data.expense_total);
                    const parts = [
                        '⚠ ' + data.category + ' has ' + data.expense_count + ' expense' + (data.expense_count === 1 ? '' : 's') + ' (' + money + ')'
                            + (data.subcategories.length ? ', subcategories ' + data.subcategories.join(', ') : '')
                            + ' and appears in ' + data.statement_count + ' saved statement' + (data.statement_count === 1 ? '' : 's') + '.',
                        'After the move: ' + data.result + '.',
                        data.new_parent
                            ? 'Totals, filters, statements and the tally will count it under ' + data.new_parent + '. Expenses keep their category; nothing is deleted.'
                            : 'It will be counted on its own again.',
                        'Saved statements keep the same items and totals; only the names change. You can undo this.',
                    ];
                    box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-amber-200 bg-amber-50 text-amber-900 space-y-1';
                    box.innerHTML = '';
                    parts.forEach((text) => { const line = document.createElement('p'); line.textContent = text; box.append(line); });
                    confirmButton.disabled = false;
                } catch (error) {
                    box.className = 'rounded-2xl border px-4 py-3 text-xs leading-relaxed border-rose-200 bg-rose-50 text-rose-700';
                    box.textContent = 'Could not check this move. Please try again.';
                }
            }
        </script>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Food Expense Mapping</h2>
                <p class="text-sm text-slate-500 mt-1">Use explicit categories for auto-created food and snack expenses instead of name-based guesses.</p>
            </div>
            <form action="{{ route('settings.system') }}" method="POST" class="p-6 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                @csrf
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Food default expense category</label>
                    <select name="food_default_expense_category_id" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                        <option value="">None</option>
                        @foreach($expenseCategories as $cat)
                            <option value="{{ $cat->id }}" @selected((string) $foodDefaultExpenseCategoryId === (string) $cat->id)>{{ $cat->option_label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Snack default expense category</label>
                    <select name="snack_default_expense_category_id" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5">
                        <option value="">None</option>
                        @foreach($expenseCategories as $cat)
                            <option value="{{ $cat->id }}" @selected((string) $snackDefaultExpenseCategoryId === (string) $cat->id)>{{ $cat->option_label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="sm:col-span-2 rounded-xl bg-slate-900 py-2.5 font-semibold text-white">Save food mapping</button>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900">Archive categories</h2>
                <p class="text-sm text-slate-500">Archived stay assignable but excluded from totals (expenses & money received).</p>
            </div>
            <div class="p-6 grid sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <h3 class="font-bold mb-2">Expenses</h3>
                    @foreach($expenseCategories ?? [] as $cat)
                        <div class="flex items-center justify-between py-1.5 border-b border-slate-50">
                            <span>{{ $cat->option_label }} @if($cat->is_archived)<span class="text-xs text-slate-400">Archived</span>@endif</span>
                            @if(($cat->user_id && (int) $cat->user_id === auth()->id()) || auth()->user()->isAdmin())
                            <form action="{{ route('categories.archive', ['type' => 'expense', 'id' => $cat->id]) }}" method="POST">@csrf
                                <button class="text-xs font-semibold text-slate-600 hover:underline">{{ $cat->is_archived ? 'Unarchive' : 'Archive' }}</button>
                            </form>
                            @else
                                <span class="text-xs text-slate-400">Shared</span>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div>
                    <h3 class="font-bold mb-2">Money received</h3>
                    @foreach($incomeCategories ?? [] as $cat)
                        <div class="flex items-center justify-between py-1.5 border-b border-slate-50">
                            <span>{{ $cat->name }} @if($cat->is_archived)<span class="text-xs text-slate-400">Archived</span>@endif</span>
                            @if(($cat->user_id && (int) $cat->user_id === auth()->id()) || auth()->user()->isAdmin())
                            <form action="{{ route('categories.archive', ['type' => 'income', 'id' => $cat->id]) }}" method="POST">@csrf
                                <button class="text-xs font-semibold text-slate-600 hover:underline">{{ $cat->is_archived ? 'Unarchive' : 'Archive' }}</button>
                            </form>
                            @else
                                <span class="text-xs text-slate-400">Shared</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Change Password Section -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Change Password
                </h2>
            </div>
            <form action="{{ route('settings.password') }}" method="POST" class="p-6 space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    <div>
                        <label for="current_password" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Current Password</label>
                        <input type="password" name="current_password" id="current_password" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="password" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">New Password</label>
                        <input type="password" name="password" id="password" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                    <div>
                        <label for="password_confirmation" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Confirm New Password</label>
                        <input type="password" name="password_confirmation" id="password_confirmation" required class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                    </div>
                </div>
                <div class="pt-2">
                    <button type="submit" class="px-6 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-sm font-semibold shadow-md shadow-amber-500/20 transition active:scale-95">Update Password</button>
                </div>
            </form>
        </div>

        <!-- Custom Security Questions -->
        @if($customQuestions->count())
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Security Questions
                </h2>
            </div>
            <div class="p-6 space-y-4">
                @foreach($customQuestions as $question)
                    <form action="{{ route('settings.custom-answer', $question) }}" method="POST" class="flex flex-col sm:flex-row gap-3 items-end">
                        @csrf
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">{{ $question->question }}</label>
                            <input type="text" name="answer" placeholder="Your answer (encrypted)" value="{{ $question->answers->first()?->decrypted_answer ?? '' }}" class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                        </div>
                        <button type="submit" class="px-5 py-2.5 bg-purple-600 hover:bg-purple-700 text-white rounded-xl text-xs font-semibold transition active:scale-95">Save</button>
                    </form>
                @endforeach
            </div>
        </div>
        @endif

        <!-- Admin: User Management -->
        @if(auth()->user()->isAdmin())
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    User Management
                </h2>
            </div>
            <div class="p-6">
                <!-- Existing Users -->
                @if(is_countable($users) && count($users))
                <div class="mb-6 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider border-b border-slate-100 dark:border-slate-800">
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Email</th>
                                <th class="pb-3 pr-4">Role</th>
                                <th class="pb-3">Joined</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($users as $u)
                            <tr>
                                <td class="py-3 pr-4 font-medium text-slate-900 dark:text-white">{{ $u->name }}</td>
                                <td class="py-3 pr-4 text-slate-600 dark:text-slate-400">{{ $u->email }}</td>
                                <td class="py-3 pr-4"><span class="px-2.5 py-1 rounded-lg bg-indigo-100 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 text-xs font-semibold">{{ $u->roles->first()?->name ?? 'None' }}</span></td>
                                <td class="py-3 text-slate-500 dark:text-slate-400">{{ $u->created_at->format('M d, Y') }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif

                <!-- Add New User -->
                <div class="border-t border-slate-100 dark:border-slate-800 pt-5">
                    <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-200 mb-4">Add New User</h3>
                    <form action="{{ route('settings.users') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                        @csrf
                        <input type="text" name="name" placeholder="Name" required class="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                        <input type="email" name="email" placeholder="Email" required class="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                        <input type="text" name="phone" placeholder="Phone (optional)" class="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                        <input type="password" name="password" placeholder="Password" required class="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition" />
                        <div class="flex gap-3">
                            <select name="role" required class="flex-1 px-4 py-2.5 bg-slate-50 dark:bg-slate-800/80 border border-slate-300 dark:border-slate-700 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-white transition">
                                @foreach($roles as $role)
                                    <option value="{{ $role->name }}">{{ $role->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-semibold transition active:scale-95 whitespace-nowrap">Add User</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endif

        <!-- Audit Log -->
        @if($auditLogs->count())
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    Recent Audit Log
                </h2>
            </div>
            <div class="p-6 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider border-b border-slate-100 dark:border-slate-800">
                            <th class="pb-3 pr-4">User</th>
                            <th class="pb-3 pr-4">Action</th>
                            <th class="pb-3 pr-4">Target</th>
                            <th class="pb-3 pr-4">Reason</th>
                            <th class="pb-3">Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach($auditLogs as $log)
                        <tr>
                            <td class="py-3 pr-4 text-slate-900 dark:text-white font-medium">{{ $log->user?->name ?? 'System' }}</td>
                            <td class="py-3 pr-4"><span class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-medium text-slate-700 dark:text-slate-300">{{ $log->action }}</span></td>
                            <td class="py-3 pr-4 text-slate-600 dark:text-slate-400 text-xs">{{ ucfirst($log->module) }} #{{ $log->record_id }}</td>
                            <td class="py-3 pr-4 text-slate-600 dark:text-slate-400 text-xs">{{ $log->reason ?: '—' }}</td>
                            <td class="py-3 text-slate-500 dark:text-slate-400 text-xs">{{ $log->created_at->diffForHumans() }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        <!-- Category Management -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-lg font-semibold text-slate-900 flex items-center gap-2">
                    🏷️ Manage Categories
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">Expense categories = money buckets (Food, Snacks, Petrol). Food/Snack categories = meal type on each item (Dinner, Tea/Coffee). Sub-items inherit the parent expense category — do not re-pick it.</p>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                <!-- Food Categories -->
                <div>
                    <h3 class="text-sm font-bold text-slate-700 mb-1">🍔 Food / Snack Categories</h3>
                    <p class="text-[10px] text-slate-400 mb-3">Meal types for what you ate (Dinner, Tea/Coffee, Tiffan…). Not money buckets.</p>
                    <form action="{{ route('categories.food.store') }}" method="POST" class="flex gap-2 mb-3">
                        @csrf
                        <input type="text" name="name" required placeholder="New category..." class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-900 focus:ring-2 focus:ring-orange-400">
                        <button type="submit" class="px-3 py-2 rounded-xl bg-orange-500 text-white text-xs font-semibold hover:bg-orange-400 transition">+ Add</button>
                    </form>
                    <div class="space-y-1.5">
                        @forelse($foodCategories as $cat)
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                <span class="text-xs font-medium text-slate-700">{{ $cat->icon }} {{ $cat->name }}</span>
                                <form action="{{ route('categories.food.destroy', $cat) }}" method="POST" onsubmit="return confirm('Delete this category?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-400 hover:text-rose-600 text-xs">✕</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic">No custom food categories yet.</p>
                        @endforelse
                    </div>
                </div>

                <!-- Activity Categories -->
                <div>
                    <h3 class="text-sm font-bold text-slate-700 mb-3">🎓 Activity Categories</h3>
                    <form action="{{ route('categories.activity.store') }}" method="POST" class="flex gap-2 mb-3">
                        @csrf
                        <input type="text" name="name" required placeholder="New category..." class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-900 focus:ring-2 focus:ring-violet-400">
                        <button type="submit" class="px-3 py-2 rounded-xl bg-violet-600 text-white text-xs font-semibold hover:bg-violet-500 transition">+ Add</button>
                    </form>
                    <div class="space-y-1.5">
                        @forelse($activityCategories as $cat)
                            <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                <span class="text-xs font-medium text-slate-700">{{ $cat->icon }} {{ $cat->name }}</span>
                                <form action="{{ route('categories.activity.destroy', $cat) }}" method="POST" onsubmit="return confirm('Delete this category?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-rose-400 hover:text-rose-600 text-xs">✕</button>
                                </form>
                            </div>
                        @empty
                            <p class="text-xs text-slate-400 italic">No custom activity categories yet.</p>
                        @endforelse
                    </div>
                </div>

            </div>

            {{-- ======================================================== --}}
            {{-- EXPENSE CLASSIFICATION TYPES (CRUD) --}}
            {{-- ======================================================== --}}
            <div class="col-span-full lg:col-span-1">
                <div class="rounded-2xl border border-violet-200 dark:border-violet-900/40 bg-violet-50 dark:bg-violet-950/30 p-5 shadow-sm h-full">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-base font-bold text-violet-950 dark:text-violet-100">🏷️ Expense Classification Types</h2>
                            <p class="mt-0.5 text-xs text-violet-700 dark:text-violet-300">Manage tags used to classify Normal &amp; Personal expenses. Used on the <a href="{{ route('classification.index') }}" class="underline font-semibold">Classifications page</a>.</p>
                        </div>
                    </div>

                    {{-- Add new classification --}}
                    <form action="{{ route('options.store') }}" method="POST" class="flex gap-2 mb-4">
                        @csrf
                        <input type="hidden" name="type" value="expense_classification">
                        <input type="text" name="name" placeholder="New tag name…" required maxlength="100"
                               class="flex-1 px-3 py-2 text-sm border border-violet-200 dark:border-violet-700 dark:bg-slate-800 dark:text-slate-100 rounded-xl focus:ring-2 focus:ring-violet-400 focus:outline-none">
                        <button type="submit"
                                class="px-4 py-2 bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold rounded-xl transition active:scale-95">
                            + Add
                        </button>
                    </form>

                    {{-- Check which classifications are in use --}}
                    @php
                        $usedInExpenses = \App\Models\Expense::whereNotNull('classification')->pluck('classification')->unique()->toArray();
                        $usedInPersonal = \App\Models\PersonalExpense::whereNotNull('classification')->pluck('classification')->unique()->toArray();
                        $usedClassifications = array_unique(array_merge($usedInExpenses, $usedInPersonal));
                    @endphp

                    <div class="space-y-2">
                        @forelse($expenseClassifications as $cls)
                            @php $isUsed = in_array($cls['name'], $usedClassifications); @endphp
                            <div class="flex items-center gap-2 bg-white dark:bg-slate-800 border border-violet-100 dark:border-violet-900/30 rounded-xl px-3 py-2.5"
                                 x-data="{ editing: false }">

                                {{-- Color dot --}}
                                <div class="w-3 h-3 rounded-full shrink-0" style="background-color: {{ $cls['color'] ?? '#6b7280' }}"></div>

                                {{-- View mode --}}
                                <span class="flex-1 text-sm font-semibold text-slate-800 dark:text-slate-200" x-show="!editing">
                                    {{ $cls['icon'] ?? '' }} {{ $cls['name'] }}
                                </span>

                                {{-- Edit mode (inline rename) --}}
                                <form action="{{ route('options.update', $cls['id']) }}" method="POST" class="flex-1 flex gap-1" x-show="editing" x-cloak>
                                    @csrf
                                    @method('PUT')
                                    <input type="text" name="name" value="{{ $cls['name'] }}" required maxlength="100"
                                           class="flex-1 px-2 py-1 text-sm border border-violet-300 dark:border-violet-600 dark:bg-slate-700 rounded-lg focus:ring-1 focus:ring-violet-400 focus:outline-none">
                                    <button type="submit" class="px-2 py-1 bg-violet-600 text-white text-xs font-bold rounded-lg hover:bg-violet-700 transition">Save</button>
                                    <button type="button" @click="editing = false" class="px-2 py-1 bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold rounded-lg hover:bg-slate-200 transition">✕</button>
                                </form>

                                {{-- Action buttons --}}
                                <div class="flex items-center gap-1.5 ml-auto shrink-0" x-show="!editing">
                                    @if($isUsed)
                                        <span class="px-2 py-0.5 text-[10px] font-bold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 rounded-full">In use</span>
                                    @endif
                                    <button type="button" @click="editing = true"
                                            class="px-2 py-1 text-[11px] font-semibold text-slate-500 hover:text-violet-600 dark:text-slate-400 dark:hover:text-violet-300 transition">
                                        ✏️ Edit
                                    </button>
                                    @if($isUsed)
                                        <span title="In use on expenses — remove classification from all expenses first"
                                              class="px-2 py-1 text-[11px] font-semibold text-slate-300 dark:text-slate-600 cursor-not-allowed select-none">
                                            🗑️
                                        </span>
                                    @else
                                        <form action="{{ route('options.destroy', $cls['id']) }}" method="POST"
                                              onsubmit="return confirm('Delete classification \'{{ addslashes($cls['name']) }}\'?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="px-2 py-1 text-[11px] font-semibold text-rose-400 hover:text-rose-600 dark:text-rose-500 dark:hover:text-rose-400 transition">
                                                🗑️ Delete
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-violet-400 italic">No classification types yet. Add one above — defaults will be seeded on next visit to Classifications.</p>
                        @endforelse
                    </div>

                    <p class="mt-3 text-[10px] text-violet-400 dark:text-violet-500">
                        Classifications marked "In use" cannot be deleted until cleared from all matching expenses.
                    </p>
                </div>
            </div>

        </div>
    </div>

</x-app-layout>
