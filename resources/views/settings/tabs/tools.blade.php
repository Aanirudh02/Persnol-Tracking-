        <a href="{{ route('old-entries.index') }}" id="old-entries" class="flex items-center justify-between gap-4 rounded-2xl border border-teal-200 bg-teal-50 p-5 shadow-sm hover:bg-teal-100">
            <div>
                <h2 class="text-base font-bold text-teal-950">↩ Fix old entries</h2>
                <p class="mt-1 text-xs leading-5 text-teal-800">"Change" or "returned money" recorded as income, or money handed back recorded as a voluntary expense? Convert them to change, paid back, refund or given back, one by one. The cash register closing stays the same and every fix can be undone.</p>
            </div>
            <span class="text-sm font-semibold text-teal-800">Open →</span>
        </a>

@if($canChangeForAll)
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-lg font-semibold text-slate-900">Resync friends</h2>
        <p class="text-sm text-slate-500 mt-1">One-time friend transaction and split resync.</p>
    </div>
    <div class="p-6 space-y-4">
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

        @if(session('resync_output'))
            <div class="p-4 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 text-xs font-mono overflow-x-auto shadow-inner">
                <div class="flex items-center justify-between pb-2 mb-2 border-b border-slate-800 text-slate-400 font-sans text-xs">
                    <span class="font-bold text-emerald-400">Resync Execution Report</span>
                    <span>Just now</span>
                </div>
                <pre class="whitespace-pre-wrap">{{ session('resync_output') }}</pre>
            </div>
        @endif
    </div>
</div>
@endif

<div class="grid grid-cols-1 gap-4">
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
