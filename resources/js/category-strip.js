// Every line of tabs (.scroll-tabs, [data-tabs]): the chosen tab is in view on opening.
// The line of category tabs above the expense lists also has arrows that slide it.
const showChosenTab = (line) => {
    const chosen = line.querySelector('.is-on, [aria-current], [aria-selected="true"], [aria-pressed="true"]');
    if (chosen && line.scrollWidth > line.clientWidth) {
        line.scrollLeft += chosen.getBoundingClientRect().left - line.getBoundingClientRect().left - (line.clientWidth - chosen.offsetWidth) / 2;
    }
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.scroll-tabs, [data-tabs]').forEach(showChosenTab);
    document.querySelectorAll('[data-strip]').forEach((strip) => {
        const line = strip.querySelector('.scroll-tabs');
        const arrows = [...strip.querySelectorAll('[data-slide]')];
        const paint = () => {
            // Measured as if there were no arrows, so showing them cannot hide them again
            const isLong = line.scrollWidth > strip.clientWidth + 1;
            arrows.forEach((arrow) => {
                arrow.hidden = !isLong;
                const atEnd = arrow.dataset.slide === '-1' ? line.scrollLeft <= 1 : line.scrollLeft >= line.scrollWidth - line.clientWidth - 1;
                arrow.disabled = atEnd;
            });
        };
        paint();
        showChosenTab(line);
        arrows.forEach((arrow) => arrow.addEventListener('click', () => line.scrollBy({ left: arrow.dataset.slide * line.clientWidth * 0.8, behavior: 'smooth' })));
        line.addEventListener('scroll', paint, { passive: true });
        new ResizeObserver(paint).observe(strip);
        paint();
    });
});
