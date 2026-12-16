@props(['tabs', 'route'])
{{-- All + one tab per main category with entries; the chosen one opens its subcategories. $tabs: CategoryTabsService::build() --}}
@php
    $keep = request()->except(['page', 'category_id']);
    $url = fn ($id = null) => route($route, $id === null ? $keep : [...$keep, 'category_id' => $id]);
    $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    $selected = $tabs['selected'];
    $chosenMain = $tabs['mains']->firstWhere('id', $tabs['main']);
@endphp
@if($tabs['mains']->isNotEmpty())
    <nav class="space-y-2" aria-label="Categories">
        <div class="scroll-tabs">
            <a href="{{ $url() }}" @class(['ct-tab', 'is-on' => $tabs['main'] === null]) @if($tabs['main'] === null) aria-current="true" @endif>
                <span>All</span> <small>{{ $tabs['all']['count'] }} · {{ $money($tabs['all']['amount']) }}</small>
            </a>
            @foreach($tabs['mains'] as $tab)
                <a href="{{ $url($tab['id']) }}" @class(['ct-tab', 'is-on' => $tabs['main'] === $tab['id']]) @if($selected === $tab['id']) aria-current="true" @endif>
                    <i style="background: {{ $tab['color'] ?: '#94a3b8' }}" aria-hidden="true"></i><span>{{ $tab['name'] }}</span> <small>{{ $tab['count'] }} · {{ $money($tab['amount']) }}</small>
                </a>
            @endforeach
        </div>
        @if($tabs['subs']->isNotEmpty())
            <div class="scroll-tabs ct-subs">
                <a href="{{ $url($tabs['main']) }}" @class(['ct-tab', 'is-on' => $selected === $tabs['main']])><span>All {{ $chosenMain['name'] ?? '' }}</span></a>
                @foreach($tabs['subs'] as $tab)
                    <a href="{{ $url($tab['id']) }}" @class(['ct-tab', 'is-on' => $selected === $tab['id']]) @if($selected === $tab['id']) aria-current="true" @endif>
                        <span>{{ $tab['name'] }}</span> <small>{{ $tab['count'] }} · {{ $money($tab['amount']) }}</small>
                    </a>
                @endforeach
            </div>
        @endif
    </nav>
@endif
