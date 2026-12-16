@props(['href' => null, 'action' => null, 'method' => 'POST', 'note' => null, 'danger' => false, 'ask' => null, 'fields' => []])
{{-- A line of x-row-actions: a link (href), a form (action + method; ask = the shared question dialog), or a button. --}}
@php $itemClass = 'ra-item'.($danger ? ' is-danger' : ''); @endphp
@if($href)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->class($itemClass) }}><span>{{ $slot }}</span>@if($note)<small>{{ $note }}</small>@endif</a>
@elseif($action)
    <form action="{{ $action }}" method="POST" @if($ask) data-link-choice="{{ json_encode($ask) }}" @endif>
        @csrf
        @if(strtoupper($method) !== 'POST') @method($method) @endif
        @foreach($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <button type="submit" role="menuitem" {{ $attributes->class($itemClass) }}><span>{{ $slot }}</span>@if($note)<small>{{ $note }}</small>@endif</button>
    </form>
@else
    <button type="button" role="menuitem" {{ $attributes->class($itemClass) }}><span>{{ $slot }}</span>@if($note)<small>{{ $note }}</small>@endif</button>
@endif
