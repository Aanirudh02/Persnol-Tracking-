// Compact, keyboard-first Add / Edit expense form (UI redesign part 2).
// Markup: resources/views/components/expense-form.blade.php. Rules (uiredesignplan.md, "UI rules"):
//  1. Split ⇄ "Pay with more than one method" are one switch.
//  2. A row that is off is never saved: its fields are disabled and its has_* flag says 0.
//  3. While Combination / More than one method is on there is at least one payer / line.
//  4. Two lines fill each other; the breakdown must match the bill (or "you paid" with payers).
//  5. GST on moves the cursor to the GST amount; bill = amount + GST.
//  6. Change: the amount stays the real cost; "came back by" never lists Split.
//  7. Changing the category resets the subcategory; a new subcategory is created only on save.
//  8. People (personal): given less change adds up to the bill, an untyped change is worked out; it closes Change received and More than one method.
//  Shortcuts avoid Alt+D, Alt+E and Alt+F (browser menus) and Alt+G (Chrome opens Gemini), so GST is Alt+X.

import { initRecurringHint } from './recurring-hint.js';

const num = (value) => Number(String(value ?? '').replace(/,/g, '')) || 0;
const inr = (value) => `₹${Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const fixed = (value) => (Math.round(value * 100) / 100).toFixed(2);
const short = (value) => fixed(value).replace(/\.00$/, '');
const isShown = (element) => !!element && element.getClientRects().length > 0;

const KEYMAP = [
    ['Moving around'],
    ['Enter', 'Next field (Shift+Enter: previous)'],
    ['Dropdowns (every one in the app)'],
    ['Enter / ↓ / start typing', 'Open the list (typing also filters)'],
    ['↑ ↓ then Enter', 'Pick, and jump to the next field'],
    ['Esc', 'Close the list'],
    ['Subcategory'],
    ['0', 'None'], ['1 – 9', 'Pick that subcategory'], ['+', 'Add a new subcategory (type, Enter)'], ['Enter', 'Done, go to Payment type'], ['Esc', 'Back to Category'],
    ['Payment type'],
    ['1 – 9 or ← →', 'Pick (the last one, Split, opens Pay with more than one method)'],
    ['Option rows'],
    ['Alt+X', 'Include GST (taX)'], ['Alt+R', 'Change received'], ['Alt+M', 'Pay with more than one method'], ['Alt+L', '+ payment line'],
    ['Alt+C', 'Record as combination (normal expenses)'], ['Alt+A', '+ payer'], ['Alt+O', 'More: parent, voluntary, unlogged, photos, notes'],
    ['Space on a row', 'Open / close it (Enter skips it)'],
    ['Date'],
    ['T / Y', 'Today / yesterday'],
    ['Save'],
    ['Ctrl+Enter', 'Save'], ['Ctrl+Shift+Enter', 'Save & add another (Add expense page)'], ['?', 'This list'],
];

function showKeys(keymap = KEYMAP) {
    const overlay = document.createElement('div');
    overlay.className = 'fixed inset-0 flex items-center justify-center bg-black/50 p-4';
    overlay.style.zIndex = '10000';
    overlay.tabIndex = -1;
    const card = document.createElement('div');
    card.className = 'max-h-[85vh] w-full max-w-lg overflow-auto rounded-2xl bg-white p-5 shadow-2xl';
    const heading = document.createElement('div');
    heading.className = 'mb-2 flex items-center justify-between';
    heading.innerHTML = '<h3 class="text-base font-bold text-slate-900">Keyboard shortcuts</h3>';
    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'h-8 w-8 rounded-full bg-slate-100 text-lg';
    closeButton.textContent = '×';
    heading.append(closeButton);
    const table = document.createElement('table');
    table.className = 'xf-keys-table';
    keymap.forEach((entry) => {
        const tr = table.insertRow();
        if (entry.length === 1) {
            tr.className = 'h';
            const cell = tr.insertCell();
            cell.colSpan = 2;
            cell.textContent = entry[0];
            return;
        }
        const keys = tr.insertCell();
        entry[0].split(' / ').forEach((key, index) => {
            if (index) keys.append(' / ');
            const kbd = document.createElement('kbd');
            kbd.textContent = key;
            keys.append(kbd);
        });
        tr.insertCell().textContent = entry[1];
    });
    card.append(heading, table);
    overlay.append(card);
    card.classList.add('xf');
    const close = () => overlay.remove();
    closeButton.addEventListener('click', close);
    overlay.addEventListener('mousedown', (event) => { if (event.target === overlay) close(); });
    overlay.addEventListener('keydown', (event) => {
        event.stopPropagation();
        if (event.key === 'Escape' || event.key === '?' || event.key === 'Enter') { event.preventDefault(); close(); }
    });
    document.body.append(overlay);
    overlay.focus();
}

// Payer who is not a saved friend: created together with the expense (OneTimePersonService)
const NEW_PERSON = 'new';

function setSelect(select, value) {
    if (!select) return;
    const wanted = value === null || value === undefined ? '' : String(value);
    if (wanted !== '' && ![...select.options].some((option) => option.value === wanted)) {
        select.add(new Option(wanted, wanted));
    }
    select.value = wanted;
}

function initExpenseForm(form) {
    const config = JSON.parse(form.dataset.config);
    const el = (name) => form.querySelector(`[data-xf="${name}"]`);
    const row = (key) => form.querySelector(`[data-row="${key}"]`);
    const isOn = (key) => !!row(key)?.classList.contains('open');
    const isPersonal = config.kind === 'personal';
    const methods = config.methods.length ? config.methods : ['Cash'];
    const PAY = [...methods, 'Split'];
    const categories = new Map(config.categories.map((category) => [String(category.id), category]));
    const state = { pay: methods[0], prevPay: methods[0], main: null, sub: '', newSub: '', subHighlight: -1 };
    const fields = {
        amount: el('amount'), gst: el('gst'), gstChip: el('gst-chip'), hasGst: el('has-gst'), gstRow: el('gst-row'),
        description: el('description'), category: el('category'), subWrap: el('sub-wrap'), subChips: el('sub-chips'),
        subAdd: el('sub-add'), subNew: el('sub-new'), newSub: el('new-sub'), payChips: el('pay-chips'), payment: el('payment-method'),
        change: el('change'), gave: el('gave'), added: el('added'), addedBy: el('added-by'), changeMethod: el('change-method'), lines: el('lines'), payers: el('payers'),
        myShare: el('my-share'), myPaid: el('my-paid'), date: el('date'), time: el('time'), notes: el('notes'),
        msg: el('msg'), fuel: el('fuel'), logFuel: el('log-fuel'), people: el('people'), myPart: el('my-part'),
    };
    let lineCount = 0;
    let payerCount = 0;
    let personCount = 0;
    // Change received: gave + added - change = cost. The one worked out from the others: gave, change or amount
    let workedOut = 'gave';

    const toast = (message) => window.showToast?.(message, 'info');
    const bill = () => num(fields.amount.value) + (fields.gstChip.classList.contains('on') ? num(fields.gst.value) : 0);
    const added = () => (isOn('change') ? num(fields.added?.value) : 0);
    const hasPayers = () => isOn('combo') && [...(fields.payers?.querySelectorAll('[data-p="friend"]') || [])].some((select) => select.value);
    const linesTarget = () => (hasPayers() ? (num(fields.myPaid.value) || bill()) : bill());

    /* ---------- option rows ---------- */
    function syncRowFields(key) {
        const box = row(key);
        if (!box) return;
        const body = box.querySelector('.xf-row-b');
        const on = box.classList.contains('open');
        if (!body.hasAttribute('data-keep-enabled')) {
            body.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = !on; });
        }
        const flag = box.querySelector('[data-row-flag]');
        if (flag) flag.value = on ? '1' : '0';
    }

    function focusInto(box) {
        const target = [...box.querySelectorAll('.xf-row-b input:not([type=hidden]), .xf-row-b button.ss-btn, .xf-row-b textarea')]
            .find((field) => !field.disabled && isShown(field));
        (target || box.querySelector('.xf-row-h')).focus();
    }

    function toggleRow(key, force, { quiet = false, focus = true } = {}) {
        const box = row(key);
        if (!box) return;
        const open = force ?? !box.classList.contains('open');
        if (open === box.classList.contains('open')) {
            if (open && focus) focusInto(box);
            return;
        }
        box.classList.toggle('open', open);
        if (key === 'change') workedOut = 'gave';

        if (key === 'split') {
            if (open && state.pay !== 'Split') { state.prevPay = state.pay; state.pay = 'Split'; }
            if (!open && state.pay === 'Split') {
                state.pay = state.prevPay && state.prevPay !== 'Split' ? state.prevPay : methods[0];
                if (!quiet) toast(`Payment type back to ${state.pay}`);
            }
            renderPay();
            if (open && !fields.lines.children.length) {
                addLine(false, { payment_method: methods.find((m) => m.toLowerCase() === 'upi') });
                addLine(false, { payment_method: methods.find((m) => m.toLowerCase() === 'cash') });
            }
            if (!open) fields.lines.replaceChildren();
        }
        if (key === 'combo') {
            if (open && !fields.payers.children.length) addPayer(false);
            if (!open) { fields.payers.replaceChildren(); fields.myShare.value = ''; fields.myPaid.value = ''; }
        }

        if (key === 'people') {
            if (open && !fields.people.children.length) { addPerson(false); addPerson(false, { name: 'Me' }); }
            if (!open) fields.people.replaceChildren();
        }
        // One row decides who paid and how: the others close
        if (open && key === 'people') { toggleRow('change', false, { quiet: true, focus: false }); toggleRow('split', false, { quiet: true, focus: false }); }
        if (open && (key === 'change' || key === 'split')) toggleRow('people', false, { quiet: true, focus: false });

        syncRowFields(key);
        update();
        if (focus) { if (open) focusInto(box); else box.querySelector('.xf-row-h').focus(); }
    }

    form.querySelectorAll('[data-row-toggle]').forEach((button) => {
        button.addEventListener('click', () => toggleRow(button.closest('[data-row]').dataset.row));
    });

    /* ---------- GST ---------- */
    function setGst(on, focus = true) {
        fields.gstChip.classList.toggle('on', on);
        fields.gstRow.classList.toggle('hidden', !on);
        fields.gstRow.classList.toggle('flex', on);
        fields.gst.disabled = !on;
        fields.hasGst.value = on ? '1' : '0';
        if (on && focus) { fields.gst.focus(); fields.gst.select(); }
        update();
    }
    fields.gstChip.addEventListener('click', () => setGst(!fields.gstChip.classList.contains('on')));

    /* ---------- payment type chips ---------- */
    const chip = (key, label, on, data = {}) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.className = `xf-kc${on ? ' on' : ''}`;
        Object.entries(data).forEach(([name, value]) => { button.dataset[name] = value; });
        if (key !== null) {
            const kbd = document.createElement('kbd');
            kbd.textContent = key;
            button.append(kbd);
        }
        button.append(label);
        return button;
    };

    function renderPay() {
        fields.payChips.replaceChildren(...PAY.map((method, index) => {
            const button = chip(index < 9 ? String(index + 1) : null, method === 'Split' ? 'Split ⇢' : method, method === state.pay, { pay: method });
            if (method === 'Split') button.title = 'Opens Pay with more than one method';
            return button;
        }));
        fields.payment.value = state.pay;
        el('pay-hint').textContent = `1–${Math.min(PAY.length, 9)} or ← → · ${PAY.length <= 9 ? PAY.length : 'last'} = split`;
    }

    function setPay(method) {
        if (method !== 'Split') state.prevPay = method;
        state.pay = method;
        renderPay();
        if (method === 'Split' && !isOn('split')) toggleRow('split', true);
        else if (method !== 'Split' && isOn('split')) toggleRow('split', false, { quiet: true, focus: false });
        update();
    }

    fields.payChips.addEventListener('click', (event) => {
        const button = event.target.closest('[data-pay]');
        if (!button) return;
        setPay(button.dataset.pay);
        if (button.dataset.pay !== 'Split') fields.payChips.focus();
    });
    fields.payChips.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.altKey || event.metaKey) return;
        const index = PAY.indexOf(state.pay);
        if (/^[1-9]$/.test(event.key) && PAY[Number(event.key) - 1]) { event.preventDefault(); setPay(PAY[Number(event.key) - 1]); }
        else if (event.key === 'ArrowRight') { event.preventDefault(); setPay(PAY[Math.min(PAY.length - 1, index + 1)]); }
        else if (event.key === 'ArrowLeft') { event.preventDefault(); setPay(PAY[Math.max(0, index - 1)]); }
        else if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); window.focusNextField(fields.payChips, event.shiftKey ? -1 : 1); }
    });

    /* ---------- category and subcategory ---------- */
    const childrenOf = (mainId) => [...categories.values()]
        .filter((category) => String(category.parent) === String(mainId))
        .sort((a, b) => a.name.localeCompare(b.name));

    function subItems() {
        const items = [{ sub: '', label: 'None' }, ...childrenOf(state.main).map((category) => ({ sub: String(category.id), label: category.name }))];
        if (state.newSub) items.push({ sub: 'new', label: `${state.newSub} · new`, isNew: true });
        return items;
    }

    function renderSubs() {
        const main = categories.get(String(state.main));
        fields.newSub.value = state.newSub;
        fields.newSub.disabled = !state.newSub;
        if (!main || main.locked) {
            fields.subWrap.classList.add('hidden');
            return;
        }
        fields.subWrap.classList.remove('hidden');
        const items = subItems();
        const current = state.newSub ? 'new' : state.sub;
        // With no subcategories there is nothing to choose: only "+ Add subcategory", no None chip
        const onlyNone = items.length === 1 && !state.newSub;
        fields.subChips.replaceChildren(
            ...(onlyNone ? [] : items).map((item, index) => {
                const button = chip(index <= 9 ? String(index) : null, item.label, current === item.sub, { sub: item.sub });
                if (item.isNew) button.classList.add('new');
                if (state.subHighlight === index) button.classList.add('hl');
                return button;
            }),
            (() => {
                const add = chip('+', 'Add subcategory', false, { add: '1' });
                add.classList.add('add');
                if (state.subHighlight === items.length) add.classList.add('hl');
                return add;
            })(),
        );
    }

    function renderFuel() {
        if (!fields.fuel) return;
        const category = categories.get(fields.category.value);
        const isFuel = !!category?.fuel;
        fields.fuel.classList.toggle('hidden', !isFuel);
        fields.logFuel.disabled = !isFuel;
        el('fuel-fields').querySelectorAll('input, select').forEach((field) => { field.disabled = !isFuel || !fields.logFuel.checked; });
    }
    fields.logFuel?.addEventListener('change', renderFuel);

    // Rule 7: picking a category in the list sets main and sub; the subcategory starts at None
    function readCategory() {
        const category = categories.get(fields.category.value);
        state.main = category ? String(category.parent || category.id) : null;
        state.sub = category && category.parent ? String(category.id) : '';
        state.newSub = '';
        state.subHighlight = -1;
        fields.subAdd.classList.add('hidden');
        fields.subAdd.classList.remove('flex');
        renderSubs();
        renderFuel();
    }

    fields.category.addEventListener('change', () => {
        readCategory();
        if (!fields.subWrap.classList.contains('hidden')) fields.subChips.focus();
        else fields.payChips.focus();
    });

    function pickSub(index) {
        const items = subItems();
        if (index === items.length) { openSubAdd(); return; }
        const item = items[index];
        if (!item) return;
        if (item.sub === 'new') return;
        state.sub = item.sub;
        state.newSub = '';
        fields.category.value = item.sub || state.main;
        renderSubs();
        renderFuel();
    }

    function openSubAdd() {
        const main = categories.get(String(state.main));
        fields.subAdd.classList.remove('hidden');
        fields.subAdd.classList.add('flex');
        fields.subNew.placeholder = `New subcategory under ${main?.name ?? 'this category'}`;
        fields.subNew.value = '';
        fields.subNew.focus();
    }

    fields.subChips.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.altKey || event.metaKey) return;
        const count = subItems().length + 1;
        if (/^[0-9]$/.test(event.key)) { event.preventDefault(); pickSub(Number(event.key)); }
        else if (event.key === '+' || event.key === '=') { event.preventDefault(); openSubAdd(); }
        else if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            event.preventDefault();
            const start = state.subHighlight < 0 ? subItems().findIndex((item) => item.sub === (state.newSub ? 'new' : state.sub)) : state.subHighlight;
            state.subHighlight = Math.max(0, Math.min(count - 1, start + (event.key === 'ArrowRight' ? 1 : -1)));
            renderSubs();
        } else if (event.key === ' ') { event.preventDefault(); if (state.subHighlight >= 0) pickSub(state.subHighlight); }
        else if (event.key === 'Escape' || event.key === 'Backspace') { event.preventDefault(); event.stopPropagation(); fields.category.ssButton?.focus(); }
        else if (event.key === 'Enter') {
            event.preventDefault();
            event.stopPropagation();
            state.subHighlight = -1;
            renderSubs();
            if (event.shiftKey) fields.category.ssButton?.focus(); else fields.payChips.focus();
        }
    });
    fields.subChips.addEventListener('blur', () => { state.subHighlight = -1; fields.subChips.querySelectorAll('.hl').forEach((button) => button.classList.remove('hl')); });
    fields.subChips.addEventListener('click', (event) => {
        const button = event.target.closest('.xf-kc');
        if (!button) return;
        if (button.dataset.add) { openSubAdd(); return; }
        pickSub([...fields.subChips.children].indexOf(button));
        // A click picks and moves on (the strip is done), like Enter does from the keyboard
        fields.payChips.focus({ preventScroll: true });
    });
    fields.subNew.addEventListener('keydown', (event) => {
        event.stopPropagation();
        if (event.key === 'Enter') {
            event.preventDefault();
            const name = fields.subNew.value.trim();
            if (!name) return;
            const existing = childrenOf(state.main).find((category) => category.name.toLowerCase() === name.toLowerCase());
            fields.subAdd.classList.add('hidden');
            fields.subAdd.classList.remove('flex');
            if (existing) {
                state.sub = String(existing.id);
                state.newSub = '';
                fields.category.value = state.sub;
            } else {
                state.newSub = name;
                state.sub = '';
                fields.category.value = state.main;
                toast(`"${name}" will be created under ${categories.get(String(state.main))?.name} when you save`);
            }
            renderSubs();
            fields.payChips.focus();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            fields.subAdd.classList.add('hidden');
            fields.subAdd.classList.remove('flex');
            fields.subChips.focus();
        }
    });

    /* ---------- payment lines ---------- */
    function addLine(focus, values = {}) {
        if (!fields.lines) return;
        const index = lineCount++;
        const line = document.createElement('div');
        line.className = 'xf-line';
        line.innerHTML = `
            <input class="xf-inp xf-sm" data-l="amount" name="group_expenses[${index}][amount]" type="text" inputmode="decimal" placeholder="Amount given">
            <select class="xf-inp xf-sm" data-l="method" name="group_expenses[${index}][payment_method]" aria-label="Method"></select>
            <input class="xf-inp xf-sm xf-lc" data-l="change" name="group_expenses[${index}][change]" type="text" inputmode="decimal" placeholder="Change back" title="Change you got back on this payment (not an income)">
            <button type="button" class="xf-x" title="Remove">×</button>`;
        const select = line.querySelector('select');
        methods.forEach((method) => select.add(new Option(method, method)));
        const used = [...fields.lines.querySelectorAll('select')].map((item) => item.value);
        // A saved method no longer in the list stays as it was
        setSelect(select, values.payment_method || methods.find((method) => !used.includes(method)) || methods[0]);
        const amount = line.querySelector('[data-l="amount"]');
        const change = line.querySelector('[data-l="change"]');
        amount.value = values.amount ?? '';
        change.value = values.change ?? '';
        if (amount.value !== '') amount.dataset.manual = '1';

        amount.addEventListener('input', () => {
            amount.dataset.manual = '1';
            const all = [...fields.lines.children];
            if (all.length === 2) {
                const other = all.find((item) => item !== line).querySelector('[data-l="amount"]');
                if (!other.dataset.manual) {
                    const balance = linesTarget() - (num(amount.value) - num(change.value));
                    other.value = amount.value !== '' && balance > 0 ? fixed(balance).replace(/\.00$/, '') : '';
                }
            }
            update();
        });
        change.addEventListener('input', update);
        line.querySelector('.xf-x').addEventListener('click', () => {
            if (fields.lines.children.length > 1) { line.remove(); update(); }
        });
        fields.lines.append(line);
        if (focus) amount.focus();
        update();
    }
    el('add-line')?.addEventListener('click', () => addLine(true));

    /* ---------- payers (combination) ---------- */
    function addPayer(focus, values = {}) {
        if (!fields.payers) return;
        const index = payerCount++;
        const card = document.createElement('div');
        card.className = 'xf-pcard';
        card.innerHTML = `
            <div class="xf-pc-h"><b data-p="number">Payer #1</b><button type="button" class="xf-pc-x">× Remove</button></div>
            <div class="xf-pc-g">
                <label><span>Payer name</span><select class="xf-inp xf-sm" data-p="friend" name="splits[${index}][friend_id]" aria-label="Payer name"></select></label>
                <label><span>Share (₹) <i>optional</i></span><input class="xf-inp xf-sm" data-p="share" name="splits[${index}][friend_share]" type="text" inputmode="decimal" placeholder="0.00"></label>
                <label><span>Amount paid (₹)</span><input class="xf-inp xf-sm" data-p="paid" name="splits[${index}][paid_by_friend_amount]" type="text" inputmode="decimal" placeholder="0.00"></label>
                <label><span>Payer method</span><select class="xf-inp xf-sm" data-p="method" name="splits[${index}][payment_method]" aria-label="Payer method"></select></label>
                <label><span>Change back (₹) <i>optional</i></span><input class="xf-inp xf-sm" data-p="change" name="splits[${index}][change_back]" type="text" inputmode="decimal" placeholder="0.00"></label>
                <label class="hidden" data-p="kept-wrap"><span>Who kept the change</span><select class="xf-inp xf-sm" data-p="kept" data-native name="splits[${index}][change_kept]" aria-label="Who kept the change" disabled><option value="">The payer</option><option value="owe">Me, I owe it back</option><option value="income">Me, as my income</option></select></label>
            </div>
            <label class="xf-pc-new hidden" data-p="new-wrap"><span>Name of the one-time person <i>balance is tracked, stays out of your friends list</i></span><input class="xf-inp xf-sm" data-p="new-name" name="splits[${index}][one_time_name]" type="text" maxlength="100" disabled></label>
            <label class="xf-check hidden" data-p="settled-wrap"><input type="checkbox" name="splits[${index}][settled]" value="1" data-p="settled" data-nav disabled><span>Already paid me<small data-p="settled-note"></small></span></label>`;
        const friend = card.querySelector('[data-p="friend"]');
        friend.add(new Option(config.friends.length ? 'Pick payer' : 'No saved friends yet', ''));
        friend.add(new Option('+ Add one-time person', NEW_PERSON));
        config.friends.forEach((item) => friend.add(new Option(item.name, item.id)));
        setSelect(friend, values.friend_id ? String(values.friend_id) : '');
        const method = card.querySelector('[data-p="method"]');
        methods.forEach((item) => method.add(new Option(item, item)));
        setSelect(method, values.payment_method || (state.pay !== 'Split' ? state.pay : methods[0]));
        card.querySelector('[data-p="share"]').value = values.friend_share ?? '';
        card.querySelector('[data-p="paid"]').value = values.paid_by_friend_amount ?? '';
        card.querySelector('[data-p="change"]').value = values.change_back ?? '';
        card.querySelector('[data-p="kept"]').value = values.change_kept ?? '';
        card.querySelector('[data-p="new-name"]').value = values.one_time_name ?? '';
        card.querySelector('[data-p="settled"]').checked = !!values.settled;
        friend.addEventListener('change', () => {
            if (friend.value === NEW_PERSON) setTimeout(() => card.querySelector('[data-p="new-name"]').focus());
        });
        card.addEventListener('input', update);
        card.addEventListener('change', update);
        card.querySelector('.xf-pc-x').addEventListener('click', () => {
            if (fields.payers.children.length > 1) { card.remove(); update(); }
        });
        fields.payers.append(card);
        if (focus) setTimeout(() => (friend.ssButton || friend).focus());
        update();
    }
    // What a friend really paid: given less the change back
    const payerPaid = (card) => num(card.querySelector('[data-p="paid"]').value) - num(card.querySelector('[data-p="change"]').value);
    el('add-payer')?.addEventListener('click', () => addPayer(true));

    /* ---------- people (personal expense paid by more than one person) ---------- */
    function addPerson(focus, values = {}) {
        if (!fields.people) return;
        const index = personCount++;
        const card = document.createElement('div');
        card.className = 'xf-pcard';
        card.innerHTML = `
            <div class="xf-pc-h"><b data-p="number"></b><button type="button" class="xf-pc-x">× Remove</button></div>
            <div class="xf-pc-g">
                <div class="xf-pc-who"><span>Who paid</span><select class="xf-inp xf-sm" data-p="name" name="people[${index}][name]" aria-label="Who paid"></select></div>
                <label><span>Gave (₹)</span><input class="xf-inp xf-sm" data-p="given" name="people[${index}][given]" type="text" inputmode="decimal" placeholder="0.00"></label>
                <label><span>Change back (₹)</span><input class="xf-inp xf-sm" data-p="change" name="people[${index}][change]" type="text" inputmode="decimal" placeholder="0.00"></label>
                <label><span>Method</span><select class="xf-inp xf-sm" data-p="method" name="people[${index}][payment_method]" aria-label="Method"></select></label>
            </div>`;
        const name = card.querySelector('[data-p="name"]');
        name.add(new Option('Pick who paid', ''));
        [...el('done-by').options].forEach((option) => name.add(new Option(option.text, option.value)));
        setSelect(name, values.name ?? '');
        const method = card.querySelector('[data-p="method"]');
        methods.forEach((item) => method.add(new Option(item, item)));
        setSelect(method, values.payment_method || methods.find((item) => item.toLowerCase() === 'cash') || methods[0]);
        card.querySelector('[data-p="given"]').value = values.given ?? '';
        const change = card.querySelector('[data-p="change"]');
        change.value = values.change ?? '';
        // Typed or saved change stays; an empty one is worked out (fillPeopleChange)
        if (num(change.value) > 0) change.dataset.manual = '1';
        change.addEventListener('input', () => { change.dataset.manual = '1'; });
        card.addEventListener('input', update);
        card.addEventListener('change', update);
        card.querySelector('.xf-pc-x').addEventListener('click', () => {
            if (fields.people.children.length > 2) { card.remove(); update(); }
        });
        fields.people.append(card);
        if (focus) setTimeout(() => (name.ssButton || name).focus());
        update();
    }
    el('add-person')?.addEventListener('click', () => addPerson(true));

    // What was given above the bill is the change: it goes to the one who gave most, and what
    // is more than they gave to the next one, until a change is typed
    function fillPeopleChange() {
        const cards = people();
        if (!isOn('people') || !bill() || cards.some(({ field }) => field('change').dataset.manual)) return;
        let left = Math.round((cards.reduce((sum, card) => sum + num(card.field('given').value), 0) - bill()) * 100) / 100;
        cards.sort((a, b) => num(b.field('given').value) - num(a.field('given').value)).forEach(({ field }) => {
            const back = Math.max(0, Math.min(left, num(field('given').value)));
            field('change').value = back > 0.004 ? short(back) : '';
            left = Math.round((left - back) * 100) / 100;
        });
    }

    const people = () => [...(fields.people?.children || [])].map((card) => {
        const field = (key) => card.querySelector(`[data-p="${key}"]`);
        return { card, field, name: field('name').value, paid: num(field('given').value) - num(field('change').value) };
    });
    // What left my own money: my lines when several people paid, else the whole bill when I did it
    const myPart = () => {
        if (isOn('people')) return people().filter((person) => person.name === 'Me').reduce((sum, person) => sum + person.paid, 0);
        const isMine = el('done-by')?.value === 'Me';
        if (added() > 0) return fields.addedBy.value === 'Me' ? added() : (isMine ? bill() - added() : 0);
        return isMine ? bill() : 0;
    };

    el('quick')?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-q]');
        if (!button) return;
        const cards = [...fields.payers.children];
        const total = bill();
        const count = cards.length;
        const set = (name, value) => cards.forEach((card) => { card.querySelector(`[data-p="${name}"]`).value = value; });
        const quick = button.dataset.q;
        if (['ipaid', 'fpaid', 'own'].includes(quick)) set('change', '');
        if (quick === 'equal') {
            const each = Math.floor((total / (count + 1)) * 100) / 100;
            set('share', fixed(each));
            fields.myShare.value = fixed(total - each * count);
        }
        if (quick === 'mine') { set('share', '0.00'); fields.myShare.value = fixed(total); }
        if (quick === 'friends') { set('share', fixed(count ? total / count : 0)); fields.myShare.value = '0.00'; }
        if (quick === 'ipaid') { set('paid', '0.00'); fields.myPaid.value = fixed(total); }
        if (quick === 'fpaid') { set('paid', fixed(count ? total / count : 0)); fields.myPaid.value = '0.00'; }
        if (quick === 'own') {
            cards.forEach((card) => { card.querySelector('[data-p="paid"]').value = card.querySelector('[data-p="share"]').value; });
            fields.myPaid.value = fields.myShare.value;
        }
        if (quick === 'combo') {
            cards.forEach((card) => { card.querySelector('[data-p="share"]').value = fixed(payerPaid(card)); });
            fields.myShare.value = fields.myPaid.value;
        }
        update();
    });
    [fields.myShare, fields.myPaid].forEach((input) => input?.addEventListener('input', update));

    /* ---------- live totals ---------- */
    function updateChange() {
        const doneBy = el('done-by')?.value || 'Me';
        const giver = { Me: 'You', Other: 'They' }[doneBy] || doneBy;
        el('gave-label').textContent = `${giver} gave`;
        const given = num(fields.gave.value) + added();
        if (workedOut === 'amount') {
            const amount = given - num(fields.change.value) - (bill() - num(fields.amount.value));
            fields.amount.value = amount > 0.004 ? short(amount) : '';
        }
        const cost = linesTarget();
        if (workedOut === 'change') fields.change.value = cost && given - cost > 0.004 ? short(given - cost) : '';
        if (workedOut === 'gave') fields.gave.value = cost && num(fields.change.value) > 0 ? short(cost + num(fields.change.value) - added()) : '';

        const change = num(fields.change.value);
        const adder = { Me: 'you', Other: 'they' }[fields.addedBy?.value] || fields.addedBy?.value;
        const who = added() > 0 ? `${giver} paid ${inr(cost - added())}, ${adder} paid ${inr(added())}. ` : '';
        el('change-calc').textContent = change && cost
            ? `${giver} gave ${inr(num(fields.gave.value))}, ${added() > 0 ? `${adder} added ${inr(added())}, ` : ''}cost ${inr(cost)}, change ${inr(change)}. ${who}Not an income.`
            : 'The amount stays the real cost. Enter what was given or the change, the other is worked out. Not an income.';
        // The usual mix-up: what was given was typed as the cost
        const swap = el('was-given');
        swap.hidden = workedOut === 'amount' || hasPayers() || isOn('split') || bill() <= 0;
        swap.textContent = `${inr(bill())} is what was given, not the cost`;
    }
    el('was-given').addEventListener('click', () => {
        fields.gave.value = short(bill());
        if (fields.gstChip.classList.contains('on')) setGst(false, false);
        workedOut = 'amount';
        update();
        (num(fields.change.value) > 0 && fields.added ? fields.added : fields.change).focus();
    });

    function updateKept() {
        const box = el('kept');
        if (!box) return;
        const on = (isOn('change') && num(fields.change.value) > 0) || (isOn('people') && people().some(({ field }) => num(field('change').value) > 0));
        const isMine = on && el('kept-by').value === 'Me';
        box.hidden = !on;
        el('kept-by').disabled = !on;
        el('kept-income-wrap').hidden = !isMine;
        el('kept-income').disabled = !isMine;
    }

    function update() {
        if (isOn('change')) updateChange();
        const amount = num(fields.amount.value);
        const gst = fields.gstChip.classList.contains('on') ? num(fields.gst.value) : 0;
        el('gst-total').textContent = amount ? `Bill = ${inr(amount)} + ${inr(gst)} = ${inr(amount + gst)}` : '';

        const lines = [...(fields.lines?.children || [])];
        lines.forEach((line) => {
            const remove = line.querySelector('.xf-x');
            remove.disabled = lines.length === 1;
            remove.title = lines.length === 1 ? 'At least one line. Turn off the row to remove it.' : 'Remove';
        });
        const hint = el('lines-hint');
        if (hint) {
            const net = lines.reduce((sum, line) => sum + num(line.querySelector('[data-l="amount"]').value) - num(line.querySelector('[data-l="change"]').value), 0);
            const target = linesTarget();
            hint.innerHTML = lines.length
                ? `Breakdown <b class="${Math.abs(net - target) < 0.05 ? 'xf-ok' : 'xf-warn'}">${inr(net)}</b> of ${inr(target)}${hasPayers() ? ' (you paid)' : ''}`
                : '';
        }

        if (fields.people) {
            if (fields.people.children.length) fillPeopleChange();
            const list = people();
            el('done-by-wrap').classList.toggle('hidden', isOn('people'));
            list.forEach(({ card, name, paid }, index) => {
                card.querySelector('[data-p="number"]').textContent = `${name && name !== 'Other' ? name : `Person ${index + 1}`}${paid > 0 ? ` paid ${inr(paid)}` : ''}`;
                card.querySelector('.xf-pc-x').disabled = list.length <= 2;
            });
            const paid = list.reduce((sum, person) => sum + person.paid, 0);
            el('people-sum').innerHTML = `<span>Bill <b>${inr(bill())}</b></span><span>Paid <b class="${Math.abs(paid - bill()) < 0.005 ? 'xf-ok' : 'xf-warn'}">${inr(paid)}</b></span><span>My part <b>${inr(myPart())}</b></span>`;
        }

        updateKept();

        const cards = [...(fields.payers?.children || [])];
        cards.forEach((card, index) => {
            card.querySelector('[data-p="number"]').textContent = `Payer #${index + 1}`;
            const remove = card.querySelector('.xf-pc-x');
            remove.disabled = cards.length === 1;
            remove.title = cards.length === 1 ? 'At least one payer. Turn off Record as combination to remove it.' : '';

            const show = (name, on) => {
                card.querySelector(`[data-p="${name}-wrap"]`).classList.toggle('hidden', !on);
                card.querySelector(`[data-p="${name === 'new' ? 'new-name' : name}"]`).disabled = !on || !isOn('combo');
            };
            show('new', card.querySelector('[data-p="friend"]').value === NEW_PERSON);
            // Only while adding, and only when this payer owes me something
            const owesMe = num(card.querySelector('[data-p="share"]').value) - payerPaid(card);
            show('kept', config.mode === 'create' && num(card.querySelector('[data-p="change"]').value) > 0);
            show('settled', config.mode === 'create' && !config.approximate && owesMe > 0.004);
            card.querySelector('[data-p="settled-note"]').textContent = `their ${inr(Math.max(0, owesMe))} is saved as paid, so nothing stays open`;
        });
        let counted = bill();
        const summary = el('combo-sum');
        if (summary) {
            const total = bill();
            const friendsPaid = cards.reduce((sum, card) => sum + payerPaid(card), 0);
            const shares = cards.reduce((sum, card) => sum + num(card.querySelector('[data-p="share"]').value), 0) + num(fields.myShare.value);
            const paid = friendsPaid + num(fields.myPaid.value);
            const ok = (value) => Math.abs(value - total) < 0.05;
            const mine = friendsPaid > 0 ? (num(fields.myShare.value) > 0 ? num(fields.myShare.value) : num(fields.myPaid.value)) : total;
            if (isOn('combo')) counted = mine;
            summary.innerHTML = `<span>Bill <b>${inr(total)}</b></span>`
                + `<span>Shares <b class="${shares === 0 || ok(shares) ? 'xf-ok' : 'xf-warn'}">${inr(shares)}</b></span>`
                + `<span>Paid <b class="${ok(paid) ? 'xf-ok' : 'xf-warn'}">${inr(paid)}</b></span>`
                + `<span>Your registered expense <b>${inr(mine)}</b></span>`;
        }
        paintLimits(counted);
    }

    // My own limits, in all and for the picked category: what is left after this one.
    // Only a warning, saving always works.
    function paintLimits(amount) {
        const line = el('limits');
        if (!line) return;
        // Voluntary spending and items under another expense are not in the totals
        const isCounted = !el('voluntary')?.checked && !el('parent')?.value && !categories.get(fields.category.value)?.voluntary;
        const limits = !isCounted ? [] : [...config.limits, ...config.categoryLimits.filter((limit) => limit.ids.includes(Number(fields.category.value)))].filter((limit) => fields.date.value >= limit.from && fields.date.value <= limit.to)
            .map((limit) => ({ ...limit, after: Math.round((limit.limit - limit.spent - amount) * 100) / 100 }));
        const over = limits.filter((limit) => limit.after < 0);
        line.hidden = limits.length === 0;
        line.classList.toggle('is-over', over.length > 0);
        line.textContent = over.length
            ? `Over your limit: ${over.map((limit) => `${inr(-limit.after)} ${limit.label}`).join(', ')}`
            : `${amount > 0 ? 'Left after this' : 'Left'}: ${limits.map((limit) => `${inr(limit.after)} ${limit.label}`).join(', ')}`;
    }
    fields.date.addEventListener('change', update);
    [el('voluntary'), el('parent'), fields.category].forEach((input) => input?.addEventListener('change', update));
    // The one typed last stays and the other follows; a cost typed by hand is never changed
    fields.gave.addEventListener('input', () => { if (workedOut !== 'amount') workedOut = 'change'; });
    fields.change.addEventListener('input', () => { if (workedOut !== 'amount') workedOut = 'gave'; });
    fields.amount.addEventListener('input', () => { if (workedOut === 'amount') workedOut = 'change'; });
    [fields.amount, fields.gst, fields.change, fields.gave, fields.added].forEach((input) => input?.addEventListener('input', update));
    [el('done-by'), fields.addedBy, el('kept-by')].forEach((input) => input?.addEventListener('change', update));

    /* ---------- checks before saving (the server checks again) ---------- */
    // Every problem at once, each shown under its own field by the shared validation (app.js window.formErrors)
    function problems() {
        const list = [];
        const add = (field, message) => list.push({ field, message });
        if (num(fields.amount.value) <= 0) add(fields.amount, 'Enter the amount.');
        if (!isPersonal && !fields.description.value.trim()) add(fields.description, 'Enter a description.');
        if (!fields.category.value && !el('parent')?.value) add(fields.category, 'Pick a category.');
        if (isOn('change')) {
            if (workedOut === 'change' && bill() > 0 && num(fields.change.value) <= 0) add(fields.gave, 'This must be more than the amount, or turn Change received off.');
            else if (num(fields.change.value) <= 0) add(fields.change, 'Enter the change you got back, or turn Change received off.');
            else if (added() > 0 && num(fields.gave.value) < num(fields.change.value)) add(fields.change, 'The change cannot be more than was given.');
            if (added() > 0 && isOn('split')) add(fields.added, 'Use Several people paid, or turn More than one method off.');
            if (added() > 0 && fields.addedBy.value !== 'Other' && fields.addedBy.value === el('done-by').value) add(fields.addedBy, 'Pick somebody other than who gave the money.');
        }
        if (isOn('split')) {
            const lines = [...fields.lines.children];
            const amountOf = (line) => line.querySelector('[data-l="amount"]');
            if (lines.length < 2) list.push({ control: fields.lines, message: 'Add a second payment line, or turn off Pay with more than one method.', label: 'Payment lines' });
            lines.filter((line) => num(amountOf(line).value) <= 0).forEach((line) => add(amountOf(line), 'Enter an amount on every payment line.'));
            const selects = lines.map((line) => line.querySelector('select'));
            selects.forEach((select, index) => {
                if (selects.findIndex((other) => other.value === select.value) !== index) add(select, 'Use each payment method only once.');
            });
            const net = lines.reduce((sum, line) => sum + num(amountOf(line).value) - num(line.querySelector('[data-l="change"]').value), 0);
            if (lines.length >= 2 && lines.every((line) => num(amountOf(line).value) > 0) && Math.abs(net - linesTarget()) > 0.05) {
                list.push({ control: fields.lines, message: `The payment lines add up to ${inr(net)}, not ${inr(linesTarget())}.`, label: 'Payment lines' });
            }
        }
        if (isOn('people')) {
            const payers = people();
            payers.forEach(({ field, name, paid }) => {
                if (!name) add(field('name'), 'Pick who paid.');
                if (num(field('given').value) <= 0) add(field('given'), 'Enter what this person gave.');
                else if (paid < 0) add(field('change'), 'The change cannot be more than this person gave.');
            });
            const paid = payers.reduce((sum, person) => sum + person.paid, 0);
            if (payers.every(({ field, paid: own }) => num(field('given').value) > 0 && own >= 0) && Math.abs(paid - bill()) > 0.004) {
                list.push({ control: fields.people, message: `Given less change is ${inr(paid)}, but the bill is ${inr(bill())}.`, label: 'Who paid' });
            }
        }
        if (isOn('combo')) {
            const cards = [...fields.payers.children];
            cards.map((card) => card.querySelector('[data-p="friend"]')).filter((select) => !select.value)
                .forEach((select) => add(select, 'Pick each payer, or turn off Record as combination.'));
            cards.filter((card) => card.querySelector('[data-p="friend"]').value === NEW_PERSON).map((card) => card.querySelector('[data-p="new-name"]'))
                .filter((input) => !input.value.trim()).forEach((input) => add(input, 'Enter the name of the person.'));
            cards.filter((card) => payerPaid(card) < 0).forEach((card) => add(card.querySelector('[data-p="change"]'), 'The change cannot be more than this person gave.'));
            const paid = cards.reduce((sum, card) => sum + payerPaid(card), 0) + num(fields.myPaid.value);
            if (Math.abs(paid - bill()) > 0.05) add(fields.myPaid, `Paid amounts add up to ${inr(paid)}, not the bill ${inr(bill())}.`);
        }
        if (fields.logFuel && !fields.logFuel.disabled && fields.logFuel.checked) {
            const litres = form.querySelector('[name="fuel_litres"]');
            if (num(litres.value) <= 0) add(litres, 'Enter the litres, or untick "Also log this fill in Petrol".');
        }
        const reason = el('reason');
        if (reason && !reason.value.trim()) add(reason, 'Enter the reason for the change.');
        return list;
    }
    form.feCheck = problems;

    form.addEventListener('submit', () => {
        // Where the form was going, so a pop-up sent back with errors reopens on the same record
        el('action').value = form.action;
    }, true);
    // My own part of a personal expense: adjustment, normal expense too, or neither
    const ask = el('part-ask');
    if (ask) {
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented || fields.myPart.value !== '' || myPart() <= 0) return;
            event.preventDefault();
            el('part-amount').textContent = inr(myPart());
            ask.showModal();
        });
        ask.addEventListener('click', (event) => {
            const choice = event.target.closest('[data-part]')?.dataset.part;
            if (choice) {
                ask.close();
                setSelect(fields.myPart, choice);
                form.requestSubmit(el('save'));
            } else if (event.target === ask || event.target.closest('[data-part-close]')) {
                ask.close();
            }
        });
        ask.addEventListener('close', () => { if (fields.myPart.value === '') el('add-another').value = '0'; });
        // The form's own keys (Enter moves on, Ctrl+Enter saves) stay out of the question
        ask.addEventListener('keydown', (event) => event.stopPropagation());
    }
    form.addEventListener('fe:invalid', () => { el('add-another').value = '0'; });

    const save = (another = false) => {
        const saveAnother = el('save-another');
        if (another && !saveAnother) return;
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
            fields.date.dispatchEvent(new Event('change', { bubbles: true }));
            window.focusNextField(fields.date);
        }
    });

    form.addEventListener('keydown', (event) => {
        const target = event.target;
        const typing = target.matches('input:not([type=checkbox]), textarea');
        if (event.ctrlKey && event.key === 'Enter') { event.preventDefault(); save(event.shiftKey); return; }
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        if (event.key === '?' && !typing) { event.preventDefault(); showKeys(); return; }
        if (event.key !== 'Enter' || target.tagName === 'TEXTAREA' || target.type === 'file') return;
        if (target.matches('input, .xf-row-h, .xf-chip, [data-xf="keys-btn"]')) {
            event.preventDefault();
            window.focusNextField(target, event.shiftKey ? -1 : 1);
        }
    });

    el('keys-btn')?.addEventListener('click', () => showKeys());

    const shortcuts = {
        KeyX: () => setGst(!fields.gstChip.classList.contains('on')),
        KeyR: () => toggleRow('change'),
        KeyM: () => toggleRow('split'),
        KeyL: () => { if (isOn('split')) addLine(true); else toggleRow('split', true); },
        KeyC: () => toggleRow('combo'),
        KeyA: () => { if (!row('combo')) return; if (isOn('combo')) addPayer(true); else toggleRow('combo', true); },
        KeyO: () => toggleRow('more'),
        KeyP: () => toggleRow('people'),
    };

    /* ---------- fill the form (page load, or the personal pop-up opening) ---------- */
    function reset(values = {}) {
        ['change', 'split', 'combo', 'people', 'more'].forEach((key) => {
            const box = row(key);
            if (!box) return;
            box.classList.remove('open');
        });
        fields.lines?.replaceChildren();
        fields.payers?.replaceChildren();
        fields.people?.replaceChildren();
        workedOut = 'gave';
        if (fields.added) {
            fields.added.value = values.change_added_amount ?? '';
            setSelect(fields.addedBy, values.change_added_by || 'Me');
        }
        if (el('kept')) {
            setSelect(el('kept-by'), values.change_kept_by ?? '');
            el('kept-income').checked = !!values.change_is_income;
        }
        fields.amount.value = values.amount ?? '';
        fields.description.value = values.description ?? '';
        fields.notes.value = values.notes ?? '';
        fields.date.value = values.date || config.today;
        // Add form: an empty time follows the clock until you change it (window.trackNowTime)
        fields.time.value = values.time || '';
        if (!fields.time.value && fields.time.hasAttribute('data-now')) window.trackNowTime?.(fields.time);
        else if (!fields.time.value) fields.time.value = new Date().toTimeString().slice(0, 5);
        fields.gst.value = num(values.gst_amount) > 0 ? values.gst_amount : '';
        setGst(num(values.gst_amount) > 0, false);

        setSelect(fields.category, values.category_id ?? '');
        readCategory();
        if (values.new_subcategory) {
            state.newSub = values.new_subcategory;
            renderSubs();
        }

        const lines = values.lines || [];
        // A saved method no longer in the list (typed earlier with "Other") is shown, not lost
        const saved = values.payment_method;
        if (saved && saved !== 'Split' && !lines.length && !PAY.includes(saved)) PAY.splice(PAY.length - 1, 0, saved);
        state.pay = PAY.includes(saved) && saved !== 'Split' ? saved : methods[0];
        state.prevPay = state.pay;
        if (lines.length || values.payment_method === 'Split') {
            state.pay = 'Split';
            row('split').classList.add('open');
            if (lines.length) lines.forEach((line) => addLine(false, line));
            else { addLine(false); addLine(false); }
        }
        renderPay();

        if (num(values.change_received) > 0 && !lines.length) {
            row('change').classList.add('open');
            fields.change.value = values.change_received;
            setSelect(fields.changeMethod, values.change_method ?? '');
        } else if (fields.change) {
            fields.change.value = '';
            setSelect(fields.changeMethod, '');
        }

        if (row('combo') && (values.payers || []).length) {
            row('combo').classList.add('open');
            values.payers.forEach((payer) => addPayer(false, payer));
            fields.myShare.value = values.my_share ?? '';
            fields.myPaid.value = values.my_paid ?? '';
        }

        const setBox = (name, on) => { const box = el(name); if (box) box.checked = !!on; };
        setBox('voluntary', values.is_voluntary);
        setBox('unlogged', values.is_unlogged);
        setSelect(el('parent'), values.parent_id ?? '');
        setSelect(el('done-by'), values.done_by || 'Me');
        setSelect(el('done-to'), values.done_to ?? '');
        setSelect(fields.myPart, values.my_part ?? config.myPart);
        if (row('people') && (values.people || []).length) {
            row('people').classList.add('open');
            values.people.forEach((person) => addPerson(false, { ...person }));
        }
        if (fields.logFuel) fields.logFuel.checked = values.log_fuel ?? true;
        if (values.notes || values.is_voluntary || values.is_unlogged || values.parent_id) {
            row('more').classList.add('open');
        }

        ['change', 'split', 'combo', 'people', 'more'].forEach(syncRowFields);
        renderFuel();
        el('add-another').value = '0';
        update();
        window.formErrors?.clear(form);
    }

    const api = { reset, focus: () => fields.amount.focus(), shortcuts, form };
    form.expenseForm = api;
    (window.expenseForms ||= {})[form.id] = api;
    reset(config.values || {});
    initRecurringHint(form, { description: fields.description, category: fields.category, date: fields.date, amount: fields.amount, total: bill });
    // Duplicate: the description is what usually changes
    if (config.values?.select_amount) setTimeout(() => { fields.amount.focus(); fields.amount.select(); });
    if (config.values?.select_description) setTimeout(() => { fields.description.focus(); fields.description.select(); });
    return api;
}

