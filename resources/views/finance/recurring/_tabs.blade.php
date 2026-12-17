@php
    $tabs = [...App\Http\Controllers\RecurringController::TITLES, 'coming-up' => 'Coming up'];
@endphp
<nav class="scroll-tabs" aria-label="Recurring">
    @foreach($tabs as $key => $label)
        <a href="{{ $key === 'coming-up' ? route('coming-up.index') : route('recurring.index', $key === 'normal' ? [] : ['book' => $key]) }}" @class(['ct-tab', 'is-on' => $active === $key]) @if($active === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
