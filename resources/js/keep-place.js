// A page that opens itself again (Search, a tab, Save, Delete, the month arrows) stays where it was instead of
// going back to the top. The menu, the page numbers and the Add forms (.xf) start at the top as before.
// This runs before the first picture of the new page: the layout waits with showing it (see app-layout).
const KEY = 'keep-place';
let isSamePlace = false;

const read = () => {
    try {
        const saved = JSON.parse(sessionStorage.getItem(KEY));
        sessionStorage.removeItem(KEY);
        return saved;
    } catch {
        return null;
    }
};

document.addEventListener('DOMContentLoaded', () => {
    const saved = read();
    // Back, Forward and Reload are kept by the browser itself
    if (saved?.path === location.pathname && performance.getEntriesByType('navigation')[0]?.type === 'navigate') {
        window.scrollTo({ top: saved.top, behavior: 'instant' });
    }
});

const fromForm = (event) => {
    const form = event.target.closest?.('form');
    if (form) isSamePlace = !form.classList.contains('xf');
};
document.addEventListener('submit', fromForm, true);
// Lists that send their form as soon as something is picked
document.addEventListener('change', fromForm, true);
document.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');
    if (link) isSamePlace = !link.hash && !!link.closest('main') && !link.closest('[data-pages]');
}, true);

window.addEventListener('pagehide', () => {
    if (!isSamePlace) return;
    try { sessionStorage.setItem(KEY, JSON.stringify({ path: location.pathname, top: window.scrollY })); } catch { /* private window */ }
});
window.addEventListener('pageshow', () => { isSamePlace = false; });
