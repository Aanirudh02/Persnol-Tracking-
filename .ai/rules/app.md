---
paths:
  - 'app/**'
---

# App

## Find daily records with DailyRecord::forUserOnDate
`record_date` is cast to `date`, so it is stored as "Y-m-d 00:00:00". `DailyRecord::firstOrCreate(['record_date' => 'Y-m-d'])` can miss the existing row and fail on the (user_id, record_date) unique index. Use `DailyRecord::forUserOnDate($userId, $date)` instead.

## Money back is never income or expense
Change received, given back, refund and paid back (Phase 2.5b) are not income or expense. An expense's `amount` stays the real cost. Change lives in `change_received` / `change_method` (empty = came back the same way it was paid). Refund, paid back and given back rows live in `money_backs`. Totals that mean "what I spent / kept" use `netAmount()` / `myShareAmount()`, not `totalAmount()`. DailyRegisterService reads them additively, on their own date, and keeps them in `money_back_in` / `money_back_out`. Any statement check of the income and expense lists against the register must subtract those figures.
