<x-app-layout title="Make a PDF">
    @php
        $service = App\Services\ReportService::class;
        $shows = isset($parts['income']) ? $service::SHOWS : array_diff_key($service::SHOWS, ['tallies' => '']);
    @endphp
    {{-- What has data-live follows every choice: resources/js/report-form.js --}}
    <form method="GET" action="{{ route('reports.pdf') }}" class="space-y-5" data-report-form data-no-fe data-ranges="{{ json_encode(App\Support\DateFilter::ranges()) }}">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Make a PDF</h1>
                <p class="text-sm text-slate-500">Choose the dates and tick what you want in it.</p>
            </div>
            <a href="{{ route('reports.index') }}" class="bulk-btn">&larr; Reports</a>
        </div>

        <div class="rc-card flt-fields rp-dates">
            <label class="rp-period"><span>Period</span>
                <select name="period" data-native class="mc-input">
                    @foreach(App\Support\DateFilter::PERIODS as $value => $label)
                        <option value="{{ $value }}" @selected($dates->period === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label><span>Start date</span><input type="date" name="from_date" value="{{ $dates->from }}" class="mc-input"></label>
            <label><span>End date</span><input type="date" name="to_date" value="{{ $dates->to }}" class="mc-input"></label>
        </div>

        <section class="rc-card" aria-labelledby="report-parts">
            <div class="rc-card-head justify-between"><h2 id="report-parts">What to put in</h2><p data-live="days">{{ $dates->days() }}</p></div>
            @foreach($parts as $key => $name)
                <div class="rp-pick">
                    <label>
                        <input type="checkbox" name="put[]" value="{{ $key }}" @checked(in_array($key, $put, true))>
                        <span>
                            <b>{{ $name }}</b>
                            @if($key === $service::LIMITS)
                                <small data-live="limits">{{ $limitCount === 0 ? 'No limit in these dates' : $limitCount.' '.Str::plural('limit', $limitCount).', and what was spent' }}</small>
                            @else
                                <small data-live="{{ $key }}">{{ $service::entries($money[$key]['rows']->count()) }}@if($money[$key]['note']). {{ $money[$key]['note'] }}@endif</small>
                            @endif
                        </span>
                    </label>
                    @if($key !== $service::LIMITS)
                        @php
                            $rows = $money[$key]['rows'];
                            $csv = [
                                'module' => $key === 'personal' ? 'personal_expenses' : $key, 'preset' => 'custom',
                                'from_date' => $dates->from ?? ($rows->first()['date'] ?? today())->toDateString(),
                                'to_date' => $dates->to ?? ($rows->last()['date'] ?? today())->toDateString(),
                            ];
                        @endphp
                        <strong data-live="{{ $key }}-total">{{ $service::rupees($money[$key]['total']) }}</strong>
                        <a href="{{ route('reports.export', $csv) }}" class="bulk-btn" data-live="{{ $key }}-csv" aria-label="{{ $name }} as CSV">CSV</a>
                    @endif
                </div>
            @endforeach
            <div class="rp-shows">
                @foreach($shows as $key => $label)
                    <label><input type="checkbox" name="show[]" value="{{ $key }}" @checked(in_array($key, $show, true))> {{ $label }}</label>
                @endforeach
            </div>
            <div class="rp-foot">
                <p data-report-count aria-live="polite"></p>
                <button type="submit" class="bulk-btn rec-dark">Open the PDF page</button>
            </div>
        </section>
    </form>
</x-app-layout>
