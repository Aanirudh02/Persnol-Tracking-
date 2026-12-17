// Recurring pages (resources/views/finance/recurring): the timing lists with an own gap, the small
// dialogs (stop, start again, reason), the Add recurring form and the history chart.
import Chart from 'chart.js/auto';
import { money } from './recurring-hint.js';

const UNITS = { day: 'day', week: 'week', month: 'month', year: 'year' };
const isShown = (element) => !!element && element.getClientRects().length > 0;

/* ---------- timing lists: "Set my own gap…" ---------- */
function initTimings(page) {
    const dialog = page.querySelector('#rec-own');
    if (!dialog) return;
    const count = dialog.querySelector('[data-own-count]');
    const unit = dialog.querySelector('[data-own-unit]');
    const error = dialog.querySelector('[data-own-error]');
    const before = new WeakMap();
    let select = null;

    page.querySelectorAll('select[data-timing]').forEach((list) => before.set(list, list.value));

    page.addEventListener('change', (event) => {
        const list = event.target.closest?.('select[data-timing]');
        if (!list) return;
        if (list.value === 'own') {
            select = list;
            // The list keeps its old choice until the gap is confirmed
            list.value = before.get(list) ?? '1 month';
            error.hidden = true;
            dialog.showModal();
            count.focus();
            count.select();
            return;
        }
        before.set(list, list.value);
        if (list.hasAttribute('data-submit')) list.form.requestSubmit();
    });

    dialog.querySelector('form').addEventListener('submit', (event) => {
        event.preventDefault();
        const number = Number(count.value.trim());
        if (!Number.isInteger(number) || number < 1 || number > 999) {
            error.hidden = false;
            count.focus();
            return;
        }
        const value = `${number} ${unit.value}`;
        if (![...select.options].some((option) => option.value === value)) {
            select.add(new Option(`Every ${number} ${UNITS[unit.value]}${number === 1 ? '' : 's'}`, value), 0);
        }
        select.value = value;
        dialog.close();
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

/* ---------- dialogs ---------- */
const SENT = 'rec-dialog-sent';

function fillDialog(dialog, { action, name, values }) {
    const form = dialog.querySelector('form');
    form.reset();
    form.action = action;
    dialog.querySelectorAll('[data-rec-name]').forEach((element) => { element.textContent = name; });
    Object.entries(values).forEach(([key, value]) => {
        const field = form.elements[key];
        if (field.type === 'checkbox') field.checked = !!value;
        else field.value = value ?? '';
    });
    window.formErrors.clear(form);
    form.dispatchEvent(new Event('rec:filled'));
}

// The server refused what was sent from a dialog: it opens again with the same values and the message
function initRefused(page) {
    let sent = null;
    try { sent = JSON.parse(sessionStorage.getItem(SENT) || 'null'); sessionStorage.removeItem(SENT); } catch { /* private mode */ }
    page.querySelectorAll('dialog.bulk-dialog form[method="POST" i]').forEach((form) => {
        const dialog = form.closest('dialog');
        form.addEventListener('submit', () => {
            const values = Object.fromEntries([...form.elements].filter((field) => field.name && !field.name.startsWith('_')).map((field) => [field.name, field.type === 'checkbox' ? field.checked : field.value]));
            const name = dialog.querySelector('[data-rec-name]')?.textContent;
            try { sessionStorage.setItem(SENT, JSON.stringify({ path: location.pathname, id: dialog.id, action: form.action, name, values })); } catch { /* private mode */ }
        });
        if (sent?.id === dialog.id && sent.path === location.pathname && document.getElementById('fe-server')) {
            fillDialog(dialog, sent);
            dialog.showModal();
        }
    });
}

function initDialogs(page) {
    page.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-rec-open]');
        if (opener) {
            const dialog = document.getElementById(`rec-${opener.dataset.recOpen}`);
            fillDialog(dialog, { action: opener.dataset.action, name: opener.dataset.name, values: JSON.parse(opener.dataset.values || '{}') });
            dialog.showModal();
            return;
        }
        if (event.target.closest('[data-rec-close]') || event.target.matches('dialog.bulk-dialog')) {
            event.target.closest('dialog').close();
        }
        // The timing picked in the row goes along to the Edit form
        const edit = event.target.closest('[data-rec-edit]');
        if (edit) {
            const url = new URL(edit.href);
            url.searchParams.set('timing', edit.closest('form').elements.timing.value);
            edit.href = url.toString();
        }
    });
}

