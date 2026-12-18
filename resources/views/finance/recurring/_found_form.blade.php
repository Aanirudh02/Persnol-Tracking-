{{-- Track, Edit or refuse one suggestion of the app: $item, $book --}}
@php
    $name = $item['name'];
    $isCategory = $item['category_id'] !== null;
    $editQuery = $isCategory ? ['category' => $item['category_id']] : ['entry' => $item['last']['id'], 'keys' => $item['keys']];
@endphp
<form method="POST" action="{{ route('recurring.store', $book) }}" class="rc-ask-do">
    @csrf
    <input type="hidden" name="name" value="{{ $name }}">
    <input type="hidden" name="category_id" value="{{ $book === 'income' ? '' : ($item['category_id'] ?? $item['last']['category_id']) }}">
    @if($isCategory)
        <input type="hidden" name="match" value="category">
    @else
        @foreach($item['keys'] as $key)
            <input type="hidden" name="keys[]" value="{{ $key }}">
        @endforeach
    @endif
    <x-recurring.timing-select :value="$item['guess']['timing']->value()" :label="'How often: '.$name" class="rc-timing" />
    <button type="submit" class="bulk-btn rec-dark">Track</button>
    <a href="{{ route('recurring.create', ['book' => $book, ...$editQuery]) }}" data-rec-edit class="bulk-btn">Edit</a>
    <button type="submit" formaction="{{ route('recurring.refuse', $book) }}" class="bulk-btn">Not recurring</button>
</form>
