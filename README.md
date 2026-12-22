# LifeTracker

LifeTracker is a private, self-hosted personal operating system for keeping everyday money and life records together. It combines personal finance ledgers with practical tools for family and friend balances, vehicles, daily routines, notes, and planning.

The application is built for an individual or household to run and manage themselves. It is not a bank, does not provide a hosted service, and does not require public account registration.

## What you can do

### Track money

- Record income and expenses, organize categories, filter lists, and make bulk changes.
- Keep normal expenses separate from personal and household expenses.
- Track payment methods and wallets, maintain a daily cash register, and reconcile balances.
- Create monthly or weekly spending limits and savings goals.
- Track recurring income, bills, and expenses, review suggestions, and plan upcoming entries.
- Record credits, debts, repayments, money owed back, and shared friend expenses.
- Keep family members' balances and money movements, including who gave or received money.
- Generate statements, analytics, printable reports, PDFs, and CSV exports.
- Review Google Pay screenshots against recorded UPI expenses with the GPay Auditor; this is a reconciliation aid, not a bank connection.

### Keep everyday records

- Record food, snacks, sleep and wake times, activities, and calendar entries.
- Keep notes in sections, pin important notes, and manage to-do items.
- Track vehicles, trips, saved places, fuel purchases, odometer readings, and mileage.
- Search across supported records and use Quick Record to jump to common entry forms.

### Manage access

- Sign in to a private workspace with role- and person-based page permissions.
- Use the Admin role to manage users and access settings.
- There is no public sign-up flow; accounts are provisioned by an administrator.

## Finance data rules

The finance area deliberately keeps two expense books separate:

- **Normal expenses** are the standard expense ledger, including shared or friend-split expenses.
- **Personal expenses** are the private and household ledger.

Statements and summaries preserve this separation. A generated statement captures its matching expense IDs, so later entries do not silently change an existing statement. When friends contribute to an expense, their names and individual amounts are retained.

## What happens to your records

You enter transactions and life events through the authenticated pages. LifeTracker saves them to the database configured for the app; it does not import transactions from a bank or sync with a bank account. Linked details—such as payments against a debt, a friend's share of an expense, or a family money movement—are kept with their related records so balances and summaries can reflect them.

Dashboards, the cash register, limits, recurring-entry suggestions, and reports use the saved records to show totals and activity. When you create a statement, it captures the matching expense IDs at that time, keeping it stable when newer expenses are added. You can export supported reports as PDFs or CSV files. The database and uploaded files belong to the person running the app, who is responsible for backing them up.

## Technology

- **Backend:** PHP 8.3+ and Laravel 13
- **Database:** SQLite by default; MySQL and PostgreSQL are supported
- **Frontend:** Blade, Vite, Tailwind CSS 4, and Chart.js
- **Tests:** PHPUnit through Laravel's test runner, plus browser checks under `tests/Browser/`
- **Optional integrations:** OpenStreetMap-based geocoding/routing by default; a Google Maps provider and Cloudinary media storage can be configured

## Get started locally

### Requirements

- PHP 8.3 or newer with the extensions required by Laravel
- Composer
- Node.js and npm
- SQLite for the default local database (or a configured MySQL/PostgreSQL database)

### Install and run

```bash
git clone https://github.com/Aanirudh02/Persnol-Tracking-.git
cd Persnol-Tracking-
composer run setup
```

The setup script installs PHP and JavaScript dependencies, creates `.env` if it does not exist, generates the application key, runs migrations, and builds the frontend assets.

SQLite is the default for local development. MySQL and PostgreSQL are supported too. To use either one, create `.env` from `.env.example` and set its database connection details **before** running `composer run setup`; the database must already exist and be reachable:

