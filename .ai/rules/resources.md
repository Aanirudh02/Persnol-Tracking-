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
