# ExpenseHub LinkedIn demo kit

Everything for the LinkedIn demo video lives in this folder. Nothing outside it changed apart from one
line in `.dockerignore`, which keeps this folder out of the production image. No migration, seeder,
provider, route, Dockerfile step or CI job refers to anything here.

| File | What it is |
| --- | --- |
| `seed-demo-data.php` | Writes the fictional demo records. **Never run by the app.** |
| `run_demo_app.py` | Makes a new throwaway SQLite demo database, fills it, and serves the app from it. |
| `scenes.json` | The 12 scenes: length, label, voice-over and captions. Single source for the video. |
| `build_video.py` | Puts your screen recordings, title cards and captions together into the final MP4. |
| `captions.srt` | The captions at the planned timing (made from `scenes.json`). |
| `VIDEO_PLAN.md` | Scene-by-scene recording checklist, voice-over, on-screen text, zooms, closing screen. |
| `TECH_STACK.md` | The real stack and why Laravel, with examples from this code. |
| `LINKEDIN_POST.md` | The post text. |
| `FINDINGS.md` | What the inspection found: architecture, features, limits, issues. |

## How the demo data script works (not run yet)

`seed-demo-data.php` is a plain PHP file that runs inside the app (`php artisan tinker --execute 'require ...'`,
the same way `tests/Browser/*_seed.php` run). It writes through the app's own models and services, so
everything derived is made the way the pages make it.

### It refuses to write unless

1. `EXPENSEHUB_DEMO_CONFIRM=write-demo-data-to-throwaway-sqlite` is set;
2. `APP_ENV` is not `production` and the config is not cached;
3. the connection is **SQLite**, `DB_URL` is empty, and the file is named `expensehub-demo*.sqlite`
   (MySQL, PostgreSQL/Supabase and `:memory:` are all refused);
4. the database holds exactly one user, `arjun.demo@example.com`, and no money records.

All writes are in one transaction: either everything is written or nothing.

### What it writes (all fictional)

The period runs from the first day of the month three months back until the day it is run.

| Area | Records |
| --- | --- |
| Person | Arjun Mehta (`arjun.demo@example.com`), Admin role in the demo database only |
| Wallets / register | One main account used through UPI, plus cash. Opening on day one: UPI ₹15,000 · Cash ₹3,000. About ₹49,000 in hand after three months (saving ~₹8,000 a month) |
| Income | Monthly salary ₹45,000 (1st, UPI) · Freelance website work ₹2,500–4,500 (18th, UPI) · cash borrowed from a friend · a friend's repayment |
| Everyday expenses | Canteen lunch (weekdays), tea, metro card, vegetables, weekly groceries, milk, movies, dinners. Fixed weekday patterns, no random numbers |
| Monthly bills | House rent ₹12,000 · Broadband ₹799 · Mobile recharge ₹299 · Electricity ₹1,180–1,420 · Music ₹119 · Video streaming ₹199 |
| Categories | Food, Snacks, Travel, Entertainment, Petrol, Groceries, Rent, Household, Subscriptions, and **Utilities** with subcategories Electricity, Broadband, Mobile recharge |
| Personal expenses | My own: Gym membership (monthly), haircut, gift, shoes, each also recorded as a normal `[Personal]` expense so it reaches the register |
| Family | Amma (mother), Appa (father), Kavya (sister) with starting amounts. ₹8,000 household money to Amma each month (also my expense, category Household); Appa's ₹5,000 pension from outside; Appa gives Kavya ₹1,000 pocket money; each member's own spending as personal expenses "done by" them |
| Friends | Rahul: lent ₹3,000, ₹1,500 back. Sneha: paid ₹1,200 for my ticket, paid back in full. Karthik: lent me ₹2,000 cash, ₹1,000 repaid, due in two weeks |
| Vehicles | Activa 6G (scooter, a fill every ~12 days) and Swift (family car, monthly fill), odometer readings rising, each fill also a Petrol expense |
| Recurring | Tracked: House rent, Broadband bill, Mobile recharge, Video streaming plan, Gym membership (personal), Monthly salary (income). Left for the app to suggest: Electricity bill, Music subscription, Freelance |

### How it stays consistent

- Wallets never go below zero with these amounts; family members never go below zero.
- Petrol fills and family money are linked to their expense or income, as the forms do.
- Credits and debts get payment rows; their status (partly or fully paid) is worked out by the app.
- The register before 2026-12-01 opens each month at the last **saved** day's closing
  (`DailyRegisterService::CARRY_FROM_PREVIOUS_DAY_SINCE`). The script saves the last day of each of those
  months, exactly as pressing "Save Balances" would, so the balances run on without a jump.

## Your manual steps (only when you decide to)

These are for you to run. I have not run any of them.

```powershell
php artisan config:clear              # a cached config would ignore the demo database
npm run build                         # if public/build is missing
python demo/linkedin/run_demo_app.py  # new demo DB in %TEMP%\expensehub-demo, fill it, serve it
```

It prints the address (`http://127.0.0.1:8000`) and the demo sign-in. Your `.env` database is not touched:
every command gets `DB_CONNECTION=sqlite`, the demo file, `DB_URL=''` and `DB_HOST=''`, and the runner
checks where artisan points before it writes.

- Show it again later: `python demo/linkedin/run_demo_app.py --serve-only`
- Remove everything: stop it (Ctrl+C) and delete `%TEMP%\expensehub-demo\`.

Then follow `VIDEO_PLAN.md` to record, and run `python demo/linkedin/build_video.py`.
