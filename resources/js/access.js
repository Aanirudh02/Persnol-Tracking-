// Hides links, buttons and forms the signed-in person may not use. The server checks every request again
// (app/Http/Middleware/CheckAccess.php); the list comes from AccessService::linkRules(), in route order.
const listElement = document.getElementById('access-rules');

if (listElement) {
    const rules = JSON.parse(listElement.textContent).map(([method, pattern, allowed]) => [method, new RegExp(pattern), allowed === 1]);

    const isDenied = (address, method) => {
        if (!address || address.startsWith('#')) return false;
        let url;
        try { url = new URL(address, location.href); } catch { return false; }
        if (url.origin !== location.origin) return false;
        const path = decodeURIComponent(url.pathname).replace(/(.)\/$/, '$1');
        const rule = rules.find(([ruleMethod, pattern]) => ruleMethod === method && pattern.test(path));
        return !!rule && !rule[2];
    };
    const methodOf = (form) => (form.querySelector('input[name="_method"]')?.value || form.getAttribute('method') || 'GET').toUpperCase().replace('PATCH', 'PUT');
    const hide = (element) => element.setAttribute('data-no-access', '');

    const hideForm = (form) => {
        hide(form);
        // Its window cannot be opened either
        const box = form.closest('dialog[id], .fixed[id]');
        const ids = [form.id, box && box.querySelectorAll('form').length === 1 ? box.id : ''].filter(Boolean);
        ids.forEach((id) => {
            document.querySelectorAll(`[form="${CSS.escape(id)}"], [onclick*="'${CSS.escape(id)}'"], [data-open="${CSS.escape(id)}"]`).forEach((opener) => { if (!form.contains(opener) && !box?.contains(opener)) hide(opener); });
        });
        const tab = form.id.startsWith('qtab-') && document.getElementById(`qtab-btn-${form.id.slice(5)}`);
        if (tab) {
            hide(tab);
            document.querySelectorAll(`[onclick*="switchQuickTab('${form.id.slice(5)}')"]`).forEach(hide);
        }
    };

    const check = (root) => {
        const all = (selector) => [...(root.matches?.(selector) ? [root] : []), ...root.querySelectorAll(selector)];
        all('a[href]').forEach((link) => { if (isDenied(link.getAttribute('href'), 'GET')) hide(link); });
        all('form[action]').forEach((form) => { if (isDenied(form.getAttribute('action'), methodOf(form))) hideForm(form); });
        all('[formaction]').forEach((button) => { if (button.form && isDenied(button.getAttribute('formaction'), methodOf(button.form))) hide(button); });
        all('[data-rec-open][data-action]').forEach((button) => { if (isDenied(button.dataset.action, 'POST')) hide(button); });
        all('[data-bulk-action]').forEach((button) => {
            const base = location.pathname.replace(/\/$/, '');
            // Deleting many at once needs the Delete tick, like deleting one
            if (isDenied(button.dataset.bulkAction === 'delete' ? `${base}/1` : `${base}/bulk`, button.dataset.bulkAction === 'delete' ? 'DELETE' : 'POST')) hide(button);
        });
        // A row menu with nothing left in it
        all('[data-ra]').forEach((menu) => { if (!menu.querySelector('[data-ra-menu] .ra-item:not([data-no-access])') || [...menu.querySelectorAll('.ra-item')].every((item) => item.closest('[data-no-access]'))) hide(menu); });
    };

    document.addEventListener('DOMContentLoaded', () => {
        check(document.body);
        const firstTab = document.querySelector('.qtab-btn:not([data-no-access])');
        if (!firstTab) document.querySelectorAll('[onclick*="openQuickAdd()"]').forEach(hide);
        else if (document.getElementById('qtab-btn-expense')?.hasAttribute('data-no-access')) window.switchQuickTab?.(firstTab.id.replace('qtab-btn-', ''));
        new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => { if (node.nodeType === 1) check(node); }))).observe(document.body, { childList: true, subtree: true });
    });
}

// Scripts also say whose records the page shows
const recordsOf = document.querySelector('meta[name="records-of"]')?.content;
if (recordsOf) {
    const send = window.fetch.bind(window);
    window.fetch = (input, options = {}) => {
        const url = new URL(input instanceof Request ? input.url : input, location.href);
        if (url.origin !== location.origin) return send(input, options);
        const headers = new Headers(options.headers || (input instanceof Request ? input.headers : undefined));
        headers.set('X-Person', recordsOf);
        return send(input, { ...options, headers });
    };
}
