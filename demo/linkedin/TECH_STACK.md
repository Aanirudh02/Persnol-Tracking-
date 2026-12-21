# ExpenseHub: technology and why Laravel

Everything below is taken from the code. Nothing here is about speed: the project has no benchmarks, so
the video and post make no performance claims.

**Please check one thing:** the code shows what Laravel does in this project, not why you picked it.
If your original reason was different (you knew it already, a course, a job), say that instead.

## The stack

| Part | Technology | Its job here |
| --- | --- | --- |
| Backend | PHP 8.4, Laravel 13 | Routes, controllers, services, Eloquent models, migrations, validation, sign-in |
| Pages | Blade templates, plain JavaScript | Server-rendered pages; small scripts for keyboard-first forms, dropdowns, filters |
| Styling | Tailwind CSS 4 | Layout and components, phone and computer |
| Build | Vite 8 with laravel-vite-plugin | Bundles CSS and JavaScript |
| Charts | Chart.js 4 | Dashboard and analytics charts (PDF report charts are drawn as SVG on the server) |
| Database | MySQL (local), PostgreSQL on Supabase (production), SQLite (tests) | The same migrations build all three |
| Files | Cloudinary | Receipts and photos |
| Hosting | Docker (PHP 8.4 + Apache) | One image; migrations run on start |
| Quality | PHPUnit 12, Playwright (Python) browser tests, Laravel Pint | 88 PHPUnit files, 23 browser scripts |

## What Laravel gives this project, with examples

### Database management
- **Migrations**: 72 files in `database/migrations` describe every table and change, so the same schema is
  built on MySQL, PostgreSQL and SQLite. Data fixes also ship as migrations instead of hand edits to production
  (e.g. `2026_12_11_073606_fix_change_income_47_into_purchase_change.php`).
- **Eloquent**: relations and reusable query scopes keep the money rules in one place, e.g.
  `Income::scopeInLiveCategory()` and the `CountsInTotals` trait decide what counts in a total for every page.
- **Transactions**: a save of an expense with its photos, links and copies runs in one `DB::transaction`,
  so it is saved completely or not at all.

### Backend organisation
- Controllers stay thin; the rules live in 62 services, e.g. `DailyRegisterService` (opening + income −
  expenses = closing per payment method), `FamilyMoneyService`, `RecurringFinder`.
- Shared behaviour is in model traits (`app/Models/Concerns`): `JoinsRecurring` links an entry to its
  recurring item on save, `FollowsMergedCategory` moves entries when categories are merged.
- The service container injects services into controllers (`store(Request $request, FinanceLinkService $linkService)`).

### Validation
- Every form is checked on the server with Laravel's rules, e.g. in `PersonalExpenseController`:
  `'done_by' => 'nullable|string|max:100'`. Errors go back per field (`withErrors([...])`) and the page shows
  each one under its field.

### Authentication and access
- Sign-in uses Laravel's session guard (`Auth::login`) and `Hash::check`; passwords are stored with the
  `hashed` cast on `User`.
- Middleware (`CheckAccess`) with `AccessService` gives roles (Admin, Family member, Viewer) and per-page
  permissions, and refuses any route it does not know.

### Maintainability
- Feature tests run on an in-memory SQLite database, with a guard in `tests/TestCase.php` that refuses any
  other database.
- Laravel's conventions (folders, naming, `php artisan make:*`) keep a large app (59 models, 52 controllers)
  predictable to work in.
- Pint keeps the code style uniform.

## Short version for the video (15 seconds)

> Built with Laravel 13 on PHP 8.4, Blade, Tailwind CSS and Vite, MySQL locally and PostgreSQL in production.
> Laravel's migrations, validation, authentication and Eloquent let me focus on the money rules, not the plumbing.
