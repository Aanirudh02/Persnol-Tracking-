// Keyboard-first Add / Edit income form, in the expense form's style.
// Markup: resources/views/finance/income/_form.blade.php.
//  - Enter moves to the next field (Shift+Enter: previous) and never saves; Ctrl+Enter saves.
//  - Payment method and tally option are chips: 1–9 or ← → pick, Enter moves on.
//  - Alt+K: Don't carry to next day. Alt+O: More (screenshots, notes). Never Alt+D/E/F/G (browser menus, Gemini).

import { initRecurringHint } from './recurring-hint.js';

const num = (value) => Number(String(value ?? '').replace(/,/g, '')) || 0;
const isShown = (element) => !!element && element.getClientRects().length > 0;

const KEYMAP = [
    ['Moving around'],
    ['Enter', 'Next field (Shift+Enter: previous). Enter never saves.'],
    ['Dropdowns'],
    ['Enter / ↓ / start typing', 'Open the list (typing also filters)'],
    ['↑ ↓ then Enter', 'Pick, and jump to the next field'],
    ['Payment method'],
    ['1 – 9 or ← →', 'Pick'],
    ['Tally option'],
    ['1 / 2 / 3 or ← →', 'Tally current / Tally for future / Standalone'],
    ['Option rows'],
    ['Alt+K', "Don't carry to next day"], ['Alt+O', 'More: screenshots, notes'],
    ['Space on a row', 'Turn it on / off (Enter skips it)'],
    ['Date'],
    ['T / Y', 'Today / yesterday'],
    ['Save'],
    ['Ctrl+Enter', 'Save'], ['Ctrl+Shift+Enter', 'Save & add another (Add income page)'], ['?', 'This list'],
];

