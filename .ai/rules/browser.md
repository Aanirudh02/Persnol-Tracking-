---
paths:
  - 'tests/Browser/**'
---

# Browser

## Browser tests run only on a throwaway SQLite file
tests/Browser/*.py use Python Playwright (already installed on the dev PC, not a project dependency). Run `npm run build`, then `python -I tests/Browser/expense_forms_test.py`. The script migrates a temp SQLite file only after artisan confirms it points there, serves it with `php -S` from public/ (not `artisan serve`, which can drop env vars and fall back to .env MySQL), and logs in as a random user that exists only in that file. Never point these tests at local MySQL or Supabase.

## Scroll to a row menu button before clicking it
x-row-actions menus close on any page scroll. Call scroll_into_view_if_needed() and wait briefly before click(), or the late scroll event shuts the menu just opened.

## Reminders on top of a page depend on the day and time
The petrol reminder (shown on some days) and the sleep reminders put their own form in main. A selector like 'main form button[type=submit]' then finds two. Leave them out with :not([action*="/dismiss"]). Also do not run more than about 8 browser parts at once: pages crash for lack of memory.

## Playwright fill() does not stop a data-now time field
A time input with data-now follows the clock until a trusted input event, and fill() is not one: submit writes the current time over the filled value. After fill(), press a real key (ArrowUp then ArrowDown).
