---
paths:
  - 'tests/Browser/**'
---

# Browser

## Browser tests run only on a throwaway SQLite file
tests/Browser/*.py use Python Playwright (already installed on the dev PC, not a project dependency). Run `npm run build`, then `python -I tests/Browser/expense_forms_test.py`. The script migrates a temp SQLite file only after artisan confirms it points there, serves it with `php -S` from public/ (not `artisan serve`, which can drop env vars and fall back to .env MySQL), and logs in as a random user that exists only in that file. Never point these tests at local MySQL or Supabase.
