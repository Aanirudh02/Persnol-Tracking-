{{-- What the app asks: still running, another timing, the same item, and the items it found. --}}
@if($quiet->isNotEmpty() || $timingChanges->isNotEmpty() || $same->isNotEmpty())
    <section class="rc-card" aria-labelledby="rc-questions">
        <div class="rc-card-head"><h2 id="rc-questions">Please check</h2></div>
        <ul class="divide-y divide-slate-100">
            @foreach($quiet as $row)
                <li class="rc-ask">
                    <div>
                        <b>Is {{ $row['mark']->name }} still running?</b>
                        <span>{{ $row['mark']->timing()->label() }} · {{ $row['last'] ? 'last '.$money($row['last']['amount']).' on '.$row['last']['date']->format('d M Y') : 'no entry yet' }}</span>
                    </div>
                    <div class="rc-ask-do">
                        <form method="POST" action="{{ route('recurring.running', $row['mark']) }}">@csrf<button type="submit" class="bulk-btn">Still running</button></form>
                        <button type="button" class="bulk-btn is-danger" data-rec-open="stop" data-action="{{ route('recurring.stop', $row['mark']) }}" data-name="{{ $row['mark']->name }}" data-values="{{ json_encode(['stopped_on' => ($row['last']['date'] ?? today())->toDateString()]) }}">It stopped</button>
                    </div>
                </li>
            @endforeach
            @foreach($timingChanges as $row)
                @php $change = $row['timing_change']; @endphp
                <li class="rc-ask">
                    <div>
                        <b>{{ $row['mark']->name }} now comes about every {{ $change['gap'] === 1 ? 'day' : $change['gap'].' days' }}. Change it?</b>
                        <span>Now set to {{ $row['mark']->timing()->label() }} · seen in the last {{ $change['times'] }} entries</span>
                    </div>
                    <form method="POST" action="{{ route('recurring.timing', $row['mark']) }}" class="rc-ask-do">
                        @csrf
                        <input type="hidden" name="timing" value="{{ $change['timing']->value() }}">
                        <button type="submit" class="bulk-btn rec-dark">Change to {{ $change['timing']->label() }}</button>
                        <button type="submit" name="keep" value="1" class="bulk-btn">Keep {{ $row['mark']->timing()->label() }}</button>
                    </form>
                </li>
            @endforeach
            @foreach($same as $question)
                <li class="rc-ask">
                    <div>
                        <b>Is “{{ $question['last']['description'] }}” the same as {{ $question['mark']->name }}?</b>
                        <span>{{ $question['times'] }} {{ Str::plural('entry', $question['times']) }} · last {{ $money($question['last']['amount']) }} on {{ $question['last']['date']->format('d M Y') }}</span>
                    </div>
                    <form method="POST" action="{{ route('recurring.same', $question['mark']) }}" class="rc-ask-do">
                        @csrf
                        <input type="hidden" name="key" value="{{ $question['key'] }}">
                        <button type="submit" name="same" value="1" class="bulk-btn rec-dark">Yes, the same</button>
                        <button type="submit" name="same" value="0" class="bulk-btn">No</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if($found->isNotEmpty())
    <section class="rc-card" aria-labelledby="rc-found">
        <div class="rc-card-head"><h2 id="rc-found">Found by the app</h2><p>These repeat in your entries. Change the timing if it is wrong, then track. Open a name for its graph and every entry.</p></div>
        <div class="rc-scroll">
            <table class="rc">
                <thead><tr><th>Name</th><th class="rc-w-l">Seen</th><th class="rc-num rc-w-m">Last amount</th><th class="rc-w-found">How often</th></tr></thead>
                <tbody>
                @foreach($found as $item)
                    @php
                        $name = $item['name'];
                        $isCategory = $item['category_id'] !== null;
                        $gap = $item['guess']['gap'];
                        $often = match (true) { $gap === 0 => 'at no fixed time', $gap === 1 => 'about every day', default => 'about every '.$gap.' days' };
                        $category = $categoryLabels[$item['last']['category_id']] ?? null;
                        $historyUrl = route('recurring.history', ['book' => $book, ...($isCategory ? ['category' => $item['category_id']] : ['entry' => $item['last']['id']])]);
                    @endphp
                    <tr>
                        <td class="rc-name">
                            <a href="{{ $historyUrl }}" class="rc-hist" data-under="{{ $money($item['last']['amount']) }}" aria-label="History of {{ $name }}">{{ $name }}</a>
                            @if($category && ! $isCategory)<small>In {{ $category }}</small>@endif
                            @if(count($item['names']) > 1)
                                <small>{{ $isCategory ? 'Everything in this category' : 'Together' }}: {{ implode(', ', array_slice($item['names'], 0, 4)) }}{{ count($item['names']) > 4 ? ' and '.(count($item['names']) - 4).' more' : '' }}</small>
                            @endif
                            <a href="{{ $historyUrl }}" class="rc-history" aria-label="History: {{ $name }}">History</a>
                        </td>
                        <td data-l="Seen"><span>{{ $item['guess']['times'] }} times, {{ $often }}</span><small>{{ $money($item['entries']->sum('amount')) }} in all</small></td>
                        <td class="rc-num" data-l="Last amount"><b>{{ $money($item['last']['amount']) }}</b><small>{{ $item['last']['date']->format('d M Y') }}</small></td>
                        <td class="rc-found">@include('finance.recurring._found_form')</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
