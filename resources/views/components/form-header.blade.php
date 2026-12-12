@props(['back', 'backLabel', 'title', 'subtitle' => null])
{{-- One page header for every add / edit form: back link, title, optional one-line subtitle, optional actions on the right. --}}
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-between gap-3']) }}>
    <div class="min-w-0">
        <a href="{{ $back }}" class="inline-flex items-center gap-1 text-xs font-semibold text-slate-500 transition hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">
            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            {{ $backLabel }}
        </a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">{{ $title }}</h1>
        @if($subtitle)
            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>
        @endif
    </div>
    {{ $slot }}
</div>
