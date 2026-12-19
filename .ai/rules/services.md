---
paths:
  - app/Services/DailyRegisterService.php
  - app/Services/CalendarService.php
---

# Services

## Cash register: unlogged expenses and separate income
Expenses with `is_unlogged` (forgotten long ago) never enter the Daily Cash Register, so past balances stay as they are. They still count in expense totals and have their own Unlogged tab. Income with `keep_separate` is included in its own day's closing but is subtracted from `carry_forward`. The next day's opening uses `carry_forward`, not `closing`.

## Calendar: one kind per colour, money like the Finance Hub
Calendar (/calendar) shows expenses, personal expenses, notes, to-dos (on their end date), and trips, activities and food. Money comes from FinanceHubService::entries(), so an expense in both lists counts once, under Personal, and voluntary and archived ones are left out; food shows no amount because its expense already has it. A kind is shown only with the view tick of its page. The week starts on Monday. Switched-off kinds are remembered in the browser (calendar-off), not in the database. A new kind needs KINDS, PAGES, a colour (.is-<kind>) and a .no-<kind> line in app.css.
