// The standard filter box (x-filter-box): picking a Period searches at once, typing dates makes it Custom.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-filter-box]').forEach((box) => {
        const { period, from_date: from, to_date: to } = box.elements;
        const dates = [from, to];

        period.addEventListener('change', () => {
            if (period.value !== 'custom') {
                box.requestSubmit();
                return;
            }
            from.focus();
        });
        dates.forEach((date) => date.addEventListener('input', () => { period.value = 'custom'; }));

        // Only what was chosen goes into the address; a period knows its own dates
        box.addEventListener('submit', () => {
            [...box.elements].forEach((field) => {
                const isOwnDate = dates.includes(field) && period.value !== 'custom';
                if (field.name && (field.value === '' || isOwnDate || (field === period && field.value === 'all'))) field.disabled = true;
            });
            // Back in the browser shows the same page again
            setTimeout(() => [...box.elements].forEach((field) => { field.disabled = false; }));
        });
    });
});
