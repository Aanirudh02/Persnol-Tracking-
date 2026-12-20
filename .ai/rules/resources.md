---
paths:
  - 'resources/**'
---

# Resources

## Stale public/hot makes every page unstyled
A Vite dev server that crashes or is killed leaves public/hot behind (git-ignored). Laravel would then load all CSS/JS from that dead address: every page unstyled (giant SVG icons) while page tests still pass. `AppServiceProvider::ignoreStaleViteHotFile()` handles it: outside production, if nothing listens at the hot address, pages use public/build. Keep that guard. Without the dev server, CSS/JS changes show only after `npm run build`. tests/Feature/FrontendAssetsTest.php covers this; run it after frontend changes.

## Searchable dropdowns always open below; never flip
The shared searchable list (resources/js/app.js) must always open BELOW its field and stay there while typing filters it. On opening it scrolls the page (or the scrolling box around the field) to make room, and only if that is not enough it shortens the list. Never re-decide above/below on input: a list that jumps from above to below was reported as a UI inconsistency. Covered by tests/Browser/expense_forms_test.py.

## Body must not be a scroll container (sticky breaks)
.app-body uses overflow-x: clip and overflow-y: visible. overflow hidden/auto on <body> (CSS or the overflow-x-hidden class) turns it into a scroll container and position: sticky stops working everywhere (the form save bar fell under the phone bottom nav). The page scrolls on <html>. Also: custom CSS with display (e.g. .xf-substrip { display:flex }) beats Tailwind's layered .hidden, so add a .x.hidden { display:none } rule when toggling hidden.

## Expense form spacing is the user's chosen option B; don't compress it
The .xf form (expense, personal expense) was rejected as "too compact, ugly" at 12px section padding / 40px fields. The user picked "same rows, more space": sections 22px 26px (phone 20px 18px), labels 13px + 8px gap, inputs/chips/rows 46px, grid gaps 18px 20px, save bar 16px 26px. Keep the payment chips on one line on desktop (.xf-cp 1fr / 1.6fr) and the three phone save buttons on one line (flex: 1 1 auto, nowrap). Don't shrink spacing in future polish passes.

## Time fields on Add forms use data-now (live current time)
Give every Add-form <input type="time"> an empty value plus data-now (not a server now()). resources/js/app.js window.trackNowTime fills the browser's current time, follows the clock until the user edits it, and sets the exact time on submit. Edit forms never use data-now (they keep the saved time). Scripts that fill a form (expense-form.js reset) call window.trackNowTime(input) instead of setting the time themselves.

## Every form uses the shared field-by-field validation
resources/js/app.js window.formErrors validates every <form> on submit: HTML rules (required, min, max, maxlength, type) plus the form's own form.feCheck() list of { field | control, message, label? }. Each error goes under its own field (red outline, .fe-msg), a short summary sits by Save (.xf-msg or [data-fe-summary]), the first bad field is focused, and messages clear once fixed. Server errors come back through <x-field-errors /> (in both layouts) onto the form that was sent; a field that is a hidden input or a chip strip gets data-fe-for="field.key" on its visible control. New forms must use this: put rules in HTML attributes or form.feCheck (never alert/toast/own message box), and give the server the same rules with field-keyed errors (withErrors(['field' => ...]), not with('error')). Opt out only with data-no-fe. Covered by tests/Browser/field_validation_test.py and tests/Feature/FieldValidationTest.php.

## Page size follows the width: change the base font, never CSS zoom
resources/css/app.css sets the base font by page width: 17px below 1024px and in print, 14px from 1024px, 15px from 1440px, 16px from 1920px. The user's laptop gives pages only about 1371x600 CSS px at 100% zoom. Size new things in rem, let .app-content set the list width (no max-w-7xl in pages), and keep --container-3xl at 816px or the payment chips on the expense forms wrap. Never use CSS zoom: menus and dropdowns would open in the wrong place. Run tests/Browser/screen_sizes_test.py after layout changes.

## Never close a dropdown or menu because the page changed size
On a phone the keyboard and the address bar fire window resize. Closing the list on resize made it open and vanish (reported as flicker). In resources/js/app.js the list is re-placed instead, is position: absolute on the page (fixed only inside dialogs and sticky/fixed boxes) so it scrolls with its field, and does not focus its search box on touch, so the keyboard comes up only when that box is tapped. Never use scrollIntoView inside the list: it moves the page too. Run tests/Browser/phone_dropdown_test.py after any change to dropdowns or menus.

