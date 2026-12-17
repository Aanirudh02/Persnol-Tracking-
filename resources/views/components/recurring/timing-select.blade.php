@props(['value' => null, 'name' => 'timing', 'label' => 'How often', 'current' => null])
{{-- Daily, Weekly, Monthly, Yearly, No fixed time, or an own gap. "Set my own gap…" opens a small dialog (resources/js/recurring.js). --}}
@php
    $choices = App\Services\RecurringTiming::CHOICES;
    if ($value !== null && ! isset($choices[$value])) {
        $choices = [$value => App\Services\RecurringTiming::parse($value)->label()] + $choices;
    }
@endphp
<select name="{{ $name }}" aria-label="{{ $label }}" data-timing {{ $attributes }}>
    @foreach($choices as $key => $text)
        <option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $text }}</option>
    @endforeach
    <option value="own">Set my own gap…</option>
</select>
