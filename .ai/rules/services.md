---
paths:
  - app/Services/DailyRegisterService.php
  - app/Services/CalendarService.php
  - app/Services/ReportCharts.php
  - app/Services/ReportService.php
  - app/Services/FamilyMoneyService.php
  - 'app/Services/**'
---

# Services

## Cash register: unlogged expenses and separate income
Expenses with `is_unlogged` (forgotten long ago) never enter the Daily Cash Register, so past balances stay as they are. They still count in expense totals and have their own Unlogged tab. Income with `keep_separate` is included in its own day's closing but is subtracted from `carry_forward`. The next day's opening uses `carry_forward`, not `closing`.

## Calendar: one kind per colour, money like the Finance Hub
Calendar (/calendar) shows expenses, personal expenses, notes, to-dos (on their end date), and trips, activities and food. Money comes from FinanceHubService::entries(), so an expense in both lists counts once, under Personal, and voluntary and archived ones are left out; food shows no amount because its expense already has it. A kind is shown only with the view tick of its page. The week starts on Monday. Switched-off kinds are remembered in the browser (calendar-off), not in the database. A new kind needs KINDS, PAGES, a colour (.is-<kind>) and a .no-<kind> line in app.css.

## Charts on the PDF sheet are drawn on the server
ReportCharts works out the numbers and the SVG, components/report only draws them, so the browser has nothing to load before it saves the PDF. Colours are the categories' own (grey when there is none); only a hex colour gets into the page. Above 8 categories the donut and the columns put the smallest together as "N more", the list of bars keeps them all. "Money left" is drawn twice, wide for paper and narrow for a phone. Covered by tests/Feature/ReportChartsTest.php and tests/Browser/reports_test.py, which looks for the colours in the saved PDF.

## The PDF button of a list uses that list's own query
reports.list/{income|expenses|personal} takes the list's address parameters and reads them with ExpenseListQuery or IncomeListQuery, the same classes the pages use. A new filter goes into that class, and its words into ReportService::filtersOf(), so the sheet names it. Entries the Finance Hub does not count (voluntary, part of another expense, archived category) are left out and named in a note, except in the Archived tab and with voluntary only. "Money left" shows only when all income is in. The button comes from the pdf attribute of x-filter-box. Covered by tests/Feature/ReportListPdfTest.php.

## Family money in hand is corrected with a counted amount, not a fixed difference
User decision 2026-12-20: typing what a member really has writes a correction line on that day (family_corrections: amount counted, one for each member and day). The difference is worked out each time from what came before, so something forgotten and added later makes it smaller. counted_at is set when it was counted on the day itself: lines added later that day come after it; empty means the end of that day. Without a starting amount, the first one becomes "Started with" of that morning. No difference = no line. Covered by tests/Feature/FamilyMoneyTest.php.

## Place search: saved places first, silent map servers are not "no match"
Search places through PlaceSearchService (the person's SavedPlace rows first, then the map provider); never write places into the code. MapsUnavailableException = no free map server answered, say so; [] = nothing found. Only public map answers are cached (30/90 days); trips and saved places are read fresh. Covered by SavedPlacesTest and MapServersTest.
