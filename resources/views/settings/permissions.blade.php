<x-app-layout title="Permissions">
    {{-- Everything is drawn by resources/js/permissions.js from data-state; nothing is sent before Save permissions --}}
    <div class="pm space-y-5" data-permissions data-state="{{ json_encode($state) }}" data-draft="{{ old('state') }}">
        <div>
            <a href="{{ route('settings.index') }}#users" class="text-sm font-semibold text-slate-500 hover:text-slate-900">&larr; Back to Users &amp; roles</a>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Permissions</h1>
            <p class="text-sm text-slate-500">What each role and each person can open and change. Nothing changes for anyone until you press Save permissions.</p>
        </div>

        @error('state')
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700" role="alert">{{ $message }}</p>
        @enderror

        <nav class="scroll-tabs" aria-label="Permissions">
            <button type="button" class="ct-tab" data-pm-mode="roles">By role</button>
            <button type="button" class="ct-tab" data-pm-mode="people">By person</button>
        </nav>

        <div class="pm-picks" data-pm-picks role="group" aria-label="Role or person"></div>
        <section class="rc-card" data-pm-card aria-label="Permissions table"></section>

        <form method="POST" action="{{ route('access.save') }}" class="pm-save" data-pm-save data-no-fe>
            @csrf
            <input type="hidden" name="state">
            <p data-pm-status aria-live="polite"></p>
            <button type="button" class="bulk-btn" data-pm-cancel>Cancel changes</button>
            <button type="submit" class="bulk-btn rec-dark">Save permissions</button>
        </form>

        <dialog id="pm-dialog" class="bulk-dialog" aria-labelledby="pm-dialog-title">
            <form method="dialog" novalidate data-no-fe>
                <div class="bulk-dialog-head">
                    <h2 id="pm-dialog-title"></h2>
                    <button type="button" class="bulk-x" data-pm-close aria-label="Close">&times;</button>
                </div>
                <p class="text-sm text-slate-600" data-pm-text></p>
                <label data-pm-name><span class="bulk-label">Role name</span><input type="text" maxlength="50" class="bulk-field mt-1" autocomplete="off"></label>
                <label data-pm-from><span class="bulk-label">Copy the ticks from</span><select data-native class="bulk-field mt-1"></select></label>
                <p class="fe-msg" data-pm-error role="alert" hidden></p>
                <div class="bulk-dialog-foot">
                    <button type="button" class="bulk-btn" data-pm-close>Cancel</button>
                    <button type="submit" class="bulk-btn rec-dark" data-pm-ok></button>
                </div>
            </form>
        </dialog>
    </div>
</x-app-layout>
