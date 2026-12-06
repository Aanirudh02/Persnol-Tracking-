<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} - {{ config('app.name', 'LifeTracker') }}</title>

    <!-- Theme detector: Light UI by default -->
    <script>
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="app-body min-h-screen bg-[#f4f8fc] text-slate-900 dark:bg-slate-950 dark:text-slate-100 antialiased font-sans overflow-x-hidden selection:bg-sky-500 selection:text-white">

    <!-- DESKTOP SIDEBAR -->
    <aside class="hidden md:flex md:w-64 md:flex-col md:fixed md:inset-y-0 z-30 bg-white dark:bg-slate-900 border-r border-sky-100 dark:border-slate-800 transition-colors duration-200">
        <!-- Logo -->
        <div class="h-16 flex items-center px-6 gap-3 border-b border-sky-100/80 dark:border-slate-800">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-sky-500 to-blue-600 flex items-center justify-center text-white shadow-md shadow-sky-500/25 font-bold">
                LT
            </div>
            <div>
                <span class="font-bold text-base tracking-tight text-slate-900 dark:text-white">LifeTracker</span>
                <span class="block text-[10px] font-semibold text-sky-600 dark:text-sky-400 uppercase tracking-wider">Personal OS</span>
            </div>
        </div>

        <!-- Navigation Links -->
        <div class="flex-1 flex flex-col overflow-y-auto px-4 py-4 space-y-1">
            <x-nav-link href="{{ route('dashboard') }}" :active="request()->routeIs('dashboard')" icon="home">
                Dashboard
            </x-nav-link>

            <x-nav-link href="{{ route('calendar') }}" :active="request()->routeIs('calendar') || request()->routeIs('timeline')" icon="calendar">
                Calendar & Timeline
            </x-nav-link>

            <div class="pt-2 pb-1">
                <p class="px-3 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Finance</p>
            </div>

            <x-nav-link href="{{ route('finance.index') }}" :active="request()->routeIs('finance.index')" icon="credit-card">
                Finance Hub
            </x-nav-link>
            <x-nav-link href="{{ route('expenses.index') }}" :active="request()->routeIs('expenses.*')" icon="trending-down">
                Expenses
            </x-nav-link>
            <x-nav-link href="{{ route('personal-expenses.index') }}" :active="request()->routeIs('personal-expenses.*')" icon="user">
                Personal Expenses
            </x-nav-link>
            <x-nav-link href="{{ route('all-expenses.index') }}" :active="request()->routeIs('all-expenses.*')" icon="layers">
                All Expenses Overview
            </x-nav-link>
            <x-nav-link href="{{ route('statements.index') }}" :active="request()->routeIs('statements.index') || request()->routeIs('statements.show')" icon="file-text">
                Statements
            </x-nav-link>
            <x-nav-link href="{{ route('statements.create') }}" :active="request()->routeIs('statements.create')" icon="file-plus">
                Take Statement
            </x-nav-link>
            <x-nav-link href="{{ route('classification.index') }}" :active="request()->routeIs('classification.*')" icon="tag">
                Classifications
            </x-nav-link>
            <x-nav-link href="{{ route('income.index') }}" :active="request()->routeIs('income.*')" icon="trending-up">
                Money Received
            </x-nav-link>
            <x-nav-link href="{{ route('finance.gpay-auditor.index') }}" :active="request()->routeIs('finance.gpay-auditor.*')" icon="smartphone">
                GPay Auditor
            </x-nav-link>
            <x-nav-link href="{{ route('savings.index') }}" :active="request()->routeIs('savings.*')" icon="trending-up">
                Savings & Funds
            </x-nav-link>
            <x-nav-link href="{{ route('daily-balances.index') }}" :active="request()->routeIs('daily-balances.*')" icon="layers">
                Daily Cash Register
            </x-nav-link>
            <x-nav-link href="{{ route('credits.index', ['type' => 'credit']) }}" :active="request()->routeIs('credits.*') && request('type', 'credit') === 'credit'" icon="users">
                Credits (I owe)
            </x-nav-link>
            <x-nav-link href="{{ route('credits.index', ['type' => 'debt']) }}" :active="request()->routeIs('credits.*') && request('type') === 'debt'" icon="users">
                Debts (owe me)
            </x-nav-link>
            <x-nav-link href="{{ route('friends.index') }}" :active="request()->routeIs('friends.*')" icon="users">
                Friends & Splits
            </x-nav-link>
            <x-nav-link href="{{ route('family-members.index') }}" :active="request()->routeIs('family-members.*')" icon="users">
                Family Members
            </x-nav-link>

            <div class="pt-2 pb-1">
                <p class="px-3 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Life & Habits</p>
            </div>

            <x-nav-link href="{{ route('food.index') }}" :active="request()->routeIs('food.*')" icon="coffee">
                Food & Snacks
            </x-nav-link>
            <x-nav-link href="{{ route('activities.index') }}" :active="request()->routeIs('activities.*')" icon="activity">
                Activities
            </x-nav-link>
            <x-nav-link href="{{ route('scooter.index') }}" :active="request()->routeIs('scooter.*')" icon="navigation">
                Scooter Trips
            </x-nav-link>
            <x-nav-link href="{{ route('petrol.index') }}" :active="request()->routeIs('petrol.*')" icon="fuel">
                Petrol / Fuel
            </x-nav-link>
            <x-nav-link href="{{ route('odometer.index') }}" :active="request()->routeIs('odometer.*')" icon="navigation">
                Odometer & Mileage
            </x-nav-link>
            <x-nav-link href="{{ route('mistakes.index') }}" :active="request()->routeIs('mistakes.*')" icon="alert-triangle">
                Mistakes & Lessons
            </x-nav-link>
            <x-nav-link href="{{ route('notes.index') }}" :active="request()->routeIs('notes.*')" icon="file-text">
                Notes
            </x-nav-link>

            <div class="pt-2 pb-1">
                <p class="px-3 text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Insights</p>
            </div>

            <x-nav-link href="{{ route('analytics.index') }}" :active="request()->routeIs('analytics.*')" icon="pie-chart">
                Analytics
            </x-nav-link>
            <x-nav-link href="{{ route('reports.index') }}" :active="request()->routeIs('reports.*')" icon="bar-chart-2">
                Reports & Export
            </x-nav-link>
            <x-nav-link href="{{ route('settings.index') }}" :active="request()->routeIs('settings.*')" icon="settings">
                Settings
            </x-nav-link>
        </div>

        <!-- Quick Add in Sidebar -->
        <div class="p-4 border-t border-sky-100 dark:border-slate-800">
            <button
                type="button"
                onclick="window.openQuickAdd()"
                class="w-full py-2.5 px-4 rounded-xl bg-gradient-to-r from-sky-500 to-blue-600 hover:from-sky-600 hover:to-blue-700 text-white font-semibold text-sm shadow-md shadow-sky-500/20 flex items-center justify-center gap-2 cursor-pointer transition active:scale-95"
            >
                <span class="text-lg leading-none font-bold">+</span>
                <span>Quick Record</span>
            </button>
        </div>
    </aside>

    <!-- MAIN CONTENT WRAPPER -->
    <div class="app-main md:pl-64 min-h-screen min-w-0">
        <!-- TOP APP BAR -->
        <header class="sticky top-0 z-20 h-16 bg-white/90 dark:bg-slate-900/80 backdrop-blur-md border-b border-sky-100 dark:border-slate-800 flex items-center justify-between px-4 sm:px-6">
            <!-- Mobile Brand & Title -->
            <div class="flex items-center gap-3 md:w-80">
                <div class="md:hidden flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-sky-500 to-blue-600 flex items-center justify-center text-white font-bold text-xs shadow-sm">
                        LT
                    </div>
                    <span class="font-bold text-sm text-slate-900 dark:text-white">LifeTracker</span>
                </div>

                <!-- Global Search Input (Desktop) -->
                <form action="{{ route('search') }}" method="GET" class="hidden md:flex items-center w-full relative">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-sky-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input
                        type="text"
                        name="q"
                        value="{{ request('q') }}"
                        placeholder="Search expenses, friends, notes, trips..."
                        class="w-full pl-9 pr-4 py-1.5 bg-sky-50/60 border border-sky-100 dark:bg-slate-800 dark:border-none rounded-xl text-xs text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-sky-400 transition"
                    />
                </form>
            </div>

            <!-- Header Right: Theme, Search Icon on Mobile, User Info -->
            <div class="flex items-center gap-2 sm:gap-3">
                <!-- Mobile Search Button -->
                <a href="{{ route('search') }}" class="md:hidden p-2 rounded-xl text-slate-500 hover:bg-sky-50 dark:hover:bg-slate-800 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </a>

                <!-- Theme Toggle -->
                <button
                    type="button"
                    onclick="window.toggleTheme()"
                    class="p-2 rounded-xl text-slate-500 dark:text-slate-400 hover:bg-sky-50 dark:hover:bg-slate-800 transition cursor-pointer"
                    title="Toggle Dark/Light Mode"
                >
                    <span class="text-base dark:hidden">🌙</span>
                    <span class="text-base hidden dark:inline">☀️</span>
                </button>

                <!-- Current User Avatar / Dropdown -->
                <div class="flex items-center gap-2 pl-2 border-l border-sky-100 dark:border-slate-800">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-sky-500 to-blue-600 flex items-center justify-center text-white font-bold text-xs shadow-sm">
                        {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                    </div>
                    <div class="hidden sm:block text-left">
                        <span class="block text-xs font-semibold text-slate-800 dark:text-slate-200 leading-tight">{{ auth()->user()->name }}</span>
                        <span class="block text-[10px] text-slate-400 capitalize">{{ auth()->user()->roles->first()?->name ?? 'User' }}</span>
                    </div>

                    <!-- Logout Button -->
                    <form action="{{ route('logout') }}" method="POST" class="inline">
                        @csrf
                        <button
                            type="submit"
                            title="Sign Out"
                            class="p-2 ml-1 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-xl transition cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <!-- PAGE BODY CONTENT -->
        <main class="flex-1 pb-24 md:pb-12 px-3 sm:px-6 lg:px-8 pt-6 max-w-7xl mx-auto w-full">
            {{ $slot }}
        </main>
    </div>

    <!-- MOBILE BOTTOM NAVIGATION BAR -->
    <nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-slate-900/95 backdrop-blur-lg border-t border-sky-100 dark:border-slate-800 flex items-center justify-around h-16 px-2 shadow-lg">
        <!-- Home -->
        <a href="{{ route('dashboard') }}" class="flex flex-col items-center justify-center flex-1 py-1 text-xs {{ request()->routeIs('dashboard') ? 'text-sky-600 dark:text-sky-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            <span>Home</span>
        </a>

        <!-- Calendar -->
        <a href="{{ route('calendar') }}" class="flex flex-col items-center justify-center flex-1 py-1 text-xs {{ request()->routeIs('calendar') || request()->routeIs('timeline') ? 'text-sky-600 dark:text-sky-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <span>Calendar</span>
        </a>

        <!-- Universal Floating Quick Add (+) -->
        <div class="relative -top-5 flex-1 flex justify-center">
            <button
                type="button"
                onclick="window.openQuickAdd()"
                class="w-13 h-13 rounded-full bg-gradient-to-tr from-sky-500 to-blue-600 text-white shadow-xl shadow-sky-500/35 flex items-center justify-center text-2xl font-bold active:scale-95 transition-transform cursor-pointer"
                title="Quick Add"
            >
                +
            </button>
        </div>

        <!-- Finance -->
        <button type="button" onclick="document.getElementById('mobile-more-menu').classList.add('hidden'); document.getElementById('mobile-finance-menu').classList.toggle('hidden')" aria-haspopup="dialog" aria-controls="mobile-finance-menu" class="flex flex-col items-center justify-center flex-1 py-1 text-xs {{ request()->routeIs('finance.*') || request()->routeIs('expenses.*') || request()->routeIs('income.*') || request()->routeIs('personal-expenses.*') || request()->routeIs('statements.*') || request()->routeIs('payments.*') || request()->routeIs('friends.*') || request()->routeIs('credits.*') || request()->routeIs('savings.*') ? 'text-sky-600 dark:text-sky-400 font-bold' : 'text-slate-500 dark:text-slate-400' }}">
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>Finance</span>
        </button>

        <!-- More Menu Toggle -->
        <button
            type="button"
            onclick="document.getElementById('mobile-finance-menu').classList.add('hidden'); document.getElementById('mobile-more-menu').classList.toggle('hidden')"
            class="flex flex-col items-center justify-center flex-1 py-1 text-xs text-slate-500 dark:text-slate-400 cursor-pointer"
        >
            <svg class="w-5 h-5 mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"/></svg>
            <span>More</span>
        </button>
    </nav>

    <!-- MOBILE "MORE" DRAWER MODAL -->
    <div id="mobile-more-menu" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex flex-col justify-end" onclick="if(event.target === this) this.classList.add('hidden')">
        <div class="bg-white dark:bg-slate-900 rounded-t-3xl p-6 space-y-4 max-h-[80vh] overflow-y-auto border-t border-sky-100 dark:border-slate-800 shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800">
                <h3 class="font-bold text-base text-slate-900 dark:text-white">All Modules</h3>
                <button onclick="document.getElementById('mobile-more-menu').classList.add('hidden')" class="text-slate-400 text-xl font-bold">&times;</button>
            </div>

            <div class="grid grid-cols-3 gap-3 text-center">
                <a href="{{ route('personal-expenses.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">🛍️</span> Personal Expenses
                </a>
                <a href="{{ route('all-expenses.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📚</span> All Expenses
                </a>
                <a href="{{ route('statements.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📄</span> Statements
                </a>
                <a href="{{ route('statements.create') }}" class="p-3 rounded-2xl bg-indigo-50/70 hover:bg-indigo-100 border border-indigo-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📑</span> Take Statement
                </a>
                <a href="{{ route('classification.index') }}" class="p-3 rounded-2xl bg-violet-50/70 hover:bg-violet-100 border border-violet-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">🏷️</span> Classifications
                </a>
                <a href="{{ route('finance.gpay-auditor.index') }}" class="p-3 rounded-2xl bg-emerald-50/70 hover:bg-emerald-100 border border-emerald-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📱</span> GPay Auditor
                </a>
                <a href="{{ route('food.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">🍔</span> Food & Snacks
                </a>
                <a href="{{ route('activities.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">🎓</span> Activities
                </a>
                <a href="{{ route('scooter.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">🛵</span> Scooter Trips
                </a>
                <a href="{{ route('petrol.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">⛽</span> Petrol / Fuel
                </a>
                <a href="{{ route('odometer.index') }}" class="p-3 rounded-2xl bg-indigo-50/70 hover:bg-indigo-100 border border-indigo-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">⏱️</span> Odometer
                </a>
                <a href="{{ route('mistakes.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">⚠️</span> Mistakes
                </a>
                <a href="{{ route('notes.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📝</span> Notes
                </a>
                <a href="{{ route('analytics.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📊</span> Analytics
                </a>
                <a href="{{ route('reports.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">📑</span> Reports
                </a>
                <a href="{{ route('settings.index') }}" class="p-3 rounded-2xl bg-sky-50/70 hover:bg-sky-100 border border-sky-100/80 text-xs font-medium text-slate-700 dark:text-slate-300 flex flex-col items-center gap-1.5 transition">
                    <span class="text-xl">⚙️</span> Settings
                </a>
            </div>
        </div>
    </div>

    <!-- MOBILE FINANCE MODULES DRAWER -->
    <div id="mobile-finance-menu" role="dialog" aria-modal="true" aria-labelledby="mobile-finance-title" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex flex-col justify-end" onclick="if(event.target === this) this.classList.add('hidden')">
        <div class="max-h-[80vh] space-y-4 overflow-y-auto rounded-t-3xl border-t border-sky-100 bg-white p-5 shadow-2xl dark:border-slate-800 dark:bg-slate-900 sm:p-6">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2 dark:border-slate-800">
                <h3 id="mobile-finance-title" class="font-bold text-base text-slate-900 dark:text-white">Finance Modules</h3>
                <button type="button" onclick="document.getElementById('mobile-finance-menu').classList.add('hidden')" aria-label="Close finance modules" class="text-slate-400 text-xl font-bold">&times;</button>
            </div>

            <div class="grid grid-cols-3 gap-3 text-center">
                <a href="{{ route('finance.index') }}" class="rounded-2xl border border-sky-100 bg-sky-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-sky-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">💹</span> Finance Hub
                </a>
                <a href="{{ route('expenses.index') }}" class="rounded-2xl border border-sky-100 bg-sky-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-sky-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">💸</span> Expenses
                </a>
                <a href="{{ route('personal-expenses.index') }}" class="rounded-2xl border border-pink-100 bg-pink-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-pink-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">🛍️</span> Personal Expenses
                </a>
                <a href="{{ route('all-expenses.index') }}" class="rounded-2xl border border-sky-100 bg-sky-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-sky-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">📚</span> All Expenses
                </a>
                <a href="{{ route('statements.index') }}" class="rounded-2xl border border-sky-100 bg-sky-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-sky-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">📄</span> Statements
                </a>
                <a href="{{ route('income.index') }}" class="rounded-2xl border border-emerald-100 bg-emerald-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-emerald-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">💰</span> Income
                </a>
                <a href="{{ route('friends.index') }}" class="rounded-2xl border border-indigo-100 bg-indigo-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-indigo-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">👥</span> Friends & Splits
                </a>
                <a href="{{ route('credits.index') }}" class="rounded-2xl border border-sky-100 bg-sky-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-sky-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">🤝</span> Credits & Debts
                </a>
                <a href="{{ route('savings.index') }}" class="rounded-2xl border border-emerald-100 bg-emerald-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-emerald-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">📈</span> Savings
                </a>
                <a href="{{ route('finance.gpay-auditor.index') }}" class="rounded-2xl border border-emerald-100 bg-emerald-50/70 p-3 text-xs font-medium text-slate-700 transition hover:bg-emerald-100 dark:text-slate-300">
                    <span class="mb-1 block text-xl">📱</span> GPay Auditor
                </a>
            </div>
        </div>
    </div>

    <!-- UNIVERSAL QUICK-ADD MODAL COMPONENT -->
    <x-quick-add-modal />

    <!-- GLOBAL IMAGE LIGHTBOX DIALOG MODAL -->
    <div id="global-image-modal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-md flex items-center justify-center p-3 sm:p-6" onclick="if(event.target === this) window.closeImageModal()">
        <div class="relative max-w-4xl w-full max-h-[92vh] bg-slate-900 border border-slate-700/60 rounded-3xl shadow-2xl flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-200" onclick="event.stopPropagation()">
            <!-- Header -->
            <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between bg-slate-900/90">
                <div class="min-w-0 pr-4">
                    <h4 id="global-image-modal-title" class="text-sm font-bold text-white truncate">Image Preview</h4>
                    <p id="global-image-modal-subtitle" class="text-xs text-slate-400 truncate"></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a id="global-image-modal-external" href="#" target="_blank" class="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-medium transition flex items-center gap-1.5" title="Open full original image in new tab">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                        </svg>
                        <span class="hidden sm:inline">Open Original</span>
                    </a>
                    <button type="button" onclick="window.closeImageModal()" class="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition cursor-pointer" title="Close">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <!-- Image Area -->
            <div class="relative p-3 sm:p-5 bg-black/60 flex items-center justify-center overflow-auto max-h-[calc(92vh-75px)]">
                <img id="global-image-modal-img" src="" alt="Preview" class="max-w-full max-h-[75vh] w-auto h-auto object-contain rounded-xl shadow-lg border border-slate-800">
                <button type="button" id="global-image-modal-prev" onclick="window.stepImageGallery(-1)" class="hidden absolute left-2 top-1/2 -translate-y-1/2 h-10 w-10 rounded-full bg-slate-800/90 hover:bg-slate-700 text-white text-xl font-bold cursor-pointer" title="Previous image">&lsaquo;</button>
                <button type="button" id="global-image-modal-next" onclick="window.stepImageGallery(1)" class="hidden absolute right-2 top-1/2 -translate-y-1/2 h-10 w-10 rounded-full bg-slate-800/90 hover:bg-slate-700 text-white text-xl font-bold cursor-pointer" title="Next image">&rsaquo;</button>
                <span id="global-image-modal-counter" class="hidden absolute bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-slate-800/90 px-3 py-1 text-xs font-semibold text-white"></span>
            </div>
        </div>
    </div>

    <script>
        let galleryUrls = [];
        let galleryIndex = 0;

        const showGalleryControls = function() {
            const many = galleryUrls.length > 1;
            ['global-image-modal-prev', 'global-image-modal-next', 'global-image-modal-counter'].forEach(function(id) {
                document.getElementById(id)?.classList.toggle('hidden', !many);
            });
            const counter = document.getElementById('global-image-modal-counter');
            if (counter) {
                counter.textContent = (galleryIndex + 1) + ' / ' + galleryUrls.length;
            }
        };

        // Several photos of one record: swipe with the arrows or the keyboard.
        window.openImageGallery = function(urls, title = 'Images', subtitle = '', startAt = 0) {
            galleryUrls = (Array.isArray(urls) ? urls : []).filter(Boolean);
            if (galleryUrls.length === 0) return;
            galleryIndex = Math.min(Math.max(startAt, 0), galleryUrls.length - 1);
            window.openImageModal(galleryUrls[galleryIndex], title, subtitle, true);
            showGalleryControls();
        };

        window.stepImageGallery = function(step) {
            if (galleryUrls.length < 2) return;
            galleryIndex = (galleryIndex + step + galleryUrls.length) % galleryUrls.length;
            document.getElementById('global-image-modal-img').src = galleryUrls[galleryIndex];
            document.getElementById('global-image-modal-external').href = galleryUrls[galleryIndex];
            showGalleryControls();
        };

        document.addEventListener('keydown', function(e) {
            const modal = document.getElementById('global-image-modal');
            if (!modal || modal.classList.contains('hidden')) return;
            if (e.key === 'ArrowLeft') window.stepImageGallery(-1);
            if (e.key === 'ArrowRight') window.stepImageGallery(1);
            if (e.key === 'Escape') window.closeImageModal();
        });

        window.openImageModal = function(url, title = 'Image Preview', subtitle = '', fromGallery = false) {
            if (!fromGallery) {
                galleryUrls = [url];
                galleryIndex = 0;
                showGalleryControls();
            }
            const modal = document.getElementById('global-image-modal');
            const img = document.getElementById('global-image-modal-img');
            const titleEl = document.getElementById('global-image-modal-title');
            const subEl = document.getElementById('global-image-modal-subtitle');
            const extEl = document.getElementById('global-image-modal-external');

            if (!modal || !img) return;

            img.src = url;
            extEl.href = url;
            titleEl.textContent = title;
            subEl.textContent = subtitle;

            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        };

        window.closeImageModal = function() {
            const modal = document.getElementById('global-image-modal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            }
        };

        // Aliases for compatibility
        window.openPhotoModal = window.openImageModal;
        window.closePhotoModal = window.closeImageModal;

        // Auto-delegate any clicks on elements with [data-lightbox-img]
        document.addEventListener('click', function(e) {
            const galleryTrigger = e.target.closest('[data-lightbox-gallery]');
            if (galleryTrigger) {
                e.preventDefault();
                let urls = [];
                try { urls = JSON.parse(galleryTrigger.getAttribute('data-lightbox-gallery') || '[]'); } catch (err) { urls = []; }
                window.openImageGallery(urls, galleryTrigger.getAttribute('data-lightbox-title') || 'Images', galleryTrigger.getAttribute('data-lightbox-sub') || '');
                return;
            }
            const trigger = e.target.closest('[data-lightbox-img]');
            if (trigger) {
                e.preventDefault();
                const url = trigger.getAttribute('data-lightbox-img') || trigger.getAttribute('href');
                const title = trigger.getAttribute('data-lightbox-title') || 'Image Preview';
                const sub = trigger.getAttribute('data-lightbox-sub') || '';
                window.openImageModal(url, title, sub);
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                window.closeImageModal();
            }
        });

        // Global Mobile Image Compression & Optimization (Shrinks 12MP 6MB photos down to ~300KB)
        window.handleImageOptimization = async function(inputEl, previewContainerId) {
            const file = inputEl.files && inputEl.files[0];
            if (!file || !file.type.startsWith('image/')) return;

            const previewEl = document.getElementById(previewContainerId);
            if (previewEl) {
                previewEl.innerHTML = `
                    <div class="flex items-center gap-2 mt-2 p-2 rounded-xl bg-indigo-50 dark:bg-slate-800 text-xs text-indigo-700 dark:text-indigo-300">
                        <span class="animate-spin inline-block">⏳</span>
                        <span>Optimizing photo for fast mobile upload (${(file.size / (1024 * 1024)).toFixed(1)} MB)...</span>
                    </div>
                `;
                previewEl.classList.remove('hidden');
            }

            try {
                if (file.size > 800 * 1024) {
                    const compressedBlob = await window.compressImageFile(file, 1920, 0.82);
                    if (compressedBlob && compressedBlob.size < file.size) {
                        const dt = new DataTransfer();
                        const optimizedFile = new File([compressedBlob], file.name.replace(/\.[^/.]+$/, ".jpg"), {
                            type: 'image/jpeg',
                            lastModified: Date.now()
                        });
                        dt.items.add(optimizedFile);
                        inputEl.files = dt.files;

                        if (previewEl) {
                            const origMB = (file.size / (1024 * 1024)).toFixed(1);
                            const newKB = Math.round(compressedBlob.size / 1024);
                            const thumbUrl = URL.createObjectURL(compressedBlob);
                            previewEl.innerHTML = `
                                <div class="flex items-center gap-2.5 mt-2 p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs">
                                    <img src="${thumbUrl}" class="w-9 h-9 rounded-lg object-cover border border-emerald-300 dark:border-emerald-700">
                                    <div class="flex-1 min-w-0">
                                        <p class="font-semibold text-emerald-800 dark:text-emerald-200 truncate">${optimizedFile.name}</p>
                                        <p class="text-[11px] text-emerald-600 dark:text-emerald-400">⚡ Mobile-optimized: ${origMB}MB → ${newKB}KB (Fast upload)</p>
                                    </div>
                                    <button type="button" onclick="window.clearImageUpload('${inputEl.id}', '${previewContainerId}')" class="text-slate-400 hover:text-rose-500 font-bold px-1.5 cursor-pointer">&times;</button>
                                </div>
                            `;
                        }
                        return;
                    }
                }

                if (previewEl) {
                    const thumbUrl = URL.createObjectURL(file);
                    const sizeKB = Math.round(file.size / 1024);
                    previewEl.innerHTML = `
                        <div class="flex items-center gap-2.5 mt-2 p-2 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs">
                            <img src="${thumbUrl}" class="w-9 h-9 rounded-lg object-cover border border-slate-300 dark:border-slate-600">
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-slate-800 dark:text-slate-200 truncate">${file.name}</p>
                                <p class="text-[11px] text-slate-500">${sizeKB} KB ready</p>
                            </div>
                            <button type="button" onclick="window.clearImageUpload('${inputEl.id}', '${previewContainerId}')" class="text-slate-400 hover:text-rose-500 font-bold px-1.5 cursor-pointer">&times;</button>
                        </div>
                    `;
                }
            } catch (err) {
                console.warn('Client-side compression skipped:', err);
            }
        };

        window.clearImageUpload = function(inputId, previewContainerId) {
            const input = document.getElementById(inputId);
            const preview = document.getElementById(previewContainerId);
            if (input) input.value = '';
            if (preview) {
                preview.innerHTML = '';
                preview.classList.add('hidden');
            }
        };

        window.compressImageFile = function(file, maxDimension = 1920, quality = 0.82) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onerror = reject;
                reader.onload = (e) => {
                    const img = new Image();
                    img.onerror = reject;
                    img.onload = () => {
                        let width = img.width;
                        let height = img.height;

                        if (width > maxDimension || height > maxDimension) {
                            if (width > height) {
                                height = Math.round((height * maxDimension) / width);
                                width = maxDimension;
                            } else {
                                width = Math.round((width * maxDimension) / height);
                                height = maxDimension;
                            }
                        }

                        const canvas = document.createElement('canvas');
                        canvas.width = width;
                        canvas.height = height;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, width, height);

                        canvas.toBlob((blob) => {
                            resolve(blob);
                        }, 'image/jpeg', quality);
                    };
                    img.src = e.target.result;
                };
                reader.readAsDataURL(file);
            });
        };
    </script>

    <!-- TOAST CONTAINER -->
    <div id="toast-container" class="fixed bottom-20 md:bottom-5 right-5 z-50 flex flex-col gap-2 pointer-events-none"></div>

    @if (session('success'))
        <script>
            document.addEventListener('DOMContentLoaded', () => window.showToast("{{ session('success') }}", 'success'));
        </script>
    @endif
    @if (session('error'))
        <script>
            document.addEventListener('DOMContentLoaded', () => window.showToast("{{ session('error') }}", 'error'));
        </script>
    @endif
    @if (session('info'))
        <script>
            document.addEventListener('DOMContentLoaded', () => window.showToast("{{ session('info') }}", 'info'));
        </script>
    @endif
    @if ($errors->any())
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                @foreach ($errors->all() as $error)
                    window.showToast("{{ addslashes($error) }}", 'error');
                @endforeach
            });
        </script>
    @endif

</body>
</html>
