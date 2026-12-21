# Inspection findings (2026-12-21)

Read-only inspection of the repository at commit `d2f4e7b`. No database was opened, no command wrote data.
The Laravel Boost MCP server did not connect in this session, so the schema was read from the migrations.

## Stack (from the code)

| Layer | What is used | Evidence |
| --- | --- | --- |
| Language | PHP 8.4 (composer allows ^8.3) | `Dockerfile` (`php:8.4-apache`), `composer.json` |
| Framework | Laravel 13 (v13.30.1 installed) | `composer.lock` |
| Front end | Blade templates, Tailwind CSS 4, Vite 8, plain JavaScript, Chart.js 4 | `package.json`, `resources/views`, `resources/js` |
| Database | MySQL locally, PostgreSQL (Supabase) in production, in-memory SQLite for tests | `.ai/rules/app.md`, `tests/TestCase.php` |
| Files | Cloudinary for receipts and photos | `app/Services/CloudinaryService.php` |
| Hosting | Docker image (PHP 8.4 + Apache); runs `migrate --force` on every start | `Dockerfile` |
| Tests | PHPUnit 12 (83 feature, 5 unit files), 23 Playwright browser scripts (Python) | `tests/` |
| Style | Laravel Pint | `composer.json` |

## Architecture

- **72 migrations**, **59 models**, **52 controllers**, **62 services** (`app/Services`).
- Controllers validate and hand the money rules to services: `DailyRegisterService` (cash register),
  `FamilyMoneyService` / `FamilyMoveService`, `RecurringFinder` / `RecurringTracker` / `ComingUpService`,
  `CreditDebtPaymentService`, `FinanceHubService`, `ReportService`, `AccessService` (roles and permissions).
- Shared model behaviour lives in traits in `app/Models/Concerns` (`CountsInTotals`, `JoinsRecurring`,
  `FollowsMergedCategory`, `HasMoneyBack`...).
- Balances (wallets, register, family money, recurring dates) are **worked out from the entries each time**,
  not stored.
- Roles: Admin, Family member, Viewer; a person can work on another person's records ("Records of").
- Team rules recorded in `.ai/rules/*.md`.

## Features that exist and work as recorded

Dashboard · normal expenses with categories and subcategories · personal expenses (separate book, "done by")
· income with sources · daily cash register per payment method · wallets · family members and family money
· recurring suggestions, tracking and Coming up · friends, credits and debts with payments · petrol per
vehicle with odometer · reports as a print-to-PDF sheet and CSV · Finance Hub · limits and savings goals ·
approximations · money back / refunds · calendar · plus life tracking (sleep, food, activities, notes, to-do,
mistakes, trips).

**For the video:** the app is broader than an expense tracker. The plan sticks to the money features.

## Name

"ExpenseHub" appears nowhere in the code. The name shown comes from `APP_NAME` (fallback `LifeTracker`).
`run_demo_app.py` sets `APP_NAME=ExpenseHub` for the demo only.

## Incomplete or limited

1. **Roadmap Phases 3–5 are suspended** (accounts, credit cards, shop, personal income), see
   `friendsrecurringplan.md`. Do not show or mention them.
2. **To-do item 5 is open**: odometer on/off per client (`todo.md`).
3. **No transfer between payment methods** (e.g. ATM withdrawal, bank to UPI). Each wallet only changes
   through income and expenses.
4. **The register shows Cash and UPI only** until more methods are ticked; the demo ticks Bank Transfer.
5. **Months before 2026-12-01 do not carry their balance by themselves**: they open at the last saved
   register day. The demo script saves those month ends.
6. **A friend paying for me on credit** is filed as my expense on that day with the method I pick, so the
   register shows money going out that day although the friend paid; the repayment then is not filed again.
   Totals end up right, the daily view is a simplification.
7. **Records lock for editing after 7 days** by default (`expense_edit_window_days` etc.).
8. **Pop-ups by time of day**: the wake-up prompt (07:00–09:00), sleep prompt (20:50–22:00) and the weekly
   petrol reminder can appear on top of pages. Record outside those windows or dismiss them.
9. The project `README.md` is still the default Laravel README.

## Issues worth fixing (not changed here)

1. **Real personal details and a default password are committed** in
   `database/seeders/AdminUserSeeder.php` (fallbacks for `ADMIN_EMAIL`, `ADMIN_PHONE`, `ADMIN_PASSWORD`).
   The repository is on GitHub. Move them to `.env` only, and change that password anywhere it is used.
   The demo never uses these values: the runner passes fictional `ADMIN_*` values.
2. **No rate limit on sign-in** (`AuthController::login`, no `throttle` in `routes/web.php`): guessing
   passwords is not slowed down.
3. The Docker start command runs `php artisan migrate --force` on every container start. Fine for this
   app, but a bad migration reaches production as soon as the image starts. (The demo script is not a
   migration and is excluded from the image.)

None of these block the demo. I left them as they are because the brief was not to change the application.
