// "Make a PDF" (resources/views/reports/make.blade.php): a Period fills in its dates, and the amounts follow every choice.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-report-form]');
    if (!form) return;
    const { period, from_date: from, to_date: to } = form.elements;
    const ranges = JSON.parse(form.dataset.ranges);
    const dates = [from, to];
    const parts = [...form.querySelectorAll('[name="put[]"]')];
    const open = form.querySelector('[type="submit"]');
    let loading = null;
    let timer = null;

    const count = () => {
        const ticked = parts.filter((part) => part.checked).length;
        open.disabled = ticked === 0;
        form.querySelector('[data-report-count]').textContent = ticked === 0 ? 'Tick at least one' : `${ticked} ${ticked === 1 ? 'report' : 'reports'} in one PDF`;
    };
    // The address keeps every choice, so Back and reloading show the same page
    const address = () => {
        const chosen = new URLSearchParams(new FormData(form));
        if (period.value !== 'custom') dates.forEach((date) => chosen.delete(date.name));
        // Says that nothing is ticked, or it would look like a first visit
        if (!chosen.has('put[]') && !chosen.has('show[]')) chosen.set('put[]', '');
        return `${location.pathname}?${chosen}`;
    };
    const refresh = async () => {
        const url = address();
        history.replaceState(history.state, '', url);
        loading?.abort();
        loading = new AbortController();
        form.setAttribute('aria-busy', 'true');
        try {
            const answer = await fetch(url, { signal: loading.signal });
            if (!answer.ok) throw new Error(answer.status);
            const fresh = new DOMParser().parseFromString(await answer.text(), 'text/html');
            form.querySelectorAll('[data-live]').forEach((old) => old.replaceWith(fresh.querySelector(`[data-live="${old.dataset.live}"]`)));
            form.removeAttribute('aria-busy');
        } catch (error) {
            if (error.name !== 'AbortError') location.assign(url);
        }
    };

    period.addEventListener('change', () => {
        if (period.value === 'custom') {
            from.focus();
            return;
        }
        [from.value, to.value] = ranges[period.value] ?? ['', ''];
    });
    dates.forEach((date) => date.addEventListener('input', () => { period.value = 'custom'; }));
    form.addEventListener('change', () => {
        count();
        clearTimeout(timer);
        timer = setTimeout(refresh, 250);
    });
    count();
});