/* ---------- predictions on Coming up, approximate expenses ---------- */
function initPlan(form) {
    const { book, amount, done_by: doneBy } = form.elements;
    const paint = () => {
        form.querySelectorAll('[data-plan-book]').forEach((box) => { box.hidden = box.dataset.planBook !== book.value; });
        const mine = form.querySelector('[data-plan-mine]');
        if (mine) mine.hidden = doneBy.value !== 'Me';
    };
    book.addEventListener('change', () => {
        // The other kind has its own category field, so the old messages no longer fit
        window.formErrors.clear(form);
        paint();
    });
    doneBy?.addEventListener('change', paint);
    form.addEventListener('rec:filled', paint);
    form.feCheck = () => {
        const list = [];
        const value = amount.value.trim();
        if (value !== '' && !(Number.isFinite(Number(value)) && Number(value) >= (amount.required ? 0.01 : 0))) {
            list.push({ field: amount, message: amount.required ? 'Enter a number more than 0.' : 'Enter a number, 0 or more.' });
        }
        form.querySelectorAll('[data-plan-needs]:not([hidden])').forEach((box) => {
            const field = form.elements[box.dataset.planNeeds];
            if (!field.value) list.push({ field, message: 'Pick a category.' });
        });
        return list;
    };
    paint();
}

/* ---------- family money moves ---------- */
function initMove(form) {
    const { from, to, is_linked: linked, returns_move_id: returns } = form.elements;
    const box = (name) => form.querySelector(`[data-move="${name}"]`);
    const prefers = (select, key) => select.selectedOptions[0]?.dataset[key] === '1';
    const paint = () => {
        const toMe = to.value === 'me' && from.value !== 'me' && from.value !== 'outside';
        const fromMe = from.value === 'me' && to.value !== 'me';
        box('people').hidden = !!returns.value;
        box('linked').hidden = !((toMe && from.value) || (fromMe && to.value));
        box('income').hidden = !toMe;
        box('expense').hidden = !fromMe;
        box('category').hidden = box('linked').hidden || !fromMe || !linked.checked;
    };
    [from, to].forEach((select) => select.addEventListener('change', () => {
        // Each person's own setting fills in the tick; it can be changed for this one
        linked.checked = to.value === 'me' ? prefers(from, 'income') : (from.value === 'me' && prefers(to, 'expense'));
        window.formErrors.clear(form);
        paint();
    }));
    linked.addEventListener('change', paint);
    form.addEventListener('rec:filled', paint);
    form.feCheck = () => {
        const list = [];
        const amount = form.elements.amount;
        if (amount.value.trim() !== '' && !(Number(amount.value) >= 0.01)) list.push({ field: amount, message: 'Enter a number more than 0.' });
        if (!returns.value) {
            if (!from.value) list.push({ field: from, message: 'Pick who gave it.' });
            if (!to.value) list.push({ field: to, message: 'Pick who took it.' });
            else if (from.value === to.value) list.push({ field: to, message: 'Pick two different people.' });
            else if (from.value === 'outside' && to.value === 'me') list.push({ field: to, message: 'Money that comes to you from outside is an income. Add it in Income.' });
        }
        if (!box('category').hidden && !form.elements.category_id.value) list.push({ field: form.elements.category_id, message: 'Pick a category.' });
        return list;
    };
    paint();
}

/* ---------- savings goals: a name is used once ---------- */
function initNames(form) {
    const names = JSON.parse(form.dataset.recNames).map((name) => name.toLowerCase());
    const field = form.elements.name;
    let own = '';
    form.addEventListener('rec:filled', () => { own = form.action.endsWith('/savings-goals') ? '' : field.value.trim().toLowerCase(); });
    form.feCheck = () => {
        const name = field.value.trim().toLowerCase();
        return name !== own && names.includes(name) ? [{ field, message: 'You already have a goal with this name.' }] : [];
    };
}

