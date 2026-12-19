// The status of a task is changed in its list: Not done and Done save at once, Postponed asks for the new date.
const save = (select) => {
    if (select.value !== 'postponed') {
        select.form.requestSubmit();
        return;
    }
    // It says Postponed once the new date is saved
    select.value = select.dataset.todoStatus;
    select.form.querySelector('[data-rec-open]').click();
};

document.addEventListener('change', (event) => {
    if (event.target.matches?.('select[data-todo-status]')) save(event.target);
});
// Changed before this script was ready: not lost
window.addEventListener('load', () => {
    const changed = [...document.querySelectorAll('select[data-todo-status]')].find((select) => select.value !== select.dataset.todoStatus);
    if (changed) save(changed);
});
