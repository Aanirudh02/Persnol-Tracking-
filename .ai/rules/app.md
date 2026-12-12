---
paths:
  - 'app/**'
---

# App

## Find daily records with DailyRecord::forUserOnDate
`record_date` is cast to `date`, so it is stored as "Y-m-d 00:00:00". `DailyRecord::firstOrCreate(['record_date' => 'Y-m-d'])` can miss the existing row and fail on the (user_id, record_date) unique index. Use `DailyRecord::forUserOnDate($userId, $date)` instead.

## Money back is never income or expense
Change received, given back, refund and paid back (Phase 2.5b) are not income or expense. An expense's `amount` stays the real cost. Change lives in `change_received` / `change_method` (empty = came back the same way it was paid). Refund, paid back and given back rows live in `money_backs`. Totals that mean "what I spent / kept" use `netAmount()` / `myShareAmount()`, not `totalAmount()`. DailyRegisterService reads them additively, on their own date, and keeps them in `money_back_in` / `money_back_out`. Any statement check of the income and expense lists against the register must subtract those figures.

## Income close-out never touches the register by itself
Closing an income (Kept / Unaccounted) is a status only; totals, tallies and register closings must not change. Auto-close ("Close income after", setting income_close_after_days) is computed in IncomeCloseOutService::stateOf and writes nothing; reopened (reopened_at) and Standalone incomes never auto-close. The only register write is the user's "add an adjustment", which IncomeCloseOutService adds to daily_balances.categories_data[method].adjustment (stored in close_adjustment_amount) and reopen subtracts again. Adjustments may only be added from 2026-12-01 (DailyRegisterService::CARRY_FROM_PREVIOUS_DAY_SINCE): before it, a new saved day would change later months' openings. Closed incomes refuse tally/untally.

## SQL must run on MySQL and Postgres, not only SQLite
Tests use in-memory SQLite, local dev is MySQL (only_full_group_by) and production is Supabase Postgres. SQLite accepts queries the others refuse, so a green test run proves nothing here. Never GROUP BY an expression with bound values (e.g. COALESCE(vehicle_id, ?)): group by the plain column and merge in PHP. After adding raw SQL or a GROUP BY, load the page once against local MySQL.
