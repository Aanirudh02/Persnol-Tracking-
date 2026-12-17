// Keyboard-first Add Food / Snack form, in the expense and income forms' style.
// Markup: resources/views/food/_form.blade.php.
//  - Enter moves to the next field (Shift+Enter: previous) and never saves; Ctrl+Enter saves,
//    Ctrl+Shift+Enter saves & adds another.
//  - Item rows: Alt+N adds one, × removes it. Include GST: Alt+X. Snack / tea: Alt+S. More: Alt+O.
//  - Expense and payment method are chips: 1–9 or ← → pick, Enter moves on.
//  - Never Alt+D/E/F/G (browser menus, Gemini).

const num = (value) => Number(String(value ?? '').replace(/,/g, ''));
const money = (value) => `₹${(Number.isFinite(value) ? value : 0).toFixed(2)}`;

const KEYMAP = [
    ['Moving around'],
    ['Enter', 'Next field (Shift+Enter: previous). Enter never saves.'],
    ['Items'],
    ['Alt+N', 'Add an item row'], ['×', 'Remove that row'],
    ['Dropdowns'],
    ['Enter / ↓ / start typing', 'Open the list (typing also filters)'],
    ['Expense'],
    ['1 – 2 or ← →', 'Normal / Personal'], ['1 – 4 or ← →', 'Habit only / New expense / Under an expense (normal only) / Voluntary'],
    ['Payment method'],
    ['1 – 9 or ← →', 'Pick (shown when an expense is added)'],
    ['Option rows'],
    ['Alt+X', 'Include GST'], ['Alt+S', 'Snack / tea'], ['Alt+O', 'More: notes'],
    ['Date'],
    ['T / Y', 'Today / yesterday'],
    ['Save'],
    ['Ctrl+Enter', 'Save'], ['Ctrl+Shift+Enter', 'Save & add another'], ['?', 'This list'],
];

