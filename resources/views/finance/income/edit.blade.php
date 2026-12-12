<x-app-layout title="Edit Money Received">
    <div class="mx-auto max-w-3xl space-y-3">
        <x-form-header :back="route('income.index')" back-label="Back to Income" title="Edit Money Received" subtitle="Update the amount, source and payment method." />

        <div>
            @include('finance.income._form', ['formId' => 'edit-income-form', 'action' => route('income.update', $income), 'income' => $income])
            <x-confirm-dialog />
            @php
                $savedTallies = $income->tallies->map(fn ($tally): array => [
                    'label' => ($tally->expense?->description ?: 'Expense').($tally->expense?->date ? ' · '.$tally->expense->date->format('d M Y') : ''),
                    'detail' => '₹'.number_format((float) $tally->allocated_amount, 2).' tallied',
                ])->values();
                $incomeBeforeEdit = [
                    'tallyMode' => $income->tally_mode ?? 'separate',
                    'keepSeparate' => (bool) $income->keep_separate,
                    'tallies' => $savedTallies,
                    'talliedTotal' => round((float) $income->tallies->sum('allocated_amount'), 2),
                ];
            @endphp
            <script>
                // Before saving, spell out what switching a tallied income to Standalone, or changing
                // "Don't carry to next day", will do. Registered before the linked-debt prompt so it runs first.
                (() => {
                    const form = document.getElementById('edit-income-form');
                    const original = @js($incomeBeforeEdit);
                    const money = (value) => '₹' + Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    const nextDay = (dateStr) => {
                        const date = new Date(dateStr + 'T00:00:00');
                        date.setDate(date.getDate() + 1);
                        return date.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
                    };
                    let confirmed = false;

                    form.addEventListener('submit', async (event) => {
                        if (confirmed) return;

                        const mode = form.querySelector('input[name="tally_mode"]').value;
                        const keepSeparate = form.querySelector('input[name="keep_separate"]').value === '1';
                        const amount = parseFloat(form.querySelector('[name="amount"]').value) || 0;
                        const method = form.querySelector('[name="payment_method"]').value;
                        const date = form.querySelector('[name="date"]').value;

                        const toStandalone = mode === 'separate' && original.tallyMode !== 'separate' && original.tallies.length > 0;
                        const carryChanged = keepSeparate !== original.keepSeparate;
                        if (!toStandalone && !carryChanged) return;

                        event.preventDefault();
                        event.stopImmediatePropagation();

                        const messages = [];
                        if (toStandalone) {
                            messages.push(`This income has ${money(original.talliedTotal)} tallied against ${original.tallies.length} expense(s). Switching to Standalone keeps these tallies (they are not removed), but the income will no longer offer "+ Tally Expenses". To undo a tally, remove it on this income's Tally page.`);
                        }
                        if (carryChanged) {
                            messages.push(keepSeparate
                                ? `Daily Cash Register: ${money(amount)} will count on its own day only. From ${nextDay(date)} the ${method} opening balance will be ${money(amount)} LOWER.`
                                : `Daily Cash Register: ${money(amount)} will be carried forward. From ${nextDay(date)} the ${method} opening balance will be ${money(amount)} HIGHER.`);
                        }

                        const ok = await window.confirmDialog({
                            title: 'Are you sure?',
                            message: messages.join(' '),
                            lines: toStandalone ? original.tallies : [],
                            footnote: toStandalone ? 'Tallied expenses listed above stay tallied.' : '',
                            confirmLabel: 'Yes, save changes',
                            tone: 'warning',
                        });
                        if (!ok) return;

                        confirmed = true;
                        form.requestSubmit ? form.requestSubmit() : form.submit();
                    });
                })();
            </script>
            <x-linked-sync-prompt form-id="edit-income-form" :linked="$creditLinked ?? []" target-label="the linked debt" />
        </div>
    </div>
</x-app-layout>
