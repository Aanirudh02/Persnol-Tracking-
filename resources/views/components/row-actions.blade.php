@props(['label' => 'Actions', 'title' => null])
{{-- One button per row; every action of that row is an x-action-item inside. See resources/js/row-actions.js --}}
<div {{ $attributes->class('ra') }} data-ra>
    <button type="button" data-ra-btn class="ra-btn" aria-haspopup="menu" aria-expanded="false" aria-label="{{ $title ? $label.': '.$title : $label }}">
        <span>{{ $label }}</span>
        <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
    </button>
    <div data-ra-menu role="menu" aria-label="{{ $title ?? $label }}" class="ra-menu" hidden>
        <div class="ra-head">
            <p>{{ $title ?? $label }}</p>
            <button type="button" data-ra-close aria-label="Close">&times;</button>
        </div>
        {{ $slot }}
    </div>
</div>