function initFoodForm(form) {
    const config = JSON.parse(form.dataset.config);
    const el = (name) => form.querySelector(`[data-ff="${name}"]`);
    const row = (key) => form.querySelector(`[data-row="${key}"]`);
    const methods = config.methods.length ? config.methods : ['Cash'];
    const values = config.values || {};
    const state = {
        book: values.book,
        mode: 'none',
        part: values.my_part,
        pay: methods.includes(values.payment_method) ? values.payment_method : methods[0],
    };
    const fields = {
        items: el('items'), gstChip: el('gst-chip'), gstRow: el('gst-row'), gst: el('gst'), totals: el('totals'),
        modeChips: el('mode-chips'), modeHint: el('mode-hint'), mode: el('mode'), linkWrap: el('link-wrap'), parent: el('parent'),
        linkInfo: el('link-info'), payWrap: el('pay-wrap'), payChips: el('pay-chips'), payment: el('payment-method'),
        book: el('book'), bookChips: el('book-chips'), whoWrap: el('who-wrap'), doneBy: el('done-by'), partWrap: el('part-wrap'), partChips: el('part-chips'), part: el('my-part'),
        snack: el('is-snack'), date: el('date'), time: el('time'), notes: el('notes'), location: el('location'),
    };
    const modes = () => config.modes.filter((mode) => !mode.only || mode.only === state.book);
    let lineCount = 0;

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

    /* ---------- item rows ---------- */
    const lines = () => [...fields.items.children];
    const part = (line, name) => line.querySelector(`[data-i="${name}"]`);

    function addLine(item = {}, focus = false) {
        const index = lineCount++;
        const line = document.createElement('div');
        line.className = 'xf-food-line';
        line.innerHTML = `
            <input class="xf-inp" data-i="name" name="items[${index}][item_name]" type="text" maxlength="100" placeholder="e.g. Dosa, Coffee, Sandwich" aria-label="Item name">
            <select class="xf-inp" data-i="category" name="items[${index}][category_id]" aria-label="Food category"><option value="">No category</option></select>
            <input class="xf-inp" data-i="qty" name="items[${index}][quantity]" type="number" min="1" step="1" inputmode="numeric" aria-label="Qty">
            <input class="xf-inp" data-i="amount" name="items[${index}][amount]" type="text" inputmode="decimal" placeholder="0.00" aria-label="Amount">
            <button type="button" class="xf-x" data-i="remove" title="Remove this item" aria-label="Remove this item">×</button>`;
        const category = part(line, 'category');
        config.categories.forEach((item2) => category.add(new Option(item2.name, item2.id)));
        part(line, 'name').value = item.item_name ?? '';
        category.value = item.category_id ?? '';
        part(line, 'qty').value = item.quantity || 1;
        part(line, 'amount').value = item.amount ?? '';
        part(line, 'remove').addEventListener('click', () => removeLine(line));
        fields.items.append(line);
        refreshLines();
        if (focus) part(line, 'name').focus();
        return line;
    }

    function removeLine(line) {
        if (lines().length === 1) return;
        const next = line.nextElementSibling || line.previousElementSibling;
        line.remove();
        refreshLines();
        part(next, 'name').focus();
    }

    function refreshLines() {
        const all = lines();
        all.forEach((line) => { part(line, 'remove').disabled = all.length === 1; });
        update();
    }

    /* ---------- GST ---------- */
    function setGst(on, focus = true) {
        fields.gstChip.classList.toggle('on', on);
        fields.gstRow.classList.toggle('hidden', !on);
        fields.gst.disabled = !on;
        if (on && focus) { fields.gst.focus(); fields.gst.select(); }
        update();
    }
    fields.gstChip.addEventListener('click', () => setGst(!fields.gstChip.classList.contains('on')));

    /* ---------- totals and the linked expense ---------- */
    const subtotal = () => lines().reduce((sum, line) => sum + Math.max(0, num(part(line, 'amount').value) || 0), 0);
    const gst = () => (fields.gst.disabled ? 0 : Math.max(0, num(fields.gst.value) || 0));
    const total = () => subtotal() + gst();
    const parentOption = () => (fields.parent.value ? fields.parent.options[fields.parent.selectedIndex] : null);

    function update() {
        fields.totals.innerHTML = `<span>Items <b>${money(subtotal())}</b></span><span>GST <b>${money(gst())}</b></span><span>Total <b>${money(total())}</b></span>`;
        const option = state.mode === 'sub_item' ? parentOption() : null;
        fields.linkInfo.classList.toggle('hidden', !option);
        if (!option) return;
        const left = num(option.dataset.remaining) - total();
        const status = left > 0.005 ? `<b class="xf-ok">${money(left)} still free</b>`
            : left >= -0.005 ? '<b class="xf-ok">matches exactly</b>'
            : `<b class="xf-warn">${money(-left)} more than what is left</b>`;
        fields.linkInfo.innerHTML = `<span>Under <b>${option.dataset.desc}</b></span><span>Adding <b>${money(total())}</b> of <b>${money(num(option.dataset.remaining))}</b> left</span><span>${status}</span><span>Date set to <b>${option.dataset.date}</b></span>`;
    }
    fields.items.addEventListener('input', update);
    fields.gst.addEventListener('input', update);
    fields.parent.addEventListener('change', () => {
        const option = parentOption();
        if (option?.dataset.date) fields.date.value = option.dataset.date;
        update();
    });

    /* ---------- chips ---------- */
    function paintChips(box, list, current) {
        box.replaceChildren(...list.map((item, index) => {
            const button = chip(String(index + 1), item.label, item.key === current);
            button.dataset.pick = item.key;
            return button;
        }));
    }

    function renderMode() {
        const list = modes();
        // Personal food cannot go under a normal expense
        if (!list.some((mode) => mode.key === state.mode)) state.mode = 'separate';
        paintChips(fields.bookChips, config.books, state.book);
        paintChips(fields.modeChips, list, state.mode);
        el('mode-keys').textContent = `1–${list.length} or ← →`;
        fields.book.value = state.book;
        fields.mode.value = state.mode;
        const picked = list.find((mode) => mode.key === state.mode);
        fields.modeHint.textContent = (state.book === 'personal' && picked.personal_hint) || picked.hint;
        const linking = state.mode === 'sub_item';
        const paying = state.mode === 'separate' || state.mode === 'voluntary';
        fields.linkWrap.classList.toggle('hidden', !linking);
        fields.parent.disabled = !linking;
        fields.payWrap.classList.toggle('hidden', !paying);
        fields.payment.disabled = !paying;
        const personal = paying && state.book === 'personal';
        const mine = personal && fields.doneBy.value === 'Me';
        fields.whoWrap.classList.toggle('hidden', !personal);
        fields.doneBy.disabled = !personal;
        fields.partWrap.classList.toggle('hidden', !mine);
        fields.part.disabled = !mine;
        fields.part.value = state.part;
        paintChips(fields.partChips, config.parts, state.part);
        el('part-hint').textContent = config.parts.find((part) => part.key === state.part).hint;
        update();
    }
    fields.doneBy.addEventListener('change', renderMode);

    function renderPay() {
        fields.payChips.replaceChildren(...methods.map((method, index) => {
            const button = chip(index < 9 ? String(index + 1) : '', method, method === state.pay);
            button.dataset.pick = method;
            return button;
        }));
        fields.payment.value = state.pay;
        el('pay-hint').textContent = `1–${Math.min(methods.length, 9)} or ← →`;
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
    chipKeys(fields.bookChips, () => config.books.map((book) => book.key), () => state.book, (key) => { state.book = key; renderMode(); });
    chipKeys(fields.partChips, () => config.parts.map((part) => part.key), () => state.part, (key) => { state.part = key; renderMode(); });
    chipKeys(fields.modeChips, () => modes().map((mode) => mode.key), () => state.mode, (key) => { state.mode = key; renderMode(); });
    chipKeys(fields.payChips, () => methods, () => state.pay, (method) => { state.pay = method; renderPay(); });

    /* ---------- option rows ---------- */
    function setRow(key, open) {
        row(key).classList.toggle('open', open);
        if (key === 'snack') fields.snack.value = open ? '1' : '0';
    }
    function toggleRow(key) {
        const box = row(key);
        setRow(key, !box.classList.contains('open'));
        box.querySelector('.xf-row-h').focus();
    }
    form.querySelectorAll('[data-row-toggle]').forEach((button) => {
        button.addEventListener('click', () => toggleRow(button.closest('[data-row]').dataset.row));
    });

    /* ---------- checks before saving (the server checks again) ---------- */
    // Shown under each field by the shared validation (app.js window.formErrors)
    form.feCheck = () => {
        const list = [];
        const named = lines().filter((line) => part(line, 'name').value.trim() !== '');
        if (named.length === 0) list.push({ field: part(lines()[0], 'name'), message: 'Enter at least one item name.' });
        lines().forEach((line) => {
            const amount = part(line, 'amount');
            if (amount.value.trim() !== '' && !(num(amount.value) >= 0)) list.push({ field: amount, message: 'Enter a valid amount.' });
        });
        if (!fields.gst.disabled && fields.gst.value.trim() !== '' && !(num(fields.gst.value) >= 0)) list.push({ field: fields.gst, message: 'Enter a valid GST amount.' });
        if (state.mode === 'sub_item') {
            const option = parentOption();
            if (!option) list.push({ field: fields.parent, message: 'Pick the expense to put these items under.' });
            else if (total() > num(option.dataset.remaining) + 0.005) list.push({ field: fields.parent, message: `These items are ${money(total() - num(option.dataset.remaining))} more than what is left on that expense.` });
        }
        return list;
    };
    form.addEventListener('fe:invalid', () => { el('add-another').value = '0'; });

    const save = (another = false) => {
        el('add-another').value = another ? '1' : '0';
        form.requestSubmit(el('save'));
    };
    el('save-another').addEventListener('click', () => save(true));

    /* ---------- fill, reset, cancel ---------- */
    function reset(start = {}) {
        fields.items.replaceChildren();
        lineCount = 0;
        const items = start.items?.length ? start.items : [{}];
        items.forEach((item) => addLine(item));
        fields.gst.value = start.gst_amount ?? '';
        setGst(num(start.gst_amount) > 0, false);
        setRow('snack', !!start.is_snack);
        setRow('more', !!start.notes);
        fields.location.value = start.location ?? '';
        fields.notes.value = start.notes ?? '';
        fields.date.value = start.date || config.today;
        if (start.time) fields.time.value = start.time;
        state.book = start.book || values.book;
        state.part = start.my_part || values.my_part;
        state.mode = modes().some((mode) => mode.key === start.expense_mode) ? start.expense_mode : 'none';
        fields.parent.value = start.parent_expense_id ?? '';
        renderMode();
        renderPay();
        el('add-another').value = '0';
        window.formErrors?.clear(form);
    }

    el('cancel').addEventListener('click', () => {
        reset({ is_snack: values.is_snack });
        form.classList.add('hidden');
        document.querySelector('[data-food-open]')?.focus();
    });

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
            const action = {
                KeyN: () => addLine({}, true),
                KeyX: () => setGst(!fields.gstChip.classList.contains('on')),
                KeyS: () => toggleRow('snack'),
                KeyO: () => toggleRow('more'),
            }[event.code];
            if (action) { event.preventDefault(); action(); }
            return;
        }
        if (event.ctrlKey || event.metaKey) return;
        if (event.key === '?' && !typing) { event.preventDefault(); window.showKeySheet?.(KEYMAP); return; }
        if (event.key !== 'Enter' || target.tagName === 'TEXTAREA') return;
        // Enter never saves: from a field, a chip or an option row it moves on
        if (target.matches('input, .xf-row-h, .xf-chip')) {
            event.preventDefault();
            window.focusNextField(target, event.shiftKey ? -1 : 1);
        }
    });

    reset(values);
    form.foodForm = { reset, focus: () => part(lines()[0], 'name').focus() };
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-food-form]').forEach(initFoodForm);
    document.querySelectorAll('[data-food-open]').forEach((button) => button.addEventListener('click', () => {
        const form = document.getElementById('food-log-form');
        form.classList.toggle('hidden');
        if (!form.classList.contains('hidden')) form.foodForm?.focus();
    }));
    const opened = document.querySelector('form[data-food-form][data-autofocus]:not(.hidden)');
    opened?.foodForm?.focus();
});
