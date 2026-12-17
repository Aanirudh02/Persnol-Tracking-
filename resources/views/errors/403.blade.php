@auth
    <x-app-layout title="No permission">
        <section class="rc-card mx-auto max-w-xl p-8 text-center">
            <h1 class="text-xl font-bold text-slate-900">You cannot open this</h1>
            <p class="mt-2 text-sm text-slate-600">{{ $exception->getMessage() ?: 'It belongs to someone else, or you do not have permission for it.' }} An Admin can change it in Settings, Permissions.</p>
            <a href="{{ app(App\Services\AccessService::class)->canOpen('dashboard') ? route('dashboard') : (app(App\Services\AccessService::class)->firstPage(app(App\Services\AccessService::class)->actor()) ?? route('search')) }}" class="mt-5 inline-block rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white">Go to my pages</a>
        </section>
    </x-app-layout>
@else
    <p>Please log in.</p>
@endauth
