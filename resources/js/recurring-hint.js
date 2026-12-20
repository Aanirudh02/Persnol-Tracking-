// The Add and Edit forms: when the description or category belongs to a recurring item, show its last
// amount and the change, with an optional reason. Daily items show how many times and how much this month.
// Markup: resources/views/components/recurring/hint.blade.php.

export const money = (amount) => `₹${Number(amount).toLocaleString('en-US', { minimumFractionDigits: Number(amount) % 1 === 0 ? 0 : 2, maximumFractionDigits: 2 })}`;

/**
 * description, category, amount and date are the form's own fields; category may be null.
 * total() gives the full amount of the entry, the way the recurring pages compare it.
 */
export function initRecurringHint(form, { description, category, date, amount, total }) {
    const box = form.querySelector('[data-rec-hint]');
    if (!box) return;
    const isEdit = !!box.dataset.except;
    const text = box.querySelector('[data-rec-hint-text]');
    const add = box.querySelector('[data-rec-reason-add]');
    const reason = box.querySelector('[data-rec-reason]');
    let found = null;
    let asked = null;
    let timer = null;

    const paint = () => {
        const now = total();
        box.hidden = !found?.name;
        if (box.hidden) return;

        if (found.counted) {
            text.textContent = `${found.name}: ${found.times} ${found.times === 1 ? 'time' : 'times'}, ${money(found.total)} in ${found.month}${isEdit ? ' besides this one' : ' so far'}`;
            if (add) add.hidden = true;
            return;
        }

        const difference = found.last && now > 0 ? Math.round((now - found.last.amount) * 100) / 100 : 0;
        const percent = difference && found.last.amount > 0 ? Math.round((Math.abs(difference) / found.last.amount) * 100) : 0;
        const change = !difference ? '' : ` · ${difference > 0 ? '+' : '−'}${money(Math.abs(difference))}${percent ? ` (${percent}%)` : ''}`;
        text.textContent = found.last ? `${found.name}: last ${money(found.last.amount)} on ${found.last.date}${change}` : `${found.name}: first entry`;
        if (add) add.hidden = !difference || !reason.hidden;
    };

    const ask = async () => {
        const query = new URLSearchParams({ description: description.value.trim(), category_id: category?.value || '', date: date.value, except: box.dataset.except || '' });
        if (query.toString() === asked) return;
        asked = query.toString();
        if (!description.value.trim() && !category?.value) {
            found = null;
            paint();
            return;
        }
        try {
            const response = await fetch(`${box.dataset.url}?${query}`, { headers: { Accept: 'application/json' } });
            if (asked !== query.toString()) return;
            found = response.ok ? await response.json() : null;
        } catch {
            found = null;
        }
        paint();
    };

    const refresh = () => {
        clearTimeout(timer);
        timer = setTimeout(ask, 350);
    };

    add?.addEventListener('click', () => {
        reason.hidden = false;
        reason.disabled = false;
        add.hidden = true;
        reason.focus();
    });
    description.addEventListener('input', refresh);
    category?.addEventListener('change', refresh);
    date.addEventListener('change', refresh);
    amount.addEventListener('input', paint);
    form.addEventListener('change', paint);
    // Nothing to look up any more once it is being saved
    form.addEventListener('submit', (event) => { if (!event.defaultPrevented) clearTimeout(timer); });
    refresh();
}
