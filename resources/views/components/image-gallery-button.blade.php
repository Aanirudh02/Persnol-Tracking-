@props([
    'urls' => [],
    'title' => 'Receipt',
    'subtitle' => '',
    'label' => 'receipt',
])

@if(count($urls) > 0)
    <button type="button"
        data-lightbox-gallery="{{ json_encode(array_values($urls)) }}"
        data-lightbox-title="{{ $title }}"
        data-lightbox-sub="{{ $subtitle }}"
        title="View {{ count($urls) > 1 ? 'all '.count($urls).' photos' : 'photo' }}"
        {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 text-indigo-500 hover:underline text-[10px] cursor-pointer']) }}>
        📷 {{ count($urls) > 1 ? count($urls).' photos' : $label }}
    </button>
@endif