/* ---------- Add / Edit form ---------- */
function initForm(form) {
    const config = JSON.parse(form.dataset.config);
    const facts = new Map(config.facts.map((fact) => [String(fact.id), fact]));
    const category = form.elements.category_id;
    const nameField = form.querySelector('[data-rec-name-field]');
    const one = form.querySelector('[data-rec-one]');
    const subs = form.querySelector('[data-rec-subs]');
    const rows = form.querySelector('[data-rec-sub-rows]');
    const template = form.querySelector('[data-rec-sub-row]');
    let drawnFor = null;

    const isCategory = () => form.elements.match?.value === 'category';
    const childrenOf = (id) => (id ? config.facts.filter((fact) => String(fact.parent) === String(id)) : []);

    const drawRows = (parentId) => {
        if (drawnFor === parentId) return;
        drawnFor = parentId;
        rows.replaceChildren(...childrenOf(parentId).map((fact) => {
            const row = template.content.firstElementChild.cloneNode(true);
            const field = (name) => row.querySelector(`[data-s="${name}"]`);
            const old = config.old[fact.id];
            ['on', 'timing', 'usual_amount', 'next_date'].forEach((name) => { field(name).name = `subs[${fact.id}][${name}]`; });
            row.querySelector('b').textContent = fact.name;
            row.querySelector('small').textContent = fact.tracked
                ? 'Already tracked'
                : fact.times ? `${fact.times} ${fact.times === 1 ? 'entry' : 'entries'}, last ${money(fact.amount)} on ${fact.last}` : 'No entry yet';
            const timing = old?.timing || fact.timing || '1 month';
            if (![...field('timing').options].some((option) => option.value === timing)) {
                const [number, unit] = timing.split(' ');
                field('timing').add(new Option(`Every ${number} ${unit}${number === '1' ? '' : 's'}`, timing), 0);
            }
            field('timing').value = timing;
            field('timing').setAttribute('aria-label', `How often: ${fact.name}`);
            field('usual_amount').value = old?.usual_amount ?? '';
            field('next_date').value = old?.next_date ?? '';
            field('on').checked = !fact.tracked && (Object.keys(config.old).length ? !!old?.on : fact.times > 0);
            if (fact.tracked) row.querySelectorAll('input, select').forEach((input) => { input.disabled = true; });
            return row;
        }));
    };

    const paint = () => {
        const children = isCategory() && config.bySubcategory ? childrenOf(category.value) : [];
        const each = children.length > 0 && form.elements.sub_mode?.value === 'each';
        nameField.classList.toggle('hidden', isCategory());
        form.querySelector('[data-rec-optional]')?.classList.toggle('hidden', isCategory());
        one.classList.toggle('hidden', each);
        if (subs) {
            subs.classList.toggle('hidden', children.length === 0);
            rows.classList.toggle('hidden', !each);
            form.elements.by_subcategory.value = each ? '1' : '0';
            if (children.length) drawRows(category.value);
        }
        const timing = one.querySelector('select[data-timing]').value;
        one.querySelectorAll('[data-rec-next]').forEach((element) => element.classList.toggle('hidden', timing === '1 day' || timing === 'any'));
    };

    const isAmount = (value) => value.trim() === '' || (Number.isFinite(Number(value)) && Number(value) >= 0);
    form.feCheck = () => {
        const list = [];
        const each = form.elements.by_subcategory?.value === '1';
        if (isCategory() && !category.value) list.push({ field: category, message: 'Pick a category.' });
        if (!isCategory() && !form.elements.name.value.trim()) list.push({ field: form.elements.name, message: 'Enter a name.' });
        const amounts = each ? [...rows.querySelectorAll('[data-s="usual_amount"]:not(:disabled)')] : [form.elements.usual_amount];
        amounts.forEach((field) => {
            if (!isAmount(field.value)) list.push({ field, message: 'Enter a number, 0 or more.' });
        });
        if (each && !rows.querySelector('[data-s="on"]:checked')) list.push({ control: rows, message: 'Tick at least one.', label: 'Inside this category' });
        return list;
    };

    form.addEventListener('change', paint);
    form.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        if (event.ctrlKey) {
            event.preventDefault();
            form.requestSubmit();
        } else if (event.target.matches('input')) {
            event.preventDefault();
            window.focusNextField(event.target, event.shiftKey ? -1 : 1);
        }
    });
    paint();
    const first = form.elements.name;
    if (isShown(first) && !first.value) first.focus();
    return facts;
}

/* ---------- history chart ---------- */
function initChart(canvas) {
    const points = JSON.parse(canvas.dataset.recChart);
    const ink = { text: '#64748b', grid: '#e2e8f0', line: '#334155', dot: '#0f172a' };
    const style = getComputedStyle(document.body);
    new Chart(canvas, {
        type: 'line',
        data: {
            labels: points.map((point) => point.short),
            datasets: [{
                data: points.map((point) => point.amount),
                borderColor: ink.line, borderWidth: 2, tension: 0,
                pointBackgroundColor: ink.dot, pointBorderColor: '#fff', pointBorderWidth: 2,
                pointRadius: 5, pointHoverRadius: 7, pointHitRadius: 20,
            }],
        },
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            font: { family: style.fontFamily },
            interaction: { mode: 'index', intersect: false },
            layout: { padding: { top: 8, right: 8 } },
            plugins: {
                legend: { display: false },
                tooltip: {
                    displayColors: false,
                    callbacks: {
                        title: (items) => points[items[0].dataIndex].label,
                        label: (item) => {
                            const { amount, times } = points[item.dataIndex];
                            return money(amount) + (times === null ? '' : `, ${times} ${times === 1 ? 'time' : 'times'}`);
                        },
                    },
                },
            },
            scales: {
                x: { grid: { display: false }, border: { color: ink.grid }, ticks: { color: ink.text, maxRotation: 0, autoSkipPadding: 16 } },
                y: { beginAtZero: true, grace: '8%', grid: { color: ink.grid }, border: { display: false }, ticks: { color: ink.text, maxTicksLimit: 5, callback: (value) => money(value) } },
            },
        },
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-recurring]').forEach((page) => {
        initTimings(page);
        initDialogs(page);
        page.querySelectorAll('[data-rec-form]').forEach(initForm);
        page.querySelectorAll('[data-rec-plan]').forEach(initPlan);
        page.querySelectorAll('[data-rec-names]').forEach(initNames);
        page.querySelectorAll('[data-rec-move]').forEach(initMove);
        page.querySelectorAll('[data-rec-chart]').forEach(initChart);
        initRefused(page);
    });
});
