@props(['urls'])
{{-- The photos of one record on its own page; press one to see it large --}}
@if($urls !== [])
    <div class="facts-part"><h2>{{ Str::plural('Photo', count($urls)) }}</h2>
        <div class="photo-row">
            @foreach($urls as $url)
                <img src="{{ $url }}" alt="Photo {{ $loop->iteration }}" loading="lazy" data-lightbox-img="{{ $url }}">
            @endforeach
        </div>
    </div>
@endif