// Alt shortcuts work from any field of the form in use (type the amount, press Alt+X, the GST box opens)
document.addEventListener('keydown', (event) => {
    if (!event.altKey || event.ctrlKey || event.metaKey) return;
    const forms = [...document.querySelectorAll('form[data-expense-form]')].filter(isShown);
    const form = document.activeElement?.closest?.('form[data-expense-form]') || (forms.length === 1 ? forms[0] : null);
    const action = form?.expenseForm?.shortcuts[event.code];
    if (!action || !isShown(form)) return;
    event.preventDefault();
    event.stopPropagation();
    action();
}, true);

// Alt shortcut badges (expense, income and food forms) stay hidden until Alt is held (fewer hints on screen). A bare Alt press is
// kept from the browser, so releasing it does not move focus to the browser menu.
const ALT_FORMS = 'form[data-expense-form], form[data-income-form], form[data-food-form]';
const showAltKeys = (on) => document.querySelectorAll(ALT_FORMS).forEach((form) => form.classList.toggle('xf-alt-on', on));
['keydown', 'keyup'].forEach((type) => document.addEventListener(type, (event) => {
    if (event.key !== 'Alt' || !document.querySelector(ALT_FORMS)) return;
    event.preventDefault();
    showAltKeys(type === 'keydown');
}));
window.addEventListener('blur', () => showAltKeys(false));

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-expense-form]').forEach(initExpenseForm);
    // Approximation: what is typed already goes along to the other kind
    document.querySelectorAll('[data-approx-switch]').forEach((link) => link.addEventListener('click', () => {
        const form = document.querySelector('form[data-expense-form]');
        const url = new URL(link.href);
        ['amount', 'description', 'date', 'notes'].forEach((name) => {
            const value = form.elements[name]?.value.trim();
            if (value) url.searchParams.set(name, value);
        });
        link.href = url.toString();
    }));
});

window.initExpenseForm = initExpenseForm;
// The same shortcut sheet for other keyboard screens (bulk add)
window.showKeySheet = showKeys;
