// Permissions page (resources/views/settings/permissions.blade.php): ticks by role and by person.
// The whole table is kept here and sent in one go by Save permissions.
const LABELS = { view: 'View', create: 'Create', edit: 'Edit', delete: 'Delete' };
const ABILITIES = Object.keys(LABELS);
const tickOf = (page, ability, others) => `${page}.${ability}${others ? '@others' : ''}`;

function make(tag, attributes = {}, ...children) {
    const element = document.createElement(tag);
    Object.entries(attributes).forEach(([name, value]) => {
        if (value === false || value === null || value === undefined) return;
        if (name.startsWith('on')) element.addEventListener(name.slice(2), value);
        else if (name in element && typeof value === 'boolean') element[name] = value;
        else element.setAttribute(name, value);
    });
    element.append(...children.filter((child) => child !== null && child !== undefined));
    return element;
}

function initPermissions(page) {
    const { pages, roles, people } = JSON.parse(page.dataset.state);
    const form = page.querySelector('[data-pm-save]');
    const card = page.querySelector('[data-pm-card]');
    const picks = page.querySelector('[data-pm-picks]');
    const dialog = page.querySelector('#pm-dialog');
    const read = (data) => ({
        roles: data.roles.map((role) => ({ ...role, ticks: new Set(role.ticks) })),
        people: data.people.map((person) => ({ ...person, changes: { ...person.changes }, reach: [...person.reach] })),
    });
    const write = (data) => JSON.stringify({
        roles: data.roles.map((role) => ({ ...role, ticks: [...role.ticks].sort() })),
        people: data.people.map((person) => ({ ...person, changes: Object.fromEntries(Object.entries(person.changes).sort(([a], [b]) => a.localeCompare(b))), reach: [...person.reach].sort((a, b) => a - b) })),
    });
    const saved = write(read({ roles, people }));
    // Back after the server refused it: the changes are still there
    let state = read(page.dataset.draft ? JSON.parse(page.dataset.draft) : { roles, people });
    let mode = location.hash === '#people' ? 'people' : 'roles';
    const picked = { roles: (state.roles.find((role) => !role.isAdmin) || state.roles[0]).key, people: (state.people.find((person) => !person.isMe) || state.people[0]).id };
    let isSending = false;

    const role = (key) => state.roles.find((item) => item.key === String(key));
    const current = () => (mode === 'roles' ? role(picked.roles) : state.people.find((person) => person.id === picked.people));
    const roleOf = (person) => role(person.role);
    const isOn = (tick) => {
        if (mode === 'roles') return current().ticks.has(tick);
        return current().changes[tick] ?? roleOf(current()).ticks.has(tick);
    };
    const set = (tick, on) => {
        const item = current();
        if (mode === 'roles') {
            if (on) item.ticks.add(tick);
            else item.ticks.delete(tick);
        } else if (roleOf(item).ticks.has(tick) === on) {
            delete item.changes[tick];
        } else {
            item.changes[tick] = on;
        }
    };
    const isChanged = () => write(state) !== saved;

    // ---------- the table ----------

    const toggle = (entry, ability, others, on) => {
        const { key, abilities } = entry;
        if (ability === 'all') abilities.forEach((name) => set(tickOf(key, name, others), on));
        else {
            set(tickOf(key, ability, others), on);
            if (on && abilities.includes('view')) set(tickOf(key, 'view', others), true);
            else if (ability === 'view') abilities.forEach((name) => set(tickOf(key, name, others), false));
        }
        paint();
        card.querySelector(`[data-box="${key}|${ability}|${others ? 1 : 0}"]`)?.focus({ preventScroll: true });
    };

    const boxes = (entry, others, locked) => {
        const who = others ? "Other people's records" : 'Own records';
        const set = make('div', { class: 'pm-set', role: 'group', 'aria-label': `${entry.name}, ${who}` }, make('span', { class: 'pm-who' }, who));
        [...ABILITIES, 'all'].forEach((ability) => {
            const isAll = ability === 'all';
            if (others && !entry.others) { set.append(make('span', { class: 'pm-box is-none' })); return; }
            if (!isAll && !entry.abilities.includes(ability)) { set.append(make('span', { class: 'pm-box is-none' })); return; }
            const ticks = isAll ? entry.abilities.map((name) => tickOf(entry.key, name, others)) : [tickOf(entry.key, ability, others)];
            const count = ticks.filter(isOn).length;
            const own = mode === 'people' && !isAll && ticks[0] in current().changes;
            const input = make('input', {
                type: 'checkbox', 'data-box': `${entry.key}|${ability}|${others ? 1 : 0}`, checked: count === ticks.length, disabled: locked,
                'aria-label': `${entry.name}, ${who}: ${isAll ? 'All' : LABELS[ability]}${own ? ', changed for this person' : ''}`,
                onchange: (event) => toggle(entry, ability, others, event.target.checked),
            });
            input.indeterminate = isAll && count > 0 && count < ticks.length;
            set.append(make('label', { class: `pm-box${own ? ' is-own' : ''}${isAll ? ' is-all' : ''}` }, input, make('span', {}, isAll ? 'All' : LABELS[ability])));
        });
        return set;
    };

    const table = (locked) => {
        const head = (who) => make('div', { class: 'pm-set' }, make('b', {}, who), ...[...Object.values(LABELS), 'All'].map((label) => make('span', {}, label)));
        const list = make('div', { class: 'pm-table' }, make('div', { class: 'pm-row pm-head', 'aria-hidden': 'true' }, make('span', {}, 'Page'), head('Own records'), head("Other people's records")));
        let group = null;
        pages.forEach((entry) => {
            if (entry.group !== group) {
                group = entry.group;
                list.append(make('h3', { class: 'pm-group' }, group));
            }
            list.append(make('div', { class: `pm-row${entry.others ? '' : ' is-own-only'}` }, make('b', { class: 'pm-name' }, entry.name), boxes(entry, false, locked), boxes(entry, true, locked)));
        });
        return list;
    };

    // ---------- one role, one person ----------

    const button = (label, onclick, extra = {}) => make('button', { type: 'button', class: 'bulk-btn', onclick, ...extra }, label);
    const peopleWith = (key) => state.people.filter((person) => person.role === key);

    const roleHead = (item) => {
        const names = peopleWith(item.key).map((person) => person.name);
        const others = state.roles.filter((other) => other !== item && !other.isAdmin);
        return make('div', { class: 'pm-top' },
            make('div', { class: 'pm-title' }, make('h2', {}, item.name), make('p', {}, item.isAdmin ? 'Can do everything, so its ticks are locked.' : names.length ? `${names.join(', ')} ${names.length === 1 ? 'has' : 'have'} this role.` : 'Nobody has this role.')),
            item.isAdmin ? null : make('div', { class: 'pm-actions' },
                button('Rename', () => ask('rename')),
                others.length ? button('Copy ticks from…', () => ask('copy')) : null,
                item.isReady ? null : button('Delete', () => (names.length ? ask('used') : ask('delete')), { class: 'bulk-btn is-danger' })));
    };

    const reachBox = (person) => {
        const others = state.people.filter((other) => other !== person);
        if (!others.length) return null;
        const choice = (label, everyone) => make('label', {}, make('input', { type: 'radio', name: 'pm-reach', checked: person.everyone === everyone, onchange: () => { person.everyone = everyone; paint(); } }), label);
        const box = make('fieldset', { class: 'pm-reach' }, make('legend', {}, 'Other people they can reach'), make('div', {}, choice('Everyone', true), choice('Chosen people', false)));
        if (!person.everyone) {
            box.append(make('div', {}, ...others.map((other) => make('label', {}, make('input', {
                type: 'checkbox', checked: person.reach.includes(other.id),
                onchange: (event) => { person.reach = event.target.checked ? [...person.reach, other.id] : person.reach.filter((id) => id !== other.id); paint(); },
            }), other.name))));
        }
        box.append(make('p', {}, "Which of their records is set by the ticks under Other people's records."));
        return box;
    };

    const personHead = (person) => {
        const select = make('select', { 'data-native': '', class: 'bulk-field', 'aria-label': `Role of ${person.name}`, onchange: (event) => { person.role = event.target.value; person.changes = {}; paint(); } },
            ...state.roles.map((item) => make('option', { value: item.key, selected: item.key === person.role }, item.name)));
        const count = Object.keys(person.changes).length;
        const isAdmin = roleOf(person).isAdmin;
        return make('div', {},
            make('div', { class: 'pm-top' },
                make('div', { class: 'pm-title' }, make('h2', {}, person.name), make('p', {}, isAdmin ? 'Admin can do everything, with everyone\'s records.' : count ? `${count} ${count === 1 ? 'box is' : 'boxes are'} different from the role, marked in yellow.` : 'The same ticks as the role. Change any box for this person only.')),
                make('div', { class: 'pm-actions' }, make('label', { class: 'pm-role' }, make('span', {}, 'Role'), select), count && !isAdmin ? button('Reset to role', () => { person.changes = {}; paint(); }) : null)),
            isAdmin ? null : reachBox(person));
    };

    function paint() {
        page.querySelectorAll('[data-pm-mode]').forEach((tab) => {
            tab.classList.toggle('is-on', tab.dataset.pmMode === mode);
            tab.setAttribute('aria-pressed', tab.dataset.pmMode === mode);
        });
        const items = mode === 'roles' ? state.roles.map((item) => [item.key, item.name]) : state.people.map((person) => [person.id, person.isMe ? `${person.name} (me)` : person.name]);
        picks.replaceChildren(...items.map(([key, name]) => make('button', { type: 'button', class: 'pm-pick', 'aria-pressed': String(key === picked[mode]), onclick: () => { picked[mode] = key; paint(); } }, name)),
            ...(mode === 'roles' ? [make('button', { type: 'button', class: 'pm-pick is-add', onclick: () => ask('add') }, '+ Add role')] : []));
        const item = current();
        const locked = mode === 'roles' ? item.isAdmin : roleOf(item).isAdmin;
        card.replaceChildren(mode === 'roles' ? roleHead(item) : personHead(item), table(locked));
        const changed = isChanged();
        form.querySelector('[data-pm-status]').textContent = changed ? 'Changes are not saved yet.' : 'Everything is saved.';
        form.querySelectorAll('button').forEach((control) => { control.disabled = !changed; });
    }

    // ---------- add, rename, copy, delete ----------

    let onOk = null;
    const nameField = dialog.querySelector('[data-pm-name] input');
    const fromField = dialog.querySelector('[data-pm-from] select');
    const error = dialog.querySelector('[data-pm-error]');

    function ask(what) {
        const item = mode === 'roles' ? current() : null;
        const needsName = what === 'add' || what === 'rename';
        const needsFrom = what === 'add' || what === 'copy';
        const texts = {
            add: ['Add role', 'It starts with the ticks of the role you pick. Change any tick after that.', 'Add role'],
            rename: [`Rename ${item?.name}`, '', 'Rename'],
            copy: [`Copy ticks into ${item?.name}`, `The ticks of ${item?.name} are replaced. The role you copy from stays as it is.`, 'Copy ticks'],
            delete: [`Delete ${item?.name}?`, 'Nobody has this role.', 'Delete role'],
            used: [`${item?.name} cannot be deleted`, `${item ? peopleWith(item.key).map((person) => person.name).join(', ') : ''} still ${item && peopleWith(item.key).length === 1 ? 'has' : 'have'} it. Give them another role first, under By person.`, 'OK'],
        }[what];
        dialog.querySelector('h2').textContent = texts[0];
        dialog.querySelector('[data-pm-text]').textContent = texts[1];
        dialog.querySelector('[data-pm-ok]').textContent = texts[2];
        dialog.querySelector('[data-pm-name]').hidden = !needsName;
        dialog.querySelector('[data-pm-from]').hidden = !needsFrom;
        nameField.value = what === 'rename' ? item.name : '';
        fromField.replaceChildren(...state.roles.filter((other) => what === 'add' ? !other.isAdmin : other !== item && !other.isAdmin).map((other) => make('option', { value: other.key }, other.name)));
        error.hidden = true;
        onOk = () => {
            const name = nameField.value.trim();
            if (needsName) {
                const taken = state.roles.some((other) => (what === 'add' || other !== item) && other.name.toLowerCase() === name.toLowerCase());
                if (!name || taken) {
                    error.textContent = name ? 'There is already a role with this name.' : 'Enter the role name.';
                    error.hidden = false;
                    nameField.focus();
                    return false;
                }
            }
            if (what === 'add') {
                const key = `new-${Date.now()}`;
                state.roles.push({ key, name, isAdmin: false, isReady: false, ticks: new Set(role(fromField.value).ticks) });
                picked.roles = key;
            } else if (what === 'rename') item.name = name;
            else if (what === 'copy') item.ticks = new Set(role(fromField.value).ticks);
            else if (what === 'delete') {
                state.roles = state.roles.filter((other) => other !== item);
                picked.roles = state.roles[0].key;
            }
            paint();
            return true;
        };
        dialog.showModal();
        if (needsName) nameField.select();
    }
    dialog.querySelector('form').addEventListener('submit', (event) => {
        event.preventDefault();
        if (onOk()) dialog.close();
    });
    dialog.addEventListener('click', (event) => { if (event.target === dialog || event.target.closest('[data-pm-close]')) dialog.close(); });

    // ---------- save, cancel, leave ----------

    page.querySelectorAll('[data-pm-mode]').forEach((tab) => tab.addEventListener('click', () => { mode = tab.dataset.pmMode; paint(); }));
    form.querySelector('[data-pm-cancel]').addEventListener('click', () => {
        state = read(JSON.parse(saved));
        if (!role(picked.roles)) picked.roles = state.roles[0].key;
        paint();
    });
    form.addEventListener('submit', () => {
        isSending = true;
        form.elements.state.value = write(state);
    });
    window.addEventListener('beforeunload', (event) => { if (!isSending && isChanged()) event.preventDefault(); });
    paint();
}

document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-permissions]').forEach(initPermissions));
