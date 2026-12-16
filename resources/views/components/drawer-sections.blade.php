@props(['sections'])
{{-- Tiles of a phone menu sheet. Every tile in a sheet has the same height, so a longer label never stretches its row. --}}
@foreach($sections as $sectionTitle => $sectionItems)
    <section>
        <p class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ $sectionTitle }}</p>
        <div class="grid auto-rows-fr grid-cols-3 gap-2 sm:grid-cols-4 sm:gap-2.5">
            @foreach($sectionItems as [$route, $params, $label, $chipClasses, $iconPath])
                <a href="{{ route($route, $params) }}" data-drawer-tile class="flex min-h-[4.6rem] min-w-0 flex-col items-center justify-start gap-1 rounded-2xl border border-slate-200 bg-slate-50 px-1.5 py-2 text-center text-xs font-semibold leading-tight text-slate-700 transition hover:bg-slate-100 active:scale-95">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl {{ $chipClasses }}">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $iconPath }}"/></svg>
                    </span>
                    <span class="flex min-h-[2.2em] w-full items-center justify-center text-balance [overflow-wrap:anywhere]">{{ $label }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endforeach
