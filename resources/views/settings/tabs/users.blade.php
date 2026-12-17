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
                <a href="{{ route('access.index') }}" class="mb-5 flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm hover:bg-slate-50"><span><b class="block text-slate-900">Permissions</b><span class="text-slate-500">What each role and each person can open and change</span></span><span aria-hidden="true" class="text-lg text-slate-400">&rsaquo;</span></a>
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
                                <td class="py-3 pr-4"><span class="px-2.5 py-1 rounded-lg bg-indigo-100 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 text-xs font-semibold">{{ $u->roles->first()?->display_name ?? 'None' }}</span></td>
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
                                    <option value="{{ $role->name }}">{{ $role->display_name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-semibold transition active:scale-95 whitespace-nowrap">Add User</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @endif
