{{-- Whose records the page shows. Only for people who can open someone else's, on pages where they may. --}}
@php
    $access = app(App\Services\AccessService::class);
    $actor = $access->actor();
    $owner = $access->owner();
    $route = (string) request()->route()?->getName();
    $needs = App\Services\AccessService::needs($route, 'GET');
    $people = $actor && ! App\Services\AccessService::isOwnOnly($needs) && $access->meets($actor, $needs, true) ? $access->people($actor) : collect();
    $mayOwn = $actor && $access->meets($actor, $needs);
    // A record's own page has no meaning for another person, so switching opens the list
    $page = str_contains((string) request()->route()?->uri(), '{') ? preg_replace('/\.[^.]+$/', '.index', $route) : $route;
@endphp
@if($people->isNotEmpty())
    <div @class(['person-bar print:hidden', 'is-other' => $owner]) role="region" aria-label="Whose records">
        <label>
            <span>Records of</span>
            <select data-native onchange="location.href = this.value">
                @if($mayOwn)<option value="{{ route('access.person', [$actor->id, 'page' => $page]) }}" @selected(! $owner)>Mine</option>@endif
                @foreach($people as $person)
                    <option value="{{ route('access.person', [$person->id, 'page' => $page]) }}" @selected($owner?->is($person))>{{ $person->name }}</option>
                @endforeach
            </select>
        </label>
        @if($owner)
            <p>You are working with {{ $owner->name }}'s records. What you add or change here is saved for {{ $owner->name }}.</p>
            @if($mayOwn)<a href="{{ route('access.person', [$actor->id, 'page' => $page]) }}">Back to mine</a>@endif
        @endif
    </div>
@endif
