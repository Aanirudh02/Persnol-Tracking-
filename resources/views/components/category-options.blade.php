@props([
    'categories',
    'selected' => null,
    'showVoluntary' => false,
    'fuelFlag' => false,
    'prefix' => '',
])
{{-- Options for a normal or personal category list: each main category followed by its subcategories.
     The searchable list (resources/js/app.js) shows them as a tree that can be closed per category. --}}
@php
    $categories = collect($categories);
    $ordered = $categories->isEmpty() ? $categories : $categories->first()::inTreeOrder($categories);
    $namesById = $categories->pluck('name', 'id');
@endphp
@foreach($ordered as $category)
    @php
        $parentName = $category->parent_id ? ($namesById[$category->parent_id] ?? '') : '';
    @endphp
    <option value="{{ $prefix.$category->id }}"
            data-parent-id="{{ $category->parent_id ? $prefix.$category->parent_id : '' }}"
            data-name="{{ $category->name }}"
            @if($fuelFlag) data-is-fuel="{{ preg_match('/petrol|fuel|diesel/i', $category->name.' '.$parentName) ? '1' : '0' }}" @endif
            @selected((string) $selected !== '' && (string) $selected === $prefix.$category->id)>{{ $category->option_label }}{{ $showVoluntary && $category->is_voluntary ? ' (Voluntary)' : '' }}</option>
@endforeach
