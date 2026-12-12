<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daily Cash Register {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 12px; color: #0f172a; background: #f1f5f9; }
        .action-bar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 24px; background: #fff; border-bottom: 1px solid #e2e8f0; }
        .action-bar strong { font-size: 14px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 10px; border: 0; font-weight: 700; font-size: 12px; cursor: pointer; text-decoration: none; }
        .btn-back { background: #f1f5f9; color: #334155; }
        .btn-print { background: #0f172a; color: #fff; }
        .page { max-width: 1080px; margin: 24px auto; padding: 32px; background: #fff; border-radius: 16px; box-shadow: 0 2px 10px rgba(15, 23, 42, .06); }
        header.doc { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; padding-bottom: 14px; border-bottom: 2px solid #0f172a; margin-bottom: 20px; }
        h1 { font-size: 20px; letter-spacing: -.02em; }
        h2 { font-size: 14px; margin: 26px 0 8px; }
        h3 { font-size: 13px; margin: 18px 0 6px; }
        .muted { color: #64748b; }
        .small { font-size: 10.5px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        th { background: #f8fafc; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #475569; }
        td.num, th.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tfoot td { font-weight: 800; border-top: 2px solid #0f172a; background: #f8fafc; }
        tr.total-row td { font-weight: 800; background: #f8fafc; }
        tr.page-total td { border-top: 1px solid #94a3b8; color: #334155; }
        tr.month-total td { border-top: 2px solid #0f172a; }
        tr.grand-total td { border-top: 2px solid #0f172a; border-bottom: 2px solid #0f172a; background: #eef2ff; }
        tr.month-till-now td { background: #fffbeb; }
        .page-caption { margin: 12px 0 4px; font-size: 11px; font-weight: 700; color: #334155; }
        .month-summary { margin-top: 14px; }
        .in { color: #047857; }
        .out { color: #be123c; }
        .adj { color: #b45309; }
        .tag { display: inline-block; padding: 1px 6px; border-radius: 999px; font-size: 9.5px; font-weight: 700; background: #ede9fe; color: #6d28d9; }
        .tag-closed { background: #e2e8f0; color: #0f172a; }
        .tag-done { background: #d1fae5; color: #065f46; }
        .summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin: 8px 0 4px; }
        .summary div { border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 10px; }
        .summary span { display: block; font-size: 9.5px; text-transform: uppercase; color: #64748b; font-weight: 700; }
        .summary b { font-size: 14px; }
        .tally-lines td { border-bottom: 0; padding-top: 2px; padding-bottom: 2px; font-size: 11px; color: #334155; }
        .tally-lines.last td { border-bottom: 1px solid #e2e8f0; padding-bottom: 5px; }
        .paid-from { line-height: 1.5; }
        tr.has-tallies td { border-bottom: 0; }
        .empty { padding: 10px; color: #94a3b8; }
        .check { margin: 6px 0 0; padding: 6px 10px; border-radius: 8px; font-size: 11px; font-weight: 700; }
        .check-ok { background: #ecfdf5; color: #065f46; }
        .check-bad { background: #fff1f2; color: #9f1239; }
        @page { size: A4; margin: 10mm; }
        @media print {
            body { background: #fff; font-size: 10.5px; }
            section.list-section { break-before: page; }
            .no-print { display: none !important; }
            .page { margin: 0; padding: 0; box-shadow: none; border-radius: 0; max-width: none; }
            tr { break-inside: avoid; }
            .ledger-page + .ledger-page { break-before: page; }
            section.type-ledger + section.type-ledger { break-before: page; }
            .ledger-page { break-inside: avoid; }
            .month-summary { break-inside: avoid; }
            section.type-ledger { break-inside: auto; }
        }
        @media (max-width: 640px) {
            .page { margin: 0; padding: 16px; border-radius: 0; }
            .table-wrap { overflow-x: auto; }
        }
    </style>
</head>
<body>
    @php
        $money = fn (float $value): string => '₹'.number_format($value, 2);
        $signed = fn (float $value): string => ($value > 0 ? '+' : ($value < 0 ? '−' : '')).'₹'.number_format(abs($value), 2);
    @endphp

    <div class="action-bar no-print">
        <strong>🧾 Daily Cash Register statement</strong>
        <div style="display:flex;gap:8px">
            <a href="{{ route('daily-balances.index') }}" class="btn btn-back">← Register</a>
            <button type="button" onclick="window.print()" class="btn btn-print">🖨️ Print / Save as PDF</button>
        </div>
    </div>

    <div class="page">
        <header class="doc">
            <div>
                <h1>Daily Cash Register Statement</h1>
                <p class="muted">{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }} · {{ implode(', ', $types) }}</p>
            </div>
            <p class="muted small">Generated {{ now()->format('d M Y, H:i') }} · not stored</p>
        </header>

        {{-- 1. Each type with its own before / after balance (never combined) --}}
        @foreach($types as $type)
            @php
                $typeDays = collect($days)->map(fn (array $day) => $day['categories'][$type] ?? null)->filter();
                $firstDay = $typeDays->first();
                $lastDay = $typeDays->last();
                $sumIn = (float) $typeDays->sum('inflow');
                $sumOut = (float) $typeDays->sum('outflow');
                $sumAdj = (float) $typeDays->sum('adjustment');
                $sumSeparate = (float) $typeDays->sum('separate_inflow');
            @endphp
            <section class="type-ledger">
                <h2>{{ $type }} — balance before &amp; after</h2>
                <div class="summary">
                    <div><span>Before ({{ $from->format('d M') }})</span><b>{{ $money((float) ($firstDay['opening'] ?? 0)) }}</b></div>
                    <div><span>Income</span><b class="in">+{{ $money($sumIn) }}</b></div>
                    <div><span>Expense</span><b class="out">−{{ $money($sumOut) }}</b></div>
                    <div><span>Adjustments</span><b class="adj">{{ $signed($sumAdj) }}</b></div>
                    <div><span>After ({{ $to->format('d M') }})</span><b>{{ $money((float) ($lastDay['closing'] ?? 0)) }}</b></div>
                </div>
                @if($sumSeparate > 0)
                    <p class="small muted">Includes {{ $money($sumSeparate) }} separate income, shown on its own day and not carried to the next day.</p>
                @endif
                @php
                    $ledger = $ledgers[$type];
                    $pageCount = count($ledger['pages']);
                    $totalCells = fn (array $total): string => '<td class="num">'.e($money($total['opening'])).'</td>'
                        .'<td class="num in">'.e($money($total['inflow'])).'</td>'
                        .'<td class="num out">'.e($money($total['outflow'])).'</td>'
                        .'<td class="num adj">'.e($signed($total['adjustment'])).'</td>'
                        .'<td class="num">'.e($money($total['closing'])).'</td><td></td>';
                @endphp
                {{-- One table per printed page: a month starts a new page, every page and month has its own total --}}
                @foreach($ledger['pages'] as $pageIndex => $page)
                    @php
                        $monthTotal = $page['month_total'];
                        $isOnlyPageOfMonth = $monthTotal && count($monthTotal['rows']) === count($page['rows']);
                    @endphp
                    <div class="table-wrap ledger-page">
                        <p class="page-caption">{{ $type }} · {{ $page['month'] }} <span class="muted">· page {{ $pageIndex + 1 }} of {{ $pageCount }}</span></p>
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th class="num">Before</th>
                                    <th class="num">Income (+)</th>
                                    <th class="num">Expense (−)</th>
                                    <th class="num">Adjustment</th>
                                    <th class="num">After</th>
                                    <th>Adjustment note</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($page['rows'] as $cat)
                                    <tr>
                                        <td style="white-space:nowrap">{{ $cat['date']->format('d M Y, D') }}</td>
                                        <td class="num">{{ $money((float) $cat['opening']) }}</td>
                                        <td class="num in">
                                            {{ $cat['inflow'] > 0 ? $money((float) $cat['inflow']) : '—' }}
                                            @if(($cat['separate_inflow'] ?? 0) > 0)
                                                <div class="small">incl. {{ $money((float) $cat['separate_inflow']) }} separate</div>
                                            @endif
                                        </td>
                                        <td class="num out">{{ $cat['outflow'] > 0 ? $money((float) $cat['outflow']) : '—' }}</td>
                                        <td class="num adj">{{ (float) $cat['adjustment'] !== 0.0 ? $signed((float) $cat['adjustment']) : '—' }}</td>
                                        <td class="num">
                                            <b>{{ $money((float) $cat['closing']) }}</b>
                                            @if(abs((float) ($cat['carry_forward'] ?? $cat['closing']) - (float) $cat['closing']) >= 0.01)
                                                <div class="small muted">carried {{ $money((float) $cat['carry_forward']) }}</div>
                                            @endif
                                        </td>
                                        <td class="small">{{ $cat['adjustment_note'] }}</td>
                                    </tr>
                                @endforeach
                                @unless($isOnlyPageOfMonth)
                                    <tr class="total-row page-total">
                                        <td>Page {{ $pageIndex + 1 }} total</td>
                                        {!! $totalCells($page['page_total']) !!}
                                    </tr>
                                @endunless
                                @if($monthTotal)
                                    <tr class="total-row month-total">
                                        <td>{{ $isOnlyPageOfMonth ? 'Page & month total' : 'Month total' }} · {{ $monthTotal['label'] }}</td>
                                        {!! $totalCells($monthTotal) !!}
                                    </tr>
                                @endif
                                @if($loop->last)
                                    <tr class="total-row grand-total">
                                        <td>Grand total · {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</td>
                                        {!! $totalCells($ledger['grand_total']) !!}
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                @endforeach

                {{-- Month-wise totals, then the whole range --}}
                @if(count($ledger['months']) > 1)
                    <div class="table-wrap month-summary">
                        <h3>{{ $type }} — month-wise totals</h3>
                        <table>
                            <thead>
                                <tr>
                                    <th>Month</th>
                                    <th class="num">Before</th>
                                    <th class="num">Income (+)</th>
                                    <th class="num">Expense (−)</th>
                                    <th class="num">Adjustment</th>
                                    <th class="num">After</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ledger['months'] as $month)
                                    <tr @class(['month-till-now' => $month['is_partial']])>
                                        <td><b>{{ $month['label'] }}</b></td>
                                        {!! $totalCells($month) !!}
                                    </tr>
                                @endforeach
                                <tr class="total-row grand-total">
                                    <td>Total · {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</td>
                                    {!! $totalCells($ledger['grand_total']) !!}
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endforeach

        {{-- 2. Income tally: which income covered which expense --}}
        @php
            $listTotalRow = fn (string $label, string $class, int $colspanBefore, float $total, int $colspanAfter): string => '<tr class="total-row '.$class.'"><td colspan="'.$colspanBefore.'">'.e($label).'</td><td class="num">'.e($money($total)).'</td>'.($colspanAfter > 0 ? '<td colspan="'.$colspanAfter.'"></td>' : '').'</tr>';
            $checkLine = function (string $what, float $listTotal, float $registerTotal) use ($money): string {
                $difference = round($listTotal - $registerTotal, 2);

                return abs($difference) < 0.01
                    ? '<p class="check check-ok">✓ '.e($what).' total '.e($money($listTotal)).' matches the register above.</p>'
                    : '<p class="check check-bad">'.e($what).' total '.e($money($listTotal)).' differs from the register ('.e($money($registerTotal)).') by '.e($money(abs($difference))).'.</p>';
            };
        @endphp
        <section class="list-section">
            <h2>Income &amp; tally — which income covered which expense</h2>
            @forelse($incomeList['pages'] as $pageIndex => $page)
                @php $monthTotal = $page['month_total']; @endphp
                <div class="table-wrap ledger-page">
                    <p class="page-caption">Income · {{ $page['month'] }} <span class="muted">· page {{ $pageIndex + 1 }} of {{ count($incomeList['pages']) }}</span></p>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Income</th>
                                <th>Type</th>
                                <th class="num">Amount</th>
                                <th class="num">Tallied</th>
                                <th class="num">Not tallied</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($page['items'] as $income)
                                @php $tallied = (float) $income->tallies->sum('allocated_amount'); @endphp
                                <tr @class(['has-tallies' => $income->tallies->isNotEmpty()])>
                                    <td style="white-space:nowrap">{{ $income->date->format('d M Y') }}</td>
                                    <td>
                                        <b>{{ $income->source ?: 'Income' }}</b>
                                        @if($income->description)<span class="muted"> · {{ $income->description }}</span>@endif
                                        @if($income->keep_separate) <span class="tag">Not carried</span>@endif
                                    </td>
                                    <td>{{ $income->payment_method ?: 'Cash' }}</td>
                                    <td class="num in">{{ $money((float) $income->amount) }}</td>
                                    <td class="num">{{ $money($tallied) }}</td>
                                    <td class="num">{{ $money(max(0, (float) $income->amount - $tallied)) }}</td>
                                </tr>
                                @foreach($income->tallies as $tally)
                                    <tr @class(['tally-lines', 'last' => $loop->last])>
                                        <td></td>
                                        <td colspan="3">↳ {{ $tally->expense?->date?->format('d M Y') }} · {{ $tally->expense?->description ?? 'Deleted expense' }}@if($tally->notes) <span class="muted">({{ $tally->notes }})</span>@endif</td>
                                        <td class="num out">{{ $money((float) $tally->allocated_amount) }}</td>
                                        <td></td>
                                    </tr>
                                @endforeach
                            @endforeach
                            @unless($monthTotal && $monthTotal['is_single_page'])
                                {!! $listTotalRow('Page '.($pageIndex + 1).' total ('.$page['page_count'].' '.Str::plural('income', $page['page_count']).')', 'page-total', 3, $page['page_total'], 2) !!}
                            @endunless
                            @if($monthTotal)
                                {!! $listTotalRow(($monthTotal['is_single_page'] ? 'Page & month total' : 'Month total').' · '.$monthTotal['label'].' ('.$monthTotal['count'].')', 'month-total', 3, $monthTotal['total'], 2) !!}
                            @endif
                            @if($loop->last)
                                {!! $listTotalRow('Income total · '.$from->format('d M Y').' – '.$to->format('d M Y').' ('.$incomeList['count'].')', 'grand-total', 3, $incomeList['total'], 2) !!}
                            @endif
                        </tbody>
                    </table>
                </div>
            @empty
                <p class="empty">No income in this range for {{ implode(', ', $types) }}.</p>
            @endforelse
            @if(count($incomeList['months']) > 1)
                <div class="table-wrap month-summary">
                    <h3>Income — month-wise totals</h3>
                    <table>
                        <thead><tr><th>Month</th><th class="num">Items</th><th class="num">Total</th></tr></thead>
                        <tbody>
                            @foreach($incomeList['months'] as $month)
                                <tr @class(['month-till-now' => $month['is_partial']])><td><b>{{ $month['label'] }}</b></td><td class="num">{{ $month['count'] }}</td><td class="num">{{ $money($month['total']) }}</td></tr>
                            @endforeach
                            <tr class="total-row grand-total"><td>Total</td><td class="num">{{ $incomeList['count'] }}</td><td class="num">{{ $money($incomeList['total']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            @endif
            {!! $checkLine('Income', $incomeList['total'], $registerIncome) !!}
        </section>

        {{-- 3. Expenses with the income that paid for them --}}
        <section class="list-section">
            <h2>Expenses &amp; the income they were tallied to</h2>
            <p class="small muted">Money that left your wallet: settled expenses are included; expenses a friend paid fully and unlogged ones are not, the same as the register.</p>
            @forelse($expenseList['pages'] as $pageIndex => $page)
                @php $monthTotal = $page['month_total']; @endphp
                <div class="table-wrap ledger-page">
                    <p class="page-caption">Expenses · {{ $page['month'] }} <span class="muted">· page {{ $pageIndex + 1 }} of {{ count($expenseList['pages']) }}</span></p>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Expense</th>
                                <th>Type</th>
                                <th class="num">Amount</th>
                                <th>Paid from income</th>
                                <th class="num">Income left</th>
                                <th class="num">Expense remaining</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($page['items'] as $expense)
                                @php
                                    $breakdown = collect($expense->paymentBreakdownAmounts())->only($types);
                                    $tallied = (float) $expense->incomeTallies->sum('allocated_amount');
                                    $remaining = round($expense->untalliedAmount(), 2);
                                @endphp
                                <tr>
                                    <td style="white-space:nowrap">{{ $expense->date->format('d M Y') }}</td>
                                    <td>
                                        {{ $expense->description }}
                                        <span class="muted small">· {{ $expense->category?->label ?? 'General' }}</span>
                                        @if($expense->is_closed) <span class="tag tag-closed">Closed</span>@endif
                                    </td>
                                    <td>{{ $breakdown->map(fn ($amount, $method) => $method.' '.$money((float) $amount))->implode(', ') }}</td>
                                    <td class="num out">{{ $money((float) $breakdown->sum()) }}</td>
                                    <td class="small">
                                        @forelse($expense->incomeTallies as $tally)
                                            <div class="paid-from">
                                                <b>{{ $tally->income?->source ?? 'Income' }}</b>
                                                <span class="muted">· {{ $tally->income?->date?->format('d M') }}@if($tally->income) · of {{ $money((float) $tally->income->amount) }}@endif</span>
                                                @if($expense->incomeTallies->count() > 1 || $remaining > 0)
                                                    <span class="tag">{{ $money((float) $tally->allocated_amount) }} tallied</span>
                                                @endif
                                            </div>
                                        @empty
                                            <span class="muted">—</span>
                                        @endforelse
                                    </td>
                                    <td class="num">
                                        @forelse($expense->incomeTallies as $tally)
                                            <div class="paid-from">{{ $money($tally->income ? max(0, (float) $tally->income->amount - (float) $tally->income->tallies->sum('allocated_amount')) : 0) }}</div>
                                        @empty
                                            <span class="muted">—</span>
                                        @endforelse
                                    </td>
                                    <td class="num">
                                        @if($remaining <= 0)
                                            <span class="tag tag-done">✓ Nil</span>
                                        @else
                                            <b class="adj">{{ $money($remaining) }}</b>
                                            @if($tallied > 0)
                                                <div class="small muted">{{ $money($tallied) }} tallied</div>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            @unless($monthTotal && $monthTotal['is_single_page'])
                                {!! $listTotalRow('Page '.($pageIndex + 1).' total ('.$page['page_count'].' '.Str::plural('expense', $page['page_count']).')', 'page-total', 3, $page['page_total'], 3) !!}
                            @endunless
                            @if($monthTotal)
                                {!! $listTotalRow(($monthTotal['is_single_page'] ? 'Page & month total' : 'Month total').' · '.$monthTotal['label'].' ('.$monthTotal['count'].')', 'month-total', 3, $monthTotal['total'], 3) !!}
                            @endif
                            @if($loop->last)
                                {!! $listTotalRow('Expense total · '.$from->format('d M Y').' – '.$to->format('d M Y').' ('.$expenseList['count'].')', 'grand-total', 3, $expenseList['total'], 3) !!}
                            @endif
                        </tbody>
                    </table>
                </div>
            @empty
                <p class="empty">No expenses in this range for {{ implode(', ', $types) }}.</p>
            @endforelse
            @if(count($expenseList['months']) > 1)
                <div class="table-wrap month-summary">
                    <h3>Expenses — month-wise totals</h3>
                    <table>
                        <thead><tr><th>Month</th><th class="num">Items</th><th class="num">Total</th></tr></thead>
                        <tbody>
                            @foreach($expenseList['months'] as $month)
                                <tr @class(['month-till-now' => $month['is_partial']])><td><b>{{ $month['label'] }}</b></td><td class="num">{{ $month['count'] }}</td><td class="num">{{ $money($month['total']) }}</td></tr>
                            @endforeach
                            <tr class="total-row grand-total"><td>Total</td><td class="num">{{ $expenseList['count'] }}</td><td class="num">{{ $money($expenseList['total']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            @endif
            {!! $checkLine('Expense', $expenseList['total'], $registerExpense) !!}
        </section>

        @if($moneyBackRows->isNotEmpty())
            {{-- 3b. Money that came back or was given back: not income, not expense --}}
            <section class="list-section">
                <h2>Money back &amp; change</h2>
                <p class="small muted">Not income and not expense, but money in or out of the wallet that day: change that came back another way, given back, refunds and money paid back. The register above includes them.</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Date</th><th>What</th><th>Type</th><th class="num">In</th><th class="num">Out</th></tr></thead>
                        <tbody>
                            @foreach($moneyBackRows as $row)
                                <tr>
                                    <td style="white-space:nowrap">{{ $row['date']->format('d M Y') }}</td>
                                    <td>{{ $row['label'] }}</td>
                                    <td>{{ $row['type'] }}</td>
                                    <td class="num in">{{ $row['is_in'] ? $money($row['amount']) : '' }}</td>
                                    <td class="num out">{{ $row['is_in'] ? '' : $money($row['amount']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="total-row grand-total"><td colspan="3">Money back total ({{ $moneyBackRows->count() }})</td><td class="num">{{ $money($moneyBackIn) }}</td><td class="num">{{ $money($moneyBackOut) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        {{-- 4. Adjustment notes --}}
        <section class="notes-section">
        <h2>Adjustments &amp; notes</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th class="num">Adjustment</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($adjustments as $adjustment)
                        <tr>
                            <td style="white-space:nowrap">{{ $adjustment['date']->format('d M Y') }}</td>
                            <td>{{ $adjustment['type'] }}</td>
                            <td class="num adj">{{ $signed($adjustment['amount']) }}</td>
                            <td>{{ $adjustment['note'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty">No adjustments in this range.</td></tr>
                    @endforelse
                    @foreach($dayNotes as $dayNote)
                        <tr>
                            <td style="white-space:nowrap">{{ $dayNote['date']->format('d M Y') }}</td>
                            <td>Day note</td>
                            <td class="num">—</td>
                            <td>{{ $dayNote['note'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        </section>
    </div>

    <script>
        window.addEventListener('load', () => setTimeout(() => window.print(), 600));
    </script>
</body>
</html>
