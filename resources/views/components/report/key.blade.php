@props(['parts'])
{{-- $parts: name, color and, when shown, text --}}
<div class="rp-key">
    @foreach($parts as $part)
        <span><i class="rp-dot" style="background: {{ $part['color'] }}"></i>{{ $part['name'] }}@isset($part['text'])&nbsp;<b>{{ $part['text'] }}</b>@endisset</span>
    @endforeach
</div>
