// Bulk add sheet (UI redesign part 3): resources/views/finance/bulk_entry/create.blade.php
//
//  - Views Expense / Personal / Income / All in one only hide rows; every row stays in the form
//    and Save all sends them together.
//  - A row's fields for other types are disabled (never sent) and the server drops them too.
//    Changing a row's type clears its category and options; income starts on "Tally current expenses".
//  - Selects use the shared searchable list from app.js (Enter opens, typing filters, Enter picks
//    and moves on).
//  - Empty rows are skipped; any problem row blocks Save all and is marked.

const KEYMAP = [
    ['Sheet'],
    ['Enter', 'Next cell; at the end of a row, the next row (a new row is added)'],
    ['Shift+Enter', 'Previous cell'],
    ['Enter / ↓ / typing', 'On a dropdown: open the list (typing filters); Enter picks and moves on'],
    ['E / P / I', 'On the Type cell (All in one view): Expense, Personal, Income'],
    ['Ctrl+D', 'Copy this cell from the row above (Category only from a row of the same type)'],
    ['Alt+N', 'Add a row'],
    ['Alt+O', 'Open / close the row\'s options (time, unlogged, change, done by / to, add to main, don\'t carry)'],
    ['Alt+Backspace', 'Remove this row'],
    ['Save'],
    ['Ctrl+Enter', 'Save all'], ['?', 'This list'],
];

const LETTERS = { expense: 'E', personal: 'P', income: 'I' };
const LABELS = { expense: 'Expense', personal: 'Personal', income: 'Income' };
const CATEGORY_FIELD = { expense: 'expense_category', personal: 'personal_category', income: 'source' };
const CELL_FIELD = { date: 'date', description: 'description', amount: 'amount', pay: 'payment_method', tally: 'tally_mode' };

const money = (value) => '₹' + Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (value) => parseFloat(value) || 0;
const isShown = (element) => element.getClientRects().length > 0;

