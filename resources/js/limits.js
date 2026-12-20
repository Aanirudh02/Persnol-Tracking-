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

    // Added and nothing chosen or typed in it yet
    const isBlank = (row) => 'limitNew' in row.dataset && part(row, 'category').value === '' && part(row, 'period').value === 'month'
        && part(row, 'repeats').value === 'every' && part(row, 'amount').value === '' && !part(row, 'amount').validity.badInput;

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
        // One time can be without a limit. The empty row is not sent, so it may stay empty
        part(row, 'amount').required = !isSingle && !isBlank(row);
        part(row, 'amount').placeholder = isSingle ? 'Empty: no limit' : '';
    };
    const rowsOf = (panel) => [...panel.querySelectorAll('[data-limit-row]')];

    // Add puts one more empty row above the button. The focus stays on the button, so the page never jumps to a field
    const addRow = (panel) => {
        const holder = document.createElement('div');
        holder.innerHTML = panel.querySelector('template').innerHTML.replaceAll('__row__', `n${Date.now()}${rowsOf(panel).length}`);
        const row = holder.firstElementChild;
        paint(row);
        panel.querySelector('[data-limit-rows]').append(row);
        return row;
    };

    form.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-limit-tab]');
        if (tab) { open(tab.dataset.limitTab); return; }

        const add = event.target.closest('[data-limit-add]');
        if (add) {
            addRow(add.closest('[data-limit-book]'));
            add.scrollIntoView({ block: 'nearest', behavior: 'instant' });
            return;
        }

        const remove = event.target.closest('[data-limit-remove]');
        if (remove) {
            const panel = remove.closest('[data-limit-book]');
            window.formErrors.clear(form);
            remove.closest('[data-limit-row]').remove();
            if (!rowsOf(panel).length) addRow(panel);
            panel.querySelector('[data-limit-add]').focus({ preventScroll: true });
            return;
        }

        // Something is missing in the other tab: show it before the fields are checked
        if (event.target.closest('button[type="submit"]')) {
            const wrong = [...panels].sort((a, b) => a.hidden - b.hidden).find((panel) => [...panel.querySelectorAll('input, select')].some((field) => field.willValidate && !field.validity.valid));
            if (wrong) open(wrong.dataset.limitBook);
        }
    });
    form.addEventListener('input', (event) => {
        const row = event.target.closest('[data-limit-row]');
        if (row) paint(row);
    });
    form.addEventListener('formdata', (event) => {
        form.querySelectorAll('[data-limit-row]').forEach((row) => {
            if (isBlank(row)) row.querySelectorAll('[name]').forEach((field) => event.formData.delete(field.name));
        });
    });
    form.addEventListener('fe:invalid', () => {
        const bad = form.querySelector('.fe-bad')?.closest('[data-limit-book]');
        if (bad?.hidden) open(bad.dataset.limitBook);
    });
    form.querySelectorAll('[data-limit-row]').forEach(paint);
});