```dotenv
# MySQL
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lifetracker
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

For PostgreSQL, use the PostgreSQL connection and its port:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=lifetracker
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

The setup command applies the migrations to the selected database. If you are using MySQL or PostgreSQL, make sure the matching PHP PDO driver is installed. The Docker image includes MySQL and PostgreSQL PDO drivers, but not SQLite.

Before creating the first account, open `.env`, set `APP_NAME=LifeTracker`, and provide your own initial administrator values:

```dotenv
ADMIN_NAME="Your Name"
ADMIN_EMAIL=you@example.com
ADMIN_PHONE=
ADMIN_PASSWORD="replace-with-a-unique-strong-password"
```

Keep `.env` private and never commit it. On a fresh, empty database, seed the default roles, administrator, settings, categories, and lookup data, then start the development processes:

```bash
php artisan db:seed
composer run dev
```

Open the local URL printed by the development server (the default is `http://localhost:8000`) and sign in with the administrator email and password you configured.

> **Seeder warning:** Set the `ADMIN_*` values before seeding. The administrator seeder creates or updates the configured email and sets its password from `ADMIN_PASSWORD`; running the seeder again can therefore reset that account's password. Do not run seeders against a database containing data you need to preserve.

On Windows PowerShell, `composer run setup` creates `.env` automatically when it is absent. To configure MySQL or PostgreSQL before setup, create it first with `Copy-Item .env.example .env`, then edit its database settings.

## Configuration

The checked-in `.env.example` uses SQLite and is the starting point for local development. Important settings include:

| Setting | Purpose |
| --- | --- |
| `APP_NAME`, `APP_URL`, `APP_ENV`, `APP_DEBUG` | Application identity, URL, and runtime mode |
| `DB_CONNECTION` and database variables | Database connection; SQLite is the default |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PHONE`, `ADMIN_PASSWORD` | Initial administrator created by the database seeder |
| `DEFAULT_TIMEZONE`, `DEFAULT_CURRENCY` | Defaults for the initial account; the application defaults to Asia/Kolkata and INR |
| `MAP_PROVIDER`, `GOOGLE_MAPS_API_KEY` | Map/geocoding provider configuration |
| `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET` | Optional Cloudinary media-storage configuration |

For a production deployment, set a private production `.env`, use a strong unique application key and administrator password, set `APP_ENV=production` and `APP_DEBUG=false`, serve the app over HTTPS, and establish protected database and uploaded-file backups. Do not expose development credentials or commit environment files.

## Docker

The repository includes a production-oriented `Dockerfile`. It builds the Vite assets, installs production PHP dependencies, and serves the app with Apache:

```bash
docker build -t lifetracker .
docker run --env-file .env -p 8000:80 lifetracker
```

The container runs database migrations at startup. Configure a reachable MySQL or PostgreSQL database in `.env` before starting it; the image does not include the SQLite PDO extension. Set a production `APP_KEY` and other secrets, and arrange persistent database and uploaded-file storage separately. The Dockerfile is an image build, not a complete Docker Compose deployment.

## Development and tests

```bash
# Run the application and frontend development processes
composer run dev

# Build production frontend assets
npm run build

# Run the PHPUnit suite
php artisan test
```

Feature and unit tests live in `tests/Feature/` and `tests/Unit/`. Browser-oriented checks and their test data helpers live in `tests/Browser/`.

## Project layout

| Path | Contents |
| --- | --- |
| `app/Http/Controllers/` | Web request handling |
| `app/Models/` | Eloquent models for finance, family, vehicles, and life records |
| `app/Services/` | Domain operations such as ledger, register, recurring-entry, reporting, and friend-balance logic |
| `routes/web.php` | Authenticated application routes and access middleware |
| `resources/views/` | Blade pages and reusable UI components |
| `resources/js/`, `resources/css/` | Browser behavior and application styling |
| `database/migrations/`, `database/seeders/` | Database schema and initial reference data |
| `Dockerfile` | Production image build |
| `tests/` | Feature, unit, and browser-oriented tests |
| `demo/linkedin/` | Isolated demo data, recording plan, captions, and video-building instructions |

The demo kit is separate from normal application setup. Its runner creates a throwaway SQLite database; see [`demo/linkedin/README.md`](demo/linkedin/README.md) before running any demo commands.
