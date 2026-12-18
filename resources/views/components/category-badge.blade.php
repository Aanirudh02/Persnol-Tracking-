@props(['category' => null, 'label' => null, 'empty' => 'No category'])
{{-- A category in a list: the main category with its color, its subcategory on a line of its own below.
     Give the category, or only its label ("Subscriptions → Spotify"). --}}
@php
    [$main, $sub] = array_pad(explode(' → ', $category?->label ?? ($label ?: $empty), 2), 2, null);
    $color = $category?->mainCategory()->color;
@endphp
<span {{ $attributes->class(['cat-badge', 'is-none' => ! $category && ($label ?: $empty) === $empty]) }}>
    <b><i @if($color) style="background: {{ $color }}" @endif aria-hidden="true"></i>{{ $main }}</b>
    @if($sub)<small><span class="sr-only">Subcategory: </span>{{ $sub }}</small>@endif
</span>
