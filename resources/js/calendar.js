// Calendar: each kind can be switched off; the browser remembers it.
document.addEventListener('DOMContentLoaded', () => {
    const page = document.querySelector('[data-calendar]');
    if (!page) return;
    const KEY = 'calendar-off';
    const boxes = [...page.querySelectorAll('[data-cal-kind]')];
    const none = page.querySelector('[data-cal-none]');

    const paint = () => {
        boxes.forEach((box) => page.classList.toggle(`no-${box.dataset.calKind}`, !box.checked));
        none.hidden = [...page.querySelectorAll('.cal-group')].some((group) => group.getClientRects().length > 0);
    };
    let off = [];
    try { off = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch { /* private mode */ }
    boxes.forEach((box) => { box.checked = !off.includes(box.dataset.calKind); });
    page.addEventListener('change', (event) => {
        if (!event.target.matches('[data-cal-kind]')) return;
        try { localStorage.setItem(KEY, JSON.stringify(boxes.filter((box) => !box.checked).map((box) => box.dataset.calKind))); } catch { /* private mode */ }
        paint();
    });
    paint();
});
