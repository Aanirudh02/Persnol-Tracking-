// One "Actions" button per row (x-row-actions): a menu beside the button on a computer, a sheet from
// the bottom on a phone. Keyboard: Enter / ↓ open it, ↑ ↓ Home End move, Esc closes and goes back to the button.
// Also here: list lines that open in place ([data-ledger-row]) and forms that open under a line ([data-panel-open]).
(function () {
    const phone = window.matchMedia('(max-width: 639px)');
    let current = null;

    const itemsOf = (menu) => [...menu.querySelectorAll('[role="menuitem"]')].filter((item) => item.getClientRects().length > 0);

    const place = ({ button, menu }) => {
        menu.style.cssText = '';
        if (phone.matches) return;
        // Measured from the left edge: near the right edge it would be squeezed and grow after it is placed
        menu.style.left = '8px';
        const box = button.getBoundingClientRect();
        const width = menu.offsetWidth;
        const height = menu.offsetHeight;
        const below = window.innerHeight - box.bottom - 12;
        const top = height <= below || below >= box.top ? box.bottom + 6 : box.top - height - 6;
        menu.style.top = `${Math.max(8, top)}px`;
        menu.style.left = `${Math.min(Math.max(8, box.right - width), window.innerWidth - width - 8)}px`;
        menu.style.maxHeight = `${window.innerHeight - Math.max(8, top) - 8}px`;
    };

    const close = (refocus = false) => {
        if (!current) return;
        const { button, menu, backdrop } = current;
        current = null;
        menu.hidden = true;
        backdrop.remove();
        button.setAttribute('aria-expanded', 'false');
        document.documentElement.classList.remove('ra-open');
        if (refocus) button.focus();
    };

    const open = (button, focusLast = false) => {
        close();
        const menu = button.closest('[data-ra]')?.querySelector('[data-ra-menu]');
        if (!menu) return;
        const backdrop = document.createElement('div');
        backdrop.className = 'ra-backdrop';
        backdrop.addEventListener('click', () => close(true));
        menu.before(backdrop);
        menu.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        if (phone.matches) document.documentElement.classList.add('ra-open');
        current = { button, menu, backdrop };
        place(current);
        const items = itemsOf(menu);
        (focusLast ? items.at(-1) : items[0])?.focus({ preventScroll: true });
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ra-btn]');
        if (button) {
            event.preventDefault();
            current?.button === button ? close(true) : open(button);
            return;
        }
        if (current && event.target.closest('[role="menuitem"], [data-ra-close]')) {
            // The item's own click (link, form, onclick) runs first
            setTimeout(() => close(), 0);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (!current) {
            const button = event.target.closest?.('[data-ra-btn]');
            if (button && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
                event.preventDefault();
                open(button, event.key === 'ArrowUp');
            }
            return;
        }
        const items = itemsOf(current.menu);
        const at = items.indexOf(document.activeElement);
        const go = (index) => {
            event.preventDefault();
            items[(index + items.length) % items.length]?.focus();
        };
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close(true);
        } else if (event.key === 'ArrowDown') go(at + 1);
        else if (event.key === 'ArrowUp') go(at <= 0 ? items.length - 1 : at - 1);
        else if (event.key === 'Home') go(0);
        else if (event.key === 'End') go(items.length - 1);
        else if (event.key === 'Tab') close();
    }, true);

    // On a phone the menu is a sheet at the bottom: the address bar changes the page height and must not close it
    let wasPhone = phone.matches;
    window.addEventListener('resize', () => {
        if (!phone.matches || !wasPhone) close();
        wasPhone = phone.matches;
    });
    window.addEventListener('scroll', (event) => {
        if (current && !phone.matches && !current.menu.contains(event.target)) close();
    }, true);

    /* ---------- lines that open in place ---------- */
    const storeKey = `ledger-open:${window.location.pathname}`;
    const remembered = () => {
        try { return JSON.parse(sessionStorage.getItem(storeKey) || '[]'); } catch { return []; }
    };
    const remember = (id, isOpen) => {
        const ids = remembered().filter((other) => other !== id);
        if (isOpen) ids.push(id);
        try { sessionStorage.setItem(storeKey, JSON.stringify(ids)); } catch { /* private window */ }
    };
    const setRow = (row, isOpen) => {
        const body = row.querySelector('[data-ledger-body]');
        const toggle = row.querySelector('[data-ledger-toggle]');
        if (!body || !toggle) return;
        body.hidden = !isOpen;
        toggle.setAttribute('aria-expanded', String(isOpen));
        row.classList.toggle('is-open', isOpen);
    };

    document.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-ledger-toggle]');
        if (!toggle) return;
        const row = toggle.closest('[data-ledger-row]');
        const isOpen = toggle.getAttribute('aria-expanded') !== 'true';
        setRow(row, isOpen);
        remember(row.id, isOpen);
    });

    const openRemembered = () => {
        document.querySelectorAll('[data-settle-form]').forEach(showSettleTotal);
        // A saved change comes back to the same page: keep the same lines open
        remembered().forEach((id) => {
            const row = document.getElementById(id);
            if (row) setRow(row, true);
        });
        const target = window.location.hash.startsWith('#entry-') ? document.getElementById(window.location.hash.slice(1)) : null;
        if (target?.matches('[data-ledger-row]')) {
            setRow(target, true);
            target.scrollIntoView({ block: 'center' });
        }
    };

    /* ---------- forms under a line: one open at a time ---------- */
    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-panel-open]');
        if (!opener) return;
        const panel = document.getElementById(opener.dataset.panelOpen);
        if (!panel) return;
        const willOpen = panel.classList.contains('hidden');
        panel.closest('[data-panels]')?.querySelectorAll('[data-panel]').forEach((other) => other.classList.add('hidden'));
        panel.classList.toggle('hidden', !willOpen);
        if (willOpen) {
            setTimeout(() => {
                panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                panel.querySelector('input:not([type="hidden"]):not([readonly]), select, button')?.focus({ preventScroll: true });
            }, 10);
        }
    });

    /* ---------- "Add payment": say how much is extra before saving ---------- */
    document.addEventListener('input', (event) => {
        const field = event.target.closest?.('[data-owed-left]');
        const note = field?.form?.querySelector('[data-extra-note]');
        if (!note) return;
        const extra = Math.round((Number(field.value || 0) - Number(field.dataset.owedLeft)) * 100) / 100;
        note.classList.toggle('hidden', !(extra > 0));
        note.textContent = extra > 0 ? note.dataset.extraText.replace(':extra', `₹${extra.toLocaleString('en-IN')}`) : '';
    });

    /* ---------- Settle with a person: who pays whom in total ---------- */
    const showSettleTotal = (form) => {
        const line = form.querySelector('[data-settle-total]');
        const total = [...form.querySelectorAll('[data-settle-sign]')].reduce((sum, input) => sum + Number(input.value || 0) * Number(input.dataset.settleSign), 0);
        const amount = `₹${Math.abs(Math.round(total * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2 })}`;
        line.textContent = Math.abs(total) < 0.005 ? 'It evens out: no money changes hands.' : (total > 0 ? `${line.dataset.name} pays me ${amount}` : `I pay ${line.dataset.name} ${amount}`);
    };
    document.addEventListener('input', (event) => {
        const form = event.target.closest?.('[data-settle-form]');
        if (form) showSettleTotal(form);
    });

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', openRemembered) : openRemembered();
})();
