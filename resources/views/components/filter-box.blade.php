@props(['action', 'dates', 'search' => '', 'hint', 'special' => [], 'keep' => [], 'pdf' => null])
{{-- The standard filter box: the page's own filters (the slot), Period, Start date and End date; below them the search
     box, Reset and Search. $dates: App\Support\DateFilter. $special: the page's own choices of Period. $keep: what stays
     after Search and Reset, like the open tab. $pdf: the list's name in ReportService::PAGES, for a button that makes
     a PDF of the list with the filters it has now. See resources/js/filter-box.js --}}
@php $keep = array_filter($keep, fn ($value): bool => filled($value)); @endphp
<form method="GET" action="{{ $action }}" class="rc-card flt" data-filter-box data-no-fe aria-label="Filter the list">
    @foreach($keep as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="flt-fields">
        {{ $slot }}
        <label class="flt-period"><span>Period</span>
            <select name="period" data-native class="mc-input">
                @foreach([...array_diff_key(App\Support\DateFilter::PERIODS, ['custom' => '']), ...$special, 'custom' => 'Custom'] as $value => $label)
                    <option value="{{ $value }}" @selected($dates->period === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label><span>Start date</span>
            <input type="date" name="from_date" value="{{ $dates->from }}" class="mc-input">
        </label>
        <label><span>End date</span>
            <input type="date" name="to_date" value="{{ $dates->to }}" class="mc-input">
        </label>
    </div>
    <div class="flt-foot">
        <input type="search" name="search" value="{{ $search }}" maxlength="255" placeholder="{{ $hint }}" aria-label="{{ $hint }}" class="mc-input">
        <a href="{{ $action.($keep === [] ? '' : '?'.http_build_query($keep)) }}" class="bulk-btn">Reset</a>
        @if($pdf)<a href="{{ route('reports.list', ['list' => $pdf, ...request()->except('page')]) }}" class="bulk-btn" aria-label="PDF of this list">PDF</a>@endif
        <button type="submit" class="bulk-btn rec-dark">Search</button>
    </div>
</form>
