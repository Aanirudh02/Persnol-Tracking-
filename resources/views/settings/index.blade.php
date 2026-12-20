@php
    $isAdmin = auth()->user()->isAdmin();
    // What these tabs save counts for every person
    $canChangeForAll = app(\App\Services\AccessService::class)->allowsHere('shared-settings.edit');
    // [group => [[tab, icon, title, description, visible]]]
    $settingsNav = [
        'Account' => [
            ['profile', '👤', 'Profile', 'Name, photo, logo', true],
            ['choices', '✅', 'My choices', 'Only for you', true],
            ['security', '🔐', 'Password & security', 'Password, security questions', true],
            ['users', '👥', 'Users & roles', 'Admin only', $isAdmin],
        ],
        'Money' => [
            ['categories', '🗂', 'Expense categories', 'Normal and personal, subcategories', true],
            ['income', '💰', 'Income', 'Sources, close-out period', true],
            ['payments', '💳', 'Payments & wallets', 'Payment types, wallet balances', true],
            ['classifications', '🏷', 'Classifications', 'Expense classification types', true],
        ],
        'App' => [
            ['dashboard', '📊', 'Dashboard', 'For everybody: cards shown, statement deletion', $canChangeForAll],
            ['reminders', '⏰', 'Reminders', 'For everybody: sleep & wake', $canChangeForAll],
            ['lists', '🍔', 'Other lists', 'Food mapping, food & activity', true],
        ],
        'Data' => [
            ['backup', '⬇️', 'Backup & export', 'JSON backup, CSV', true],
            ['tools', '🛠', 'Tools', 'Fix old entries, resync, Cloudinary, audit log', true],
        ],
    ];
    $visibleTabs = collect($settingsNav)->flatten(1)->filter(fn ($item) => $item[4])->pluck(0)->all();
@endphp