function initBulkEntry(form) {
    const config = JSON.parse(form.dataset.config);
    const bk = (name) => form.querySelector(`[data-bk="${name}"]`);
    const table = bk('table');
    const template = document.getElementById('bulk-row-template');
    let view = 'all';
    let newType = 'expense';
    const BLANK_ROWS = 5;
    let nextIndex = config.nextIndex;
    let removed = null;

    const rowsOf = () => [...table.querySelectorAll('tbody[data-row]')];
    const field = (row, name) => row.querySelector(`[data-field="${name}"]`);
    const typeOf = (row) => field(row, 'type').value;
    const isVisible = (row) => view === 'all' || typeOf(row) === view;
    const visibleRows = () => rowsOf().filter(isVisible);
    const drawerOf = (row) => row.querySelector('.bk-drawer');
    const isOpen = (row) => !drawerOf(row).classList.contains('hidden');
    const isFilled = (row) => field(row, 'amount').value.trim() !== '' || field(row, 'description').value.trim() !== '';
    const newRowType = () => (view === 'all' ? newType : view);

    const setValue = (row, name, value) => {
        const element = field(row, name);
        if (!element) return;
        if (element.type === 'checkbox') element.checked = !!value;
        else element.value = value;
        if (element.tagName === 'SELECT') window.syncOtherBox?.(element);
    };

    // The cell an element belongs to; a searchable button stands for the select right after it
    const cellOf = (element) => {
        if (element.classList?.contains('ss-btn')) return element.nextElementSibling?.dataset.cell;
        return element.dataset?.cell;
    };

    // Show and enable only the fields of the row's type
    function applyType(row) {
        const type = typeOf(row);
        row.dataset.type = type;
        row.querySelectorAll('[data-for]').forEach((element) => {
            const on = element.dataset.for.split(' ').includes(type);
            element.classList.toggle('hidden', !on);
            (element.matches('input, select') ? [element] : element.querySelectorAll('input, select')).forEach((input) => { input.disabled = !on; });
        });
        const button = row.querySelector('[data-cell="type"]');
        button.textContent = LETTERS[type];
        button.className = `bk-t bk-t-${type}`;
        button.title = `${LABELS[type]}: press E, P or I`;
        field(row, 'description').placeholder = type === 'income' ? 'Details (optional)' : 'What was it?';
        row.querySelectorAll('select').forEach((select) => window.syncOtherBox?.(select));
    }

    function clearOptions(row) {
        ['expense_category', 'personal_category', 'income_category', 'time', 'change_received', 'change_method', 'done_to'].forEach((name) => setValue(row, name, ''));
        setValue(row, 'source', config.defaultSource);
        setValue(row, 'tally_mode', 'tally_current');
        setValue(row, 'done_by', 'Me');
        setValue(row, 'is_unlogged', false);
        setValue(row, 'keep_separate', false);
        setValue(row, 'add_to_main', true);
    }

    function setType(row, type) {
        if (typeOf(row) === type) return;
        field(row, 'type').value = type;
        clearOptions(row);
        applyType(row);
        setOpen(row, false);
        if (!isVisible(row)) setView('all');
        refresh();
    }

    // Options that differ from a new row's defaults (the count on the ⋯ button)
    function optionsSet(row) {
        const type = typeOf(row);
        const value = (name) => field(row, name)?.value || '';
        const list = [];
        if (value('time')) list.push('time');
        if (type === 'expense') {
            if (field(row, 'is_unlogged').checked) list.push('unlogged');
            if (num(value('change_received')) > 0) list.push(`change ${money(value('change_received'))}`);
        } else if (type === 'personal') {
            if (value('done_by') && value('done_by') !== 'Me') list.push(`done by ${value('done_by')}`);
            if (value('done_to')) list.push(`done to ${value('done_to')}`);
            if (!field(row, 'add_to_main').checked) list.push('not added to main');
        } else {
            if (field(row, 'keep_separate').checked) list.push('don\'t carry');
            if (value('income_category')) list.push('category');
        }
        return list;
    }

    // What stops this row from being saved ('' when it is fine or empty)
    function problemOf(row) {
        if (!isFilled(row)) return '';
        const amount = field(row, 'amount').value.trim();
        if (amount === '') return 'amount missing';
        if (!(num(amount) > 0)) return 'amount must be more than 0';
        if (!field(row, 'date').value) return 'date missing';
        if (typeOf(row) === 'personal' && !field(row, 'personal_category').value) return 'category missing';
        if (typeOf(row) === 'expense' && !field(row, 'expense_category').value) return 'category missing';
        if (typeOf(row) === 'income' && !field(row, 'source').value) return 'source missing';
        if (typeOf(row) === 'expense' && num(field(row, 'change_received').value) < 0) return 'change cannot be negative';
        return '';
    }

    function setOpen(row, open, focus = false) {
        drawerOf(row).classList.toggle('hidden', !open);
        refreshRow(row);
        if (open && focus) navItems(row).find((element) => drawerOf(row).contains(element))?.focus();
    }

    function refreshRow(row, position) {
        const problem = problemOf(row);
        const message = problem || row.dataset.serverError || '';
        const number = row.querySelector('[data-bk="number"]');
        if (position !== undefined) number.dataset.pos = position;
        number.classList.toggle('bad', !!message);
        number.title = message;
        number.textContent = (message ? '● ' : '') + (number.dataset.pos || '');
        const options = optionsSet(row);
        const button = row.querySelector('[data-cell="opt"]');
        button.textContent = (isOpen(row) ? '▴' : '⋯') + (options.length ? ` ${options.length}` : '');
        button.classList.toggle('has', options.length > 0);
        button.title = options.length ? `Options (Alt+O): ${options.join(', ')}` : 'Options (Alt+O)';
    }

    function refresh() {
        const rows = rowsOf();
        visibleRows().forEach((row, index) => refreshRow(row, index + 1));
        const totals = { expense: 0, personal: 0, income: 0, tallied: 0 };
        const change = {};
        let filled = 0;
        let problems = 0;
        rows.forEach((row) => {
            if (problemOf(row)) problems++;
            if (!isFilled(row)) return;
            filled++;
            const type = typeOf(row);
            const amount = num(field(row, 'amount').value);
            const method = field(row, 'payment_method').value;
            totals[type] += amount;
            if (type === 'income' && field(row, 'tally_mode').value === 'tally_current') totals.tallied += amount;
            // "After saving" balances follow the register: unlogged and personal-only rows never reach it
            if (type === 'expense' && field(row, 'is_unlogged').checked) return;
            if (type === 'personal' && !field(row, 'add_to_main').checked) return;
            change[method] = (change[method] || 0) + (type === 'income' ? amount : -amount);
            const changeBack = type === 'expense' ? num(field(row, 'change_received').value) : 0;
            const backBy = type === 'expense' ? field(row, 'change_method').value : '';
            if (changeBack > 0 && backBy && backBy !== method) {
                change[method] -= changeBack;
                change[backBy] = (change[backBy] || 0) + changeBack;
            }
        });

        const show = (type) => view === 'all' || view === type;
        ['expense', 'personal', 'income'].forEach((type) => {
            const box = form.querySelector(`[data-total="${type}"]`);
            box.classList.toggle('hidden', !show(type));
            box.querySelector('b').textContent = money(totals[type]);
        });
        const tallied = form.querySelector('[data-total="tallied"]');
        tallied.classList.toggle('hidden', !show('income'));
        tallied.querySelector('b').textContent = money(totals.tallied);
        form.querySelector('[data-total="rows"] b').textContent = filled;

        const status = bk('status');
        status.className = `bk-pill ${problems ? 'bad' : 'ok'}`;
        status.textContent = problems ? `● ${problems} to fix` : '✓ ready';

        const balances = bk('balances');
        balances.replaceChildren();
        Object.keys(config.currentBalances).forEach((method) => {
            const after = config.currentBalances[method] + (change[method] || 0);
            const box = document.createElement('div');
            box.className = 'bk-tot';
            box.textContent = `${method} after saving`;
            const value = document.createElement('b');
            value.textContent = money(after);
            if (after < 0) value.classList.add('neg');
            box.append(value);
            balances.append(box);
        });

        const empty = !visibleRows().length;
        bk('empty').classList.toggle('hidden', !empty);
        bk('empty-type').textContent = view === 'all' ? '' : LABELS[view].toLowerCase();
    }

    // retype: the user picked a tab or "new rows as", so blank rows take that type
    function setView(next, retype = false) {
        view = next;
        if (view !== 'all') newType = view;
        table.dataset.view = view;
        bk('views').querySelectorAll('button').forEach((button) => button.classList.toggle('on', button.dataset.view === view));
        bk('new-type').querySelectorAll('button').forEach((button) => button.classList.toggle('on', button.dataset.newType === newType));
        bk('new-type-wrap').classList.toggle('hidden', view !== 'all');
        bk('tally-note').classList.toggle('hidden', !['all', 'income'].includes(view));
        bk('cat-head').textContent = { all: 'Category / source', income: 'Source' }[view] || 'Category';
        // Blank rows follow the chosen type, and there are always 5 blank rows to fill
        if (retype) rowsOf().filter((row) => !isFilled(row) && typeOf(row) !== newRowType()).forEach((row) => setType(row, newRowType()));
        rowsOf().forEach((row) => row.classList.toggle('hidden', !isVisible(row)));
        const blankRows = visibleRows().filter((row) => !isFilled(row)).length;
        for (let added = blankRows; added < BLANK_ROWS; added++) addRow({}, false);
        refresh();
    }

    function addRow(values = {}, focus = true) {
        const holder = document.createElement('template');
        holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', nextIndex++).trim();
        const row = holder.content.firstElementChild;
        const visible = visibleRows();
        const previous = visible[visible.length - 1] || rowsOf().at(-1);
        (rowsOf().at(-1) || table.querySelector('thead')).after(row);
        field(row, 'type').value = values.type || newRowType();
        clearOptions(row);
        applyType(row);
        if (previous) {
            setValue(row, 'date', field(previous, 'date').value);
            setValue(row, 'payment_method', field(previous, 'payment_method').value);
        }
        Object.entries(values).forEach(([name, value]) => { if (name !== 'type') setValue(row, name, value); });
        row.classList.toggle('hidden', !isVisible(row));
        refresh();
        if (focus) field(row, 'description').focus();
        return row;
    }

    function removeRow(row) {
        const visible = visibleRows();
        const at = visible.indexOf(row);
        removed = { row, before: row.nextElementSibling };
        row.remove();
        if (!rowsOf().length) addRow({}, false);
        bk('undo-text').textContent = isFilled(row) ? `Row ${at + 1} removed` : 'Empty row removed';
        bk('undo').classList.remove('hidden');
        refresh();
        const left = visibleRows();
        if (left.length) field(left[Math.min(Math.max(at, 0), left.length - 1)], 'description').focus();
    }

    function undoRemove() {
        if (!removed) return;
        const { row, before } = removed;
        if (before?.isConnected) before.before(row);
        else (rowsOf().at(-1) || table.querySelector('thead')).after(row);
        removed = null;
        bk('undo').classList.add('hidden');
        row.classList.toggle('hidden', !isVisible(row));
        refresh();
        field(row, 'description').focus();
    }

    // Focusable cells of a row in order, drawer included when open
    const navItems = (row) => [...row.querySelectorAll('input, button.ss-btn, [data-nav]')].filter((element) => (
        !element.disabled
        && element.type !== 'hidden'
        && element.tabIndex !== -1
        && !element.classList.contains('ss-native')
        && isShown(element)
    ));

    const focusElement = (element) => {
        if (!element) return;
        element.focus();
        if (element.select && ['text', 'number'].includes(element.type)) element.select();
    };

    function move(row, from, step) {
        const items = navItems(row);
        const next = items[items.indexOf(from) + step];
        if (next) return focusElement(next);
        const visible = visibleRows();
        const at = visible.indexOf(row);
        if (step > 0) {
            if (at === visible.length - 1) addRow();
            else focusElement(field(visible[at + 1], 'description'));
        } else if (at > 0) {
            focusElement(navItems(visible[at - 1]).at(-1));
        }
    }

    function copyFromAbove(row, cell) {
        const visible = visibleRows();
        const at = visible.indexOf(row);
        if (at < 1) return;
        const above = visible[at - 1];
        if (cell === 'type') {
            setType(row, typeOf(above));
            row.querySelector('[data-cell="type"]').focus();
            return;
        }
        let name = CELL_FIELD[cell];
        if (cell === 'category') {
            if (typeOf(above) !== typeOf(row)) {
                window.showToast?.('The row above is a different type', 'error');
                return;
            }
            name = CATEGORY_FIELD[typeOf(row)];
        }
        if (cell === 'tally' && typeOf(above) !== 'income') return;
        if (!name) return;
        setValue(row, name, field(above, name).value);
        refresh();
    }

    function pasteList() {
        const type = newRowType();
        const date = bk('paste-date').value || config.today;
        const lines = bk('paste-text').value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
        const emptyRows = visibleRows().filter((row) => !isFilled(row) && typeOf(row) === type);
        let added = 0;
        lines.forEach((line) => {
            const parts = line.split(/\t|,/).map((part) => part.trim()).filter(Boolean);
            const amountIndex = parts.findIndex((part) => /^₹?\d+(\.\d+)?$/.test(part.replace(/,/g, '')));
            if (amountIndex === -1) return;
            const amount = parts[amountIndex].replace(/[₹,]/g, '');
            const methodIndex = parts.findIndex((part, i) => i !== amountIndex && config.paymentMethods.some((m) => m.toLowerCase() === part.toLowerCase()));
            const method = methodIndex >= 0 ? config.paymentMethods.find((m) => m.toLowerCase() === parts[methodIndex].toLowerCase()) : null;
            // For income, a word matching a known source fills Source instead of the description
            const sourceIndex = type === 'income'
                ? parts.findIndex((part, i) => i !== amountIndex && i !== methodIndex && config.incomeSources.some((s) => s.toLowerCase() === part.toLowerCase()))
                : -1;
            const description = parts.filter((part, i) => ![amountIndex, methodIndex, sourceIndex].includes(i)).join(', ');
            const values = { date, description, amount };
            if (method) values.payment_method = method;
            if (sourceIndex >= 0) values.source = config.incomeSources.find((s) => s.toLowerCase() === parts[sourceIndex].toLowerCase());
            const row = emptyRows.shift();
            if (row) Object.entries(values).forEach(([name, value]) => setValue(row, name, value));
            else addRow({ type, ...values }, false);
            added++;
        });
        bk('paste-text').value = '';
        bk('paste').classList.add('hidden');
        refresh();
        window.showToast?.(`Added ${added} line${added === 1 ? '' : 's'}`);
    }

    // Save all: blocked while any row has a problem. Each bad cell gets its message under it
    // (shared validation, app.js window.formErrors) and the first one is focused.
    function cellProblems(row) {
        if (!isFilled(row)) return [];
        const list = [];
        const amount = field(row, 'amount');
        if (amount.value.trim() === '') list.push({ field: amount, message: 'Enter the amount.' });
        else if (!(num(amount.value) > 0)) list.push({ field: amount, message: 'Amount must be more than 0.' });
        if (!field(row, 'date').value) list.push({ field: field(row, 'date'), message: 'Pick the date.' });
        if (typeOf(row) === 'personal' && !field(row, 'personal_category').value) list.push({ field: field(row, 'personal_category'), message: 'Pick a category.' });
        if (typeOf(row) === 'expense' && !field(row, 'expense_category').value) list.push({ field: field(row, 'expense_category'), message: 'Pick a category.' });
        if (typeOf(row) === 'income' && !field(row, 'source').value) list.push({ field: field(row, 'source'), message: 'Pick a source.' });
        if (typeOf(row) === 'expense' && num(field(row, 'change_received').value) < 0) list.push({ field: field(row, 'change_received'), message: 'Change cannot be negative.' });
        const position = visibleRows().indexOf(row) + 1;
        return list.map((problem) => ({ ...problem, label: `Row ${position || '?'} ${problem.field.dataset.cell || problem.field.dataset.field || ''}`.trim() }));
    }
    form.feCheck = () => {
        const bad = rowsOf().filter((row) => problemOf(row));
        if (bad.length && bad.some((row) => !isVisible(row))) setView('all');
        return bad.flatMap(cellProblems);
    };

    form.addEventListener('input', (event) => {
        const row = event.target.closest('tbody[data-row]');
        if (row) delete row.dataset.serverError;
        refresh();
    });
    form.addEventListener('change', () => refresh());

    form.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button || !form.contains(button)) return;
        const row = button.closest('tbody[data-row]');
        if (button.dataset.view) setView(button.dataset.view, true);
        else if (button.dataset.newType) { newType = button.dataset.newType; setView('all', true); }
        else if (button.dataset.cell === 'type' && row) {
            const order = ['expense', 'personal', 'income'];
            setType(row, order[(order.indexOf(typeOf(row)) + 1) % 3]);
        } else if (button.dataset.cell === 'opt' && row) setOpen(row, !isOpen(row), true);
        else if (button.hasAttribute('data-remove') && row) removeRow(row);
        else if (button.dataset.bk === 'add') addRow();
        else if (button.dataset.bk === 'add5') { for (let i = 0; i < 5; i++) addRow({}, false); }
        else if (button.dataset.bk === 'paste-toggle') { bk('paste').classList.toggle('hidden'); if (!bk('paste').classList.contains('hidden')) bk('paste-text').focus(); }
        else if (button.dataset.bk === 'paste-add') pasteList();
        else if (button.dataset.bk === 'undo-btn') undoRemove();
    });
    document.querySelector('[data-bk="keys"]')?.addEventListener('click', () => window.showKeySheet?.(KEYMAP));

    form.addEventListener('keydown', (event) => {
        const target = event.target;
        const typing = ['INPUT', 'TEXTAREA'].includes(target.tagName) && !['checkbox', 'radio'].includes(target.type);
        if (event.ctrlKey && event.key === 'Enter') { event.preventDefault(); form.requestSubmit(); return; }
        if (event.altKey && event.code === 'KeyN') { event.preventDefault(); addRow(); return; }
        if (event.key === '?' && !typing) { event.preventDefault(); window.showKeySheet?.(KEYMAP); return; }
        const row = target.closest('tbody[data-row]');
        if (!row) return;
        if (event.altKey && event.code === 'KeyO') { event.preventDefault(); setOpen(row, !isOpen(row), !isOpen(row)); return; }
        if (event.altKey && event.key === 'Backspace') { event.preventDefault(); removeRow(row); return; }
        const cell = cellOf(target);
        if (event.ctrlKey && event.code === 'KeyD' && cell && cell !== 'opt') { event.preventDefault(); copyFromAbove(row, cell); return; }
        if (cell === 'type' && /^[epi]$/i.test(event.key) && !event.ctrlKey && !event.altKey && !event.metaKey) {
            event.preventDefault();
            setType(row, { e: 'expense', p: 'personal', i: 'income' }[event.key.toLowerCase()]);
            return;
        }
        if (event.key === 'Enter' && !event.ctrlKey && !event.altKey && (target.tagName === 'INPUT' || ['type', 'opt'].includes(cell))) {
            event.preventDefault();
            move(row, target, event.shiftKey ? -1 : 1);
        }
    });

    // Document-level so Alt+N / Ctrl+Enter / ? also work before a cell has focus
    document.addEventListener('keydown', (event) => {
        if (form.contains(event.target) || document.querySelector('.ss-pop') || event.target.closest?.('[role="dialog"], .fixed')) return;
        const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName);
        if (event.ctrlKey && event.key === 'Enter') { event.preventDefault(); form.requestSubmit(); }
        else if (event.altKey && event.code === 'KeyN') { event.preventDefault(); addRow(); }
        else if (event.key === '?' && !typing) { event.preventDefault(); window.showKeySheet?.(KEYMAP); }
    });

    rowsOf().forEach(applyType);
    setView('all');
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-bulk-entry]').forEach(initBulkEntry);
});