function initIncomeForm(form) {
    const config = JSON.parse(form.dataset.config);
    const el = (name) => form.querySelector(`[data-if="${name}"]`);
    const row = (key) => form.querySelector(`[data-row="${key}"]`);
    const methods = config.methods.length ? config.methods : ['Cash'];
    const modes = config.tallyModes;
    const state = {
        pay: methods.includes(config.method) ? config.method : methods[0],
        tally: modes.some((mode) => mode.key === config.tallyMode) ? config.tallyMode : 'separate',
    };
    const fields = {
        amount: el('amount'), payChips: el('pay-chips'), payment: el('payment-method'), tallyChips: el('tally-chips'),
        tally: el('tally-mode'), tallyHint: el('tally-hint'), keep: el('keep-separate'), date: el('date'), msg: el('msg'),
    };

    const chip = (key, label, on) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.className = `xf-kc${on ? ' on' : ''}`;
        const kbd = document.createElement('kbd');
        kbd.textContent = key;
        button.append(kbd, label);
        return button;
    };

    /* ---------- chips ---------- */
    function renderPay() {
        fields.payChips.replaceChildren(...methods.map((method, index) => {
            const button = chip(index < 9 ? String(index + 1) : '', method, method === state.pay);
            button.dataset.pick = method;
            return button;
        }));
        fields.payment.value = state.pay;
        el('pay-hint').textContent = `1–${Math.min(methods.length, 9)} or ← →`;
    }

    function renderTally() {
        fields.tallyChips.replaceChildren(...modes.map((mode, index) => {
            const button = chip(String(index + 1), mode.label, mode.key === state.tally);
            button.dataset.pick = mode.key;
            return button;
        }));
        fields.tally.value = state.tally;
        fields.tallyHint.textContent = modes.find((mode) => mode.key === state.tally)?.hint ?? '';
    }

    function chipKeys(box, list, current, pick) {
        box.addEventListener('click', (event) => {
            const button = event.target.closest('[data-pick]');
            if (!button) return;
            pick(button.dataset.pick);
            box.focus();
        });
        box.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.altKey || event.metaKey) return;
            const keys = list();
            const index = keys.indexOf(current());
            if (/^[1-9]$/.test(event.key) && keys[Number(event.key) - 1]) { event.preventDefault(); pick(keys[Number(event.key) - 1]); }
            else if (event.key === 'ArrowRight') { event.preventDefault(); pick(keys[Math.min(keys.length - 1, index + 1)]); }
            else if (event.key === 'ArrowLeft') { event.preventDefault(); pick(keys[Math.max(0, index - 1)]); }
            else if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); window.focusNextField(box, event.shiftKey ? -1 : 1); }
        });
    }
    chipKeys(fields.payChips, () => methods, () => state.pay, (method) => { state.pay = method; renderPay(); });
    chipKeys(fields.tallyChips, () => modes.map((mode) => mode.key), () => state.tally, (key) => { state.tally = key; renderTally(); });

    /* ---------- option rows ---------- */
    function toggleRow(key, focus = true) {
        const box = row(key);
        if (!box) return;
        const open = !box.classList.contains('open');
        box.classList.toggle('open', open);
        if (key === 'keep') fields.keep.value = open ? '1' : '0';
        if (!focus) return;
        const inside = open && key === 'more' ? box.querySelector('.xf-row-b button.ss-btn, .xf-row-b select, .xf-row-b textarea') : null;
        (isShown(inside) ? inside : box.querySelector('.xf-row-h')).focus();
    }
    form.querySelectorAll('[data-row-toggle]').forEach((button) => {
        button.addEventListener('click', () => toggleRow(button.closest('[data-row]').dataset.row));
    });

    /* ---------- checks and saving (the server checks again) ---------- */
    // Shown under each field by the shared validation (app.js window.formErrors)
    form.feCheck = () => {
        const list = [];
        if (num(fields.amount.value) <= 0) list.push({ field: fields.amount, message: 'Enter the amount.' });
        if (!fields.date.value) list.push({ field: fields.date, message: 'Pick the date.' });
        if (!el('payment-method').value) list.push({ control: el('pay-chips'), message: 'Pick the payment method.', label: 'Payment method' });
        return list;
    };
    form.addEventListener('fe:invalid', () => { el('add-another').value = '0'; });

    const save = (another = false) => {
        if (another && !el('save-another')) return;
        el('add-another').value = another ? '1' : '0';
        form.requestSubmit(el('save'));
    };
    el('save-another')?.addEventListener('click', () => save(true));

    /* ---------- keyboard ---------- */
    fields.date.addEventListener('keydown', (event) => {
        const key = event.key.toLowerCase();
        if ((key === 't' || key === 'y') && !event.ctrlKey && !event.altKey) {
            event.preventDefault();
            fields.date.value = key === 't' ? config.today : config.yesterday;
            window.focusNextField(fields.date);
        }
    });

    form.addEventListener('keydown', (event) => {
        const target = event.target;
        const typing = target.matches('input:not([type=checkbox]), textarea');
        if (event.ctrlKey && event.key === 'Enter') { event.preventDefault(); save(event.shiftKey); return; }
        if (event.altKey && !event.ctrlKey && !event.metaKey) {
            const action = { KeyK: () => toggleRow('keep'), KeyO: () => toggleRow('more') }[event.code];
            if (action) { event.preventDefault(); action(); }
            return;
        }
        if (event.ctrlKey || event.metaKey) return;
        if (event.key === '?' && !typing) { event.preventDefault(); window.showKeySheet?.(KEYMAP); return; }
        if (event.key !== 'Enter' || target.tagName === 'TEXTAREA') return;
        // Enter never saves: from a field, a chip strip or an option row it moves on
        if (target.matches('input, .xf-row-h')) {
            event.preventDefault();
            window.focusNextField(target, event.shiftKey ? -1 : 1);
        }
    });

    renderPay();
    renderTally();
    initRecurringHint(form, { description: el('description'), date: fields.date, amount: fields.amount, total: () => num(fields.amount.value) });
    // Duplicate: the description is what usually changes
    if (el('description').hasAttribute('data-select')) setTimeout(() => { el('description').focus(); el('description').select(); });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-income-form]').forEach(initIncomeForm);
});