## Expense lists stay a table on phones
The user tried stacked cards and asked for the table back: table.xr (Expenses, Personal expenses, entries of a group) keeps its columns on a phone and scrolls sideways in its own box, with Actions as the last column. Do not turn it into cards again. Show a category in a list with x-category-badge (main with its color, subcategory on its own line), never as one wrapped "Main → Sub" pill.

## Income has a source, not a category
The user wants only the source: no income category in forms, lists or Settings (except to unarchive an old one, whose income is left out of totals). Saving an old income keeps its category_id. The Source tabs, and the sources list in Settings → Income, are made from the entries themselves (plus income_source options).

## Standard list: one table on every screen, never cards
The user found stacked cards on phones clumsy and wants every list to look like Expenses and Personal expenses. A list of records is a real table on every screen size; where it does not fit it scrolls sideways in its own box, the page never does.
- Lists of expenses (Expenses, Personal expenses, Approximation): table.xr inside div.overflow-x-auto, same column order: Date, Description, Category, Amount, Method, Paid by, Actions.
- Recurring, Family money, Coming up and other summaries: table.rc inside div.rc-scroll (keep its position: relative, or sr-only text widens the page). Below 1366px its columns take their natural width.
- Name or date first, amounts right-aligned in .rc, Actions always last with x-row-actions. Extra facts go in a <small> under the value, not in another column. Categories use x-category-badge or a <small>.
- Kinds of records are tabs above the list (nav.scroll-tabs with .ct-tab). No separate phone markup (no lg:hidden list beside a table). Only questions to the user (.rc-ask) are not tables.
Run tests/Browser/phone_pages_test.py and screen_sizes_test.py after a change.

## Expense category tabs are one line that slides
User decision 2026-12-19: x-category-tabs (Expenses, Personal expenses) never wraps into rows, on a computer too. It slides sideways with arrow buttons (resources/js/category-strip.js), and the chosen tab is in view on opening. A list beside the table was tried and turned down: do not add it, nor a setting for it. Covered by tests/Browser/bulk_actions_test.py.

## Filter a list with the standard filter box (x-filter-box)
User decision 2026-12-19: To-do, Income, Expenses and Personal expenses filter with x-filter-box + App\Support\DateFilter: the page's own filters, Period (All time, Today, This month, Last month, This year, Custom, plus the page's own like Late), Start date, End date; below them the search box, Reset, Search. Picking a Period searches at once (resources/js/filter-box.js), typing a date makes it Custom, and the open tab goes in `keep`. A new list uses the same box; do not build another filter bar. Covered by tests/Feature/TodoTest.php and tests/Browser/todo_test.py.

## On phones a list needs its way in on the left
Reported 2026-12-19: the recurring history was "not shown on mobile", because Actions is scrolled out of sight there and a bold name does not look like a link. Each name on the Recurring pages has its own History button below 1024px (.rc-history), and Amount comes right after Description in lists of entries (.rc-entries), so it is in view without sliding. Covered by tests/Browser/phone_pages_test.py.

## On phones Actions and the amount stay in view (act-cell, data-under)
Phone check 2026-12-20: every page was compared with the computer. A list keeps its table, but its last cell (td.act-cell, .xr-act or .rc-act) is sticky at the right edge below 1024px, and x-row-actions in it becomes a small button with three dots below 640px. What stands further right and matters (the amount, the date of a task) goes in data-under on a cell at the left; CSS shows it under the name on phones only, so never write it twice in the Blade. Every new list uses both. The chosen tab of .scroll-tabs or [data-tabs] is slid into view by resources/js/category-strip.js: mark it with .is-on or aria-current. Small text buttons get class tap. Run tests/Browser/phone_lists_test.py after a change and add new pages and lists to it.

## Pages are shown only when complete, and nothing may move afterwards
Reported 2026-12-20 (flash and jumping when switching pages). Cause: the browser painted the menu beside an empty page, then the content, then scripts changed it. app-layout has <link rel="expect" href="#page-complete" blocking="render"> with #page-complete as the last element of <body>, and AppServiceProvider gives the Vite script blocking="render": keep both. The menu keeps its scroll in sessionStorage (menuScroll). resources/js/keep-place.js keeps the scroll when a page opens itself again (forms, tabs, links in <main>); not for the menu, pages ([data-pages]) or .xf Add forms. html has scrollbar-gutter: stable. Do not add scrollTo(0) after a click. Covered by tests/Browser/page_switch_test.py.
