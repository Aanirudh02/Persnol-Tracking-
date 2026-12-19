@props(['tabs', 'route'])
{{-- All + one tab per main category with entries; the chosen one opens its subcategories. $tabs: CategoryTabsService::build().
     Each line slides sideways and never wraps: resources/js/category-strip.js --}}
@php
    $keep = request()->except(['page', 'category_id']);
    $url = fn ($id = null) => route($route, $id === null ? $keep : [...$keep, 'category_id' => $id]);
    $money = fn (float $amount): string => '₹'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    $selected = $tabs['selected'];
    $all = ['id' => null, 'name' => 'All', 'color' => null, ...$tabs['all']];
    $subs = $tabs['subs']->isEmpty() ? collect() : collect([['id' => $tabs['main'], 'name' => 'All '.($tabs['mains']->firstWhere('id', $tabs['main'])['name'] ?? ''), 'count' => null]])->concat($tabs['subs']);
    $lines = array_filter([collect([$all])->concat($tabs['mains']), $subs], fn ($line): bool => $line->isNotEmpty());
@endphp
@if($tabs['mains']->isNotEmpty())
    <nav class="space-y-2" aria-label="Categories">
        @foreach($lines as $line)
            <div class="ct-strip" data-strip>
                <button type="button" class="ct-slide" data-slide="-1" aria-label="Slide the categories left" hidden>&lsaquo;</button>
                <div @class(['scroll-tabs', 'ct-subs' => ! $loop->first])>
                    @foreach($line as $tab)
                        @php $isOn = $loop->parent->first ? $tabs['main'] === $tab['id'] : $selected === $tab['id']; @endphp
                        <a href="{{ $url($tab['id']) }}" @class(['ct-tab', 'is-on' => $isOn]) @if($isOn && $selected === $tab['id']) aria-current="true" @endif>
                            @if($loop->parent->first && $tab['id'] !== null)<i style="background: {{ $tab['color'] ?: '#94a3b8' }}" aria-hidden="true"></i>@endif<span>{{ $tab['name'] }}</span>@if($tab['count'] !== null) <small>{{ $tab['count'] }} · {{ $money($tab['amount']) }}</small>@endif
                        </a>
                    @endforeach
                </div>
                <button type="button" class="ct-slide" data-slide="1" aria-label="Slide the categories right" hidden>&rsaquo;</button>
            </div>
        @endforeach
    </nav>
@endif
