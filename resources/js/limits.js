// Settings → My choices → My limits: rows added one by one, Normal and Personal as tabs, one Save for all of them.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('limits-form');
    if (!form) return;
    const panels = [...form.querySelectorAll('[data-limit-book]')];
    const tabs = [...form.querySelectorAll('[data-limit-tab]')];
    const part = (row, name) => row.querySelector(`[data-l="${name}"]`);

    const open = (book) => {
        panels.forEach((panel) => { panel.hidden = panel.dataset.limitBook !== book; });
        tabs.forEach((tab) => {
            const isOn = tab.dataset.limitTab === book;
            tab.classList.toggle('is-on', isOn);
            tab.setAttribute('aria-pressed', String(isOn));
        });
    };

    const paint = (row) => {
        const period = part(row, 'period').value;
        const isSingle = part(row, 'repeats').value === 'one';
        [...part(row, 'repeats').options].forEach((option) => { option.textContent = `${option.value === 'one' ? 'Only one' : 'Every'} ${period}`; });
        ['month', 'date'].forEach((name) => {
            const input = part(row, name);
            const isShown = isSingle && (name === 'month') === (period === 'month');
            input.closest('label').hidden = !isShown;
            input.disabled = !isShown;
        });
        part(row, 'day-label').textContent = period === 'week' ? 'Any day of that week' : 'Which day';
        // One time can be without a limit
        part(row, 'amount').required = !isSingle;
        part(row, 'amount').placeholder = isSingle ? 'Empty: no limit' : '';
    };
    const paintEmpty = (panel) => { panel.querySelector('[data-limit-none]').hidden = panel.querySelector('[data-limit-row]') !== null; };

    let next = form.querySelectorAll('[data-limit-row]').length;
    form.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-limit-tab]');
        if (tab) { open(tab.dataset.limitTab); return; }

        const add = event.target.closest('[data-limit-add]');
        if (add) {
            const panel = add.closest('[data-limit-book]');
            const holder = document.createElement('div');
            holder.innerHTML = panel.querySelector('template').innerHTML.replaceAll('__row__', `n${next++}`);
            const row = holder.firstElementChild;
            panel.querySelector('[data-limit-rows]').append(row);
            paint(row);
            paintEmpty(panel);
            part(row, 'category').focus();
            return;
        }

        const remove = event.target.closest('[data-limit-remove]');
        if (remove) {
            const panel = remove.closest('[data-limit-book]');
            window.formErrors.clear(form);
            remove.closest('[data-limit-row]').remove();
            paintEmpty(panel);
            panel.querySelector('[data-limit-add]').focus();
            return;
        }

        // Something is missing in the other tab: show it before the fields are checked
        if (event.target.closest('button[type="submit"]')) {
            const wrong = [...panels].sort((a, b) => a.hidden - b.hidden).find((panel) => [...panel.querySelectorAll('input, select')].some((field) => field.willValidate && !field.validity.valid));
            if (wrong) open(wrong.dataset.limitBook);
        }
    });
    form.addEventListener('change', (event) => {
        const row = event.target.closest('[data-limit-row]');
        if (row) paint(row);
    });
    form.addEventListener('fe:invalid', () => {
        const bad = form.querySelector('.fe-bad')?.closest('[data-limit-book]');
        if (bad?.hidden) open(bad.dataset.limitBook);
    });
    form.querySelectorAll('[data-limit-row]').forEach(paint);
});