<x-app-layout title="Settings">
    <style>
        @media (max-width: 767px) {
            #settings-shell[data-view="list"] [data-settings-main] { display: none; }
            #settings-shell[data-view="detail"] [data-settings-nav] { display: none; }
        }
    </style>

    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Settings</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Manage your profile, security, categories and system preferences.</p>
        </div>

        <div id="settings-shell" data-view="list" class="grid grid-cols-1 md:grid-cols-[240px_minmax(0,1fr)] gap-6 items-start">
            <nav data-settings-nav aria-label="Settings sections" class="md:sticky md:top-20 md:max-h-[calc(100vh-8rem)] md:overflow-y-auto md:overscroll-contain">
                @foreach($settingsNav as $group => $items)
                    @php $visibleItems = array_values(array_filter($items, fn ($item) => $item[4])) @endphp
                    @continue(count($visibleItems) === 0)
                    <p class="mt-4 first:mt-0 mb-1.5 px-2.5 text-[11px] font-extrabold uppercase tracking-wider text-slate-400">{{ $group }}</p>
                    <div class="max-md:rounded-2xl max-md:border max-md:border-slate-200 max-md:bg-white max-md:overflow-hidden dark:max-md:bg-slate-900 dark:max-md:border-slate-800">
                        @foreach($visibleItems as [$tab, $icon, $title, $description])
                            <a href="#{{ $tab }}" data-tab="{{ $tab }}"
                               class="flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-white dark:hover:bg-slate-800 aria-[current=page]:bg-white aria-[current=page]:text-indigo-600 aria-[current=page]:shadow-sm dark:aria-[current=page]:bg-slate-800 max-md:rounded-none max-md:border-b max-md:border-slate-100 max-md:px-3.5 max-md:py-3">
                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-slate-100 dark:bg-slate-800 text-sm">{{ $icon }}</span>
                                <span class="min-w-0">
                                    <span class="block">{{ $title }}</span>
                                    <span class="hidden max-md:block text-[11.5px] font-medium text-slate-500">{{ $description }}</span>
                                </span>
                                <span class="ml-auto hidden max-md:block text-slate-300">›</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <main data-settings-main class="min-w-0 space-y-4 md:min-h-[calc(100vh-8rem)]">
                <button type="button" data-settings-back class="md:hidden inline-flex items-center gap-1 text-sm font-semibold text-slate-500">← Settings</button>

                <section data-tab-panel="profile" hidden class="space-y-4">
                    @include('settings.tabs.profile')
                </section>

                <section data-tab-panel="choices" hidden class="space-y-4">
                    @include('settings.tabs.choices')
                </section>

                <section data-tab-panel="security" hidden class="space-y-4">
                    @include('settings.tabs.security')
                </section>

                @if($isAdmin)
                    <section data-tab-panel="users" hidden class="space-y-4">
                        @include('settings.tabs.users')
                    </section>
                @endif

                <section data-tab-panel="categories" hidden class="space-y-4">
                    @include('settings._category_manager')
                </section>

                <section data-tab-panel="income" hidden class="space-y-4">
                    @include('settings.tabs.income')
                </section>

                <section data-tab-panel="payments" hidden class="space-y-4">
                    @include('settings.tabs.payments')
                </section>

                <section data-tab-panel="classifications" hidden class="space-y-4">
                    @include('settings.tabs.classifications')
                </section>

                @if($canChangeForAll)
                    <section data-tab-panel="dashboard" hidden class="space-y-4">
                        @include('settings.tabs.dashboard')
                    </section>

                    <section data-tab-panel="reminders" hidden class="space-y-4">
                        @include('settings.tabs.reminders')
                    </section>
                @endif

                <section data-tab-panel="lists" hidden class="space-y-4">
                    @include('settings.tabs.lists')
                </section>

                <section data-tab-panel="backup" hidden class="space-y-4">
                    @include('settings.tabs.backup')
                </section>

                <section data-tab-panel="tools" hidden class="space-y-4">
                    @include('settings.tabs.tools')
                </section>
            </main>
        </div>
    </div>

    <script>
        (function () {
            const shell = document.getElementById('settings-shell');
            const nav = shell.querySelector('[data-settings-nav]');
            const tabs = @js($visibleTabs);
            const aliases = { 'expense-categories': 'categories', 'old-entries': 'tools', 'classification': 'classifications' };
            const fromHash = () => {
                const raw = decodeURIComponent(location.hash.slice(1));
                const tab = aliases[raw] || raw;
                return tabs.includes(tab) ? tab : null;
            };

            function activate(tab, view) {
                document.querySelectorAll('[data-tab-panel]').forEach((panel) => { panel.hidden = panel.dataset.tabPanel !== tab; });
                document.querySelectorAll('[data-settings-nav] [data-tab]').forEach((link) => {
                    if (link.dataset.tab === tab) { link.setAttribute('aria-current', 'page'); } else { link.removeAttribute('aria-current'); }
                });
                shell.dataset.view = view;
                window.dispatchEvent(new CustomEvent('settings:tab-ready', { detail: tab }));
            }

            document.querySelector('[data-settings-nav]').addEventListener('click', (event) => {
                const link = event.target.closest('[data-tab]');
                if (!link) { return; }
                event.preventDefault();
                if (location.hash !== '#' + link.dataset.tab) { history.pushState(null, '', '#' + link.dataset.tab); }
                activate(link.dataset.tab, 'detail');
                // To the start of the section, and not further: the list at the left keeps its place
                const start = matchMedia('(min-width: 768px)').matches ? shell.getBoundingClientRect().top + scrollY - parseFloat(getComputedStyle(nav).top) : 0;
                if (scrollY > start) { window.scrollTo({ top: start, behavior: 'instant' }); }
            });

            document.querySelector('[data-settings-back]').addEventListener('click', () => {
                history.pushState(null, '', location.pathname + location.search);
                shell.dataset.view = 'list';
                window.scrollTo({ top: 0 });
            });

            const sync = () => {
                const tab = fromHash();
                activate(tab || 'profile', tab ? 'detail' : 'list');
            };
            window.addEventListener('hashchange', sync);
            window.addEventListener('popstate', sync);

            // A save returns to the tab it was made on (browsers keep the #fragment across the redirect).
            document.addEventListener('submit', (event) => {
                const form = event.target;
                const panel = form.closest ? form.closest('[data-tab-panel]') : null;
                if (!panel || (form.method || '').toLowerCase() !== 'post') { return; }
                form.setAttribute('action', (form.getAttribute('action') || location.pathname).split('#')[0] + '#' + panel.dataset.tabPanel);
            });

            sync();
        })();
    </script>
</x-app-layout>
