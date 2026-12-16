// Bulk actions of the Expenses and Personal expenses lists (x-bulk-bar): ticking rows, the strip
// and its dialog. Every action first asks the server what it would do (count, total, what is left
// out), then sends it. "Select all N results" sends the page's filters, not a list of ids.
(function () {
    const money = (value) => `₹${Number(value).toLocaleString('en-IN', { minimumFractionDigits: value % 1 ? 2 : 0, maximumFractionDigits: 2 })}`;
    const plural = (count, word = 'expense') => `${count} ${word}${count === 1 ? '' : 's'}`;
    const same = (a, b) => String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase();

    const TITLES = {
        category: 'Change category',
        classification: 'Change classification',
        group: 'Group expenses',
        add_to_group: 'Add to an existing group',
        settle: 'Settle expenses',
        reopen: 'Reopen expenses',
        archive: 'Archive expenses',
        statement: 'Create statement',
        done: 'Change Done by / Done to',
        record_normal: 'Record as normal expense',
        restore: 'Restore expenses',
        delete: 'Delete expenses',
    };
    const BUTTONS = {
        category: 'Change', classification: 'Change', group: 'Group', add_to_group: 'Add', settle: 'Settle',
        reopen: 'Reopen', archive: 'Archive', statement: 'Create', done: 'Change', record_normal: 'Record',
        restore: 'Restore', delete: 'Delete',
    };

    function init(bar) {
        const config = JSON.parse(bar.querySelector('[data-bulk-config]').textContent);
        const dialog = document.getElementById('bulk-dialog');
        const form = dialog.querySelector('[data-bulk-form]');
        const part = (name) => dialog.querySelector(`[data-bulk-${name}]`);
        const rows = () => [...document.querySelectorAll('input[data-bulk-row]')];
        const groupBoxes = () => [...document.querySelectorAll('input[data-bulk-group]')];
        const inGroup = (id) => rows().filter((row) => row.dataset.group === id);
        let allResults = false;
        let action = null;
        let preview = null;

        const ticked = () => rows().filter((row) => row.checked);
        const setBox = (box, list) => {
            const on = list.filter((row) => row.checked).length;
            box.checked = list.length > 0 && on === list.length;
            box.indeterminate = on > 0 && on < list.length;
        };

        const paint = () => {
            const list = rows();
            const selected = ticked();
            groupBoxes().forEach((box) => setBox(box, inGroup(box.dataset.bulkGroup)));
            document.querySelectorAll('input[data-bulk-all]').forEach((box) => setBox(box, list));
            list.forEach((row) => row.closest('tr')?.classList.toggle('bulk-picked', row.checked));

            const any = selected.length > 0;
            bar.querySelector('[data-bulk-idle]').classList.toggle('hidden', any);
            bar.querySelector('[data-bulk-active]').classList.toggle('hidden', !any);
            if (!any) { allResults = false; return; }

            const total = selected.reduce((sum, row) => sum + Number(row.dataset.amount || 0), 0);
            bar.querySelector('[data-bulk-summary]').textContent = allResults
                ? `All ${config.resultCount} results selected · ${money(config.resultTotal)}`
                : `${selected.length} selected · ${money(Math.round(total * 100) / 100)}`;
            const more = bar.querySelector('[data-bulk-select-results]');
            const offer = !allResults && selected.length === list.length && config.resultCount > list.length;
            more.classList.toggle('hidden', !offer);
            more.textContent = `Select all ${config.resultCount} results`;
        };

        document.addEventListener('change', (event) => {
            const box = event.target;
            if (box.matches?.('input[data-bulk-all]')) rows().forEach((row) => { row.checked = box.checked; });
            else if (box.matches?.('input[data-bulk-group]')) inGroup(box.dataset.bulkGroup).forEach((row) => { row.checked = box.checked; });
            else if (!box.matches?.('input[data-bulk-row]')) return;
            allResults = false;
            paint();
        });
        bar.querySelector('[data-bulk-select-results]').addEventListener('click', () => { allResults = true; paint(); });
        bar.querySelector('[data-bulk-clear]').addEventListener('click', () => {
            allResults = false;
            rows().forEach((row) => { row.checked = false; });
            paint();
        });
        document.querySelector('[data-bulk-dismiss]')?.addEventListener('click', (event) => event.target.closest('[data-bulk-result]').remove());

        // ---------- the dialog ----------

        const selection = () => ({
            action,
            status: config.status,
            ...(allResults ? { select_all: true, filters: config.filters } : { ids: ticked().map((row) => Number(row.value)) }),
        });

        const send = async (url, body) => {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify(body),
            });
            return { ok: response.ok, status: response.status, data: await response.json().catch(() => ({})) };
        };

        const fail = ({ status, data }) => {
            const problems = Object.entries(data.errors || {}).map(([key, messages]) => {
                const field = [...form.querySelectorAll(`[name="${key}"]`)].find((item) => !item.closest('fieldset:disabled'));
                return { field, message: messages[0] };
            });
            if (!problems.length) {
                problems.push({ message: status === 419 ? 'The page is out of date. Reload it and try again.' : (data.message || 'That did not work. Try again.') });
            }
            window.formErrors.show(form, problems, { server: true });
        };

        const listItems = (list, items, left, right) => list.replaceChildren(...items.map((item) => {
            const line = document.createElement('li');
            line.append(
                Object.assign(document.createElement('span'), { textContent: left(item) }),
                Object.assign(document.createElement('em'), { textContent: right(item) }),
            );
            return line;
        }));

        const fieldOf = (id) => form.querySelector(`#bulk-${id}`);

        const fillSubcategories = () => {
            const main = fieldOf('category');
            const sub = fieldOf('subcategory');
            if (!main) return;
            const children = config.categories.filter((category) => String(category.parent_id) === main.value)
                .sort((a, b) => a.name.localeCompare(b.name));
            sub.replaceChildren(
                new Option('None, keep on main', ''),
                ...children.map((category) => new Option(category.name, category.id)),
                ...(main.value ? [new Option('+ New subcategory', 'new')] : []),
            );
            sub.value = '';
            showNewName();
        };
        const showNewName = () => {
            const box = part('new');
            const isNew = fieldOf('subcategory').value === 'new';
            box.hidden = !isNew;
            const input = fieldOf('new-subcategory');
            input.disabled = !isNew;
            input.required = isNew;
        };

        // Copies of personal expenses: offer the personal category with the same names
        const suggestPersonal = () => {
            const select = fieldOf('personal-category');
            if (!select || part('copies').hidden) return;
            const main = fieldOf('category');
            const sub = fieldOf('subcategory');
            const mainName = main.value ? main.selectedOptions[0].textContent : '';
            let subName = '';
            if (sub.value === 'new') subName = fieldOf('new-subcategory').value;
            else if (sub.value) subName = sub.selectedOptions[0].textContent;
            const mains = config.personalCategories.filter((category) => !category.parent_id && same(category.name, mainName));
            const found = subName
                ? config.personalCategories.find((category) => same(category.name, subName) && mains.some((item) => item.id === category.parent_id))
                : mains[0];
            select.value = found ? String(found.id) : '';
        };

        fieldOf('category')?.addEventListener('change', () => { fillSubcategories(); suggestPersonal(); });
        fieldOf('subcategory')?.addEventListener('change', () => {
            showNewName();
            suggestPersonal();
            if (fieldOf('subcategory').value === 'new') fieldOf('new-subcategory').focus();
        });
        fieldOf('new-subcategory')?.addEventListener('input', suggestPersonal);

        const render = () => {
            const permanent = config.status === 'archived';
            const eligible = preview.eligible_count;
            const some = eligible !== preview.count;
            part('count').textContent = some
                ? `${eligible} of ${plural(preview.count)} · ${money(preview.eligible_total)} of ${money(preview.total)}`
                : `${plural(preview.count)} · ${money(preview.total)}`;
            part('title').textContent = action === 'delete' && permanent ? 'Delete permanently' : TITLES[action];

            const notes = {
                delete: permanent ? 'This removes them for good. It cannot be undone.' : 'They move to Archived, where you can restore them.',
                statement: 'Settled and archived expenses are listed but not counted in its total.',
                archive: 'They stay in Archived, out of the totals.',
            };
            part('note').textContent = notes[action] || '';

            const skipped = part('skipped');
            skipped.hidden = preview.skipped.length === 0;
            part('skipped-title').textContent = `${preview.skipped.length} will be left out`;
            listItems(part('skipped-list'), preview.skipped, (item) => item.label, (item) => item.reason);

            if (action === 'category') {
                listItems(part('now'), preview.categories, (item) => item.label, (item) => `${item.count} · ${money(item.total)}`);
                const copies = part('copies');
                if (copies) {
                    copies.hidden = preview.copies === 0;
                    fieldOf('personal-category').disabled = preview.copies === 0;
                    part('copies-note').textContent = preview.copies === 1
                        ? '1 of these is a copy of a personal expense. Its category there changes too.'
                        : `${preview.copies} of these are copies of personal expenses. Their category there changes too.`;
                }
            }

            let label = BUTTONS[action];
            if (action === 'delete') {
                const groups = preview.whole_groups;
                const box = part('whole');
                box.hidden = groups.groups === 0;
                box.querySelectorAll('input').forEach((input) => { input.disabled = groups.groups === 0; });
                part('whole-note').textContent = groups.groups === 1 ? 'A whole group is ticked.' : `${groups.groups} whole groups are ticked.`;
                part('whole-delete').textContent = `Delete all ${plural(eligible)}`;
                label = permanent ? `Delete ${eligible} permanently` : `Delete ${plural(eligible)}`;
            } else {
                label = `${label} ${plural(eligible)}`;
            }
            const submit = part('submit');
            submit.textContent = label;
            submit.classList.toggle('is-danger', action === 'delete');
            // Ungrouping still has something to do when every ticked row is left out
            submit.disabled = eligible === 0 && !(action === 'delete' && preview.whole_groups.groups > 0);
        };

        const open = async (name) => {
            action = name;
            form.reset();
            window.formErrors.clear(form);
            dialog.querySelectorAll('[data-bulk-for]').forEach((fieldset) => {
                const on = fieldset.dataset.bulkFor === action;
                fieldset.hidden = !on;
                fieldset.disabled = !on;
            });
            if (action === 'category') fillSubcategories();

            const result = await send(config.previewUrl, selection());
            if (!result.ok) {
                window.showToast?.(Object.values(result.data.errors || {})[0]?.[0] || result.data.message || 'That did not work.', 'error');
                return;
            }
            preview = result.data;
            render();
            dialog.showModal();
            const first = dialog.querySelector('fieldset:not(:disabled) button.ss-btn, fieldset:not(:disabled) input:not([type="hidden"])');
            (first && first.getClientRects().length ? first : part('submit')).focus();
        };

        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-bulk-action]');
            if (button) open(button.dataset.bulkAction);
        });
        dialog.querySelectorAll('[data-bulk-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });

        // After the shared field validation (capture phase) has let the form through
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const submit = part('submit');
            if (submit.disabled) return;
            submit.disabled = true;

            const values = Object.fromEntries(new FormData(form).entries());
            const result = await send(config.applyUrl, { ...values, ...selection(), expected_count: preview.count });
            if (!result.ok) {
                submit.disabled = false;
                fail(result);
                return;
            }
            if (result.data.redirect) window.location.assign(result.data.redirect);
            else window.location.reload();
        });

        // The browser may bring ticks back after Back
        window.addEventListener('pageshow', paint);
        paint();
    }

    document.addEventListener('DOMContentLoaded', () => {
        const bar = document.querySelector('[data-bulk-bar]');
        if (bar) init(bar);
    });
})();
