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
        <div class="rc-card-head"><h2 id="rc-found">Found by the app</h2><p>These repeat in your entries. Change the timing if it is wrong, then track. Open History to see every entry.</p></div>
        <ul class="divide-y divide-slate-100">
            @foreach($found as $item)
                @php
                    $name = $item['name'];
                    $isCategory = $item['category_id'] !== null;
                    $gap = $item['guess']['gap'];
                    $often = match (true) { $gap === 0 => 'at no fixed time', $gap === 1 => 'about every day', default => 'about every '.$gap.' days' };
                    $history = $item['entries']->reverse()->values();
                    $editQuery = $isCategory ? ['category' => $item['category_id']] : ['entry' => $item['last']['id'], 'keys' => $item['keys']];
                @endphp
                <li class="rc-ask">
                    <div>
                        <b>{{ $name }}</b>
                        <span>{{ $item['guess']['times'] }} times, {{ $often }} · last {{ $money($item['last']['amount']) }} on {{ $item['last']['date']->format('d M Y') }}</span>
                        @if(count($item['names']) > 1)
                            <span>{{ $isCategory ? 'Everything in this category' : 'Together' }}: {{ implode(', ', array_slice($item['names'], 0, 4)) }}{{ count($item['names']) > 4 ? ' and '.(count($item['names']) - 4).' more' : '' }}</span>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('recurring.store', $book) }}" class="rc-ask-do">
                        @csrf
                        <input type="hidden" name="name" value="{{ $name }}">
                        <input type="hidden" name="category_id" value="{{ $incoming ? '' : ($item['category_id'] ?? $item['last']['category_id']) }}">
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
                    <details class="rc-hist">
                        <summary>History · {{ $money($item['entries']->sum('amount')) }} in all</summary>
                        <ol tabindex="0" aria-label="History of {{ $name }}">
                            @foreach($history as $entry)
                                @php
                                    $before = $history[$loop->index + 1] ?? null;
                                    $days = $before ? (int) $before['date']->copy()->startOfDay()->diffInDays($entry['date']->copy()->startOfDay()) : null;
                                @endphp
                                <li>
                                    <time datetime="{{ $entry['date']->toDateString() }}">{{ $entry['date']->format('d M Y') }}</time>
                                    <a href="{{ route(['normal' => 'expenses.show', 'personal' => 'personal-expenses.show', 'income' => 'income.show'][$book], $entry['id']) }}">{{ $entry['description'] ?: 'No description' }}</a>
                                    <strong>{{ $money($entry['amount']) }}</strong>
                                    <em>{{ match (true) { $days === null => 'First entry', $days === 0 => 'Same day', default => $days.' '.Str::plural('day', $days).' after the one before' } }}</em>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                </li>
            @endforeach
        </ul>
    </section>
@endif
