# To do

Written 2026-12-18. What is left before the project is mostly done, in the order to do it. Tick an item when it is pushed and add its commit.

## Next, in this order

- [x] **1. Limits for a chosen day, week or month, with follow-up** (534c3ae)
- [x] **2. Fix Quick record** (the "+" window, with note sections and a minimal To-do) (1c31a33)
- [x] **3. The agreed demo, in the app** (parts A to G, plan below) (5734661, c959e46, b53a412)
- [x] **4. Reports and exports in PDF** (plan below) (0b903e6, 32172d5, 6f1002a)
- [x] **Phone check of every page** (asked 2026-12-19, after items 3 and 4; tests: phone_lists_test.py) (e7c7be7)
  - Find what is there on a computer but hard to find or missing on a phone, like the recurring history was (fixed: History button under each name, amounts in view). Look at every list, its Actions column, and buttons that only show on hover.
  - Done 2026-12-20: in every list Actions stays at the right edge, and the amount stands under the name or date. The chosen tab is in view. No page is wider than the phone. Small buttons are easier to tap. To-do has "Mark as done" in Actions.
  - Errors found on the way and fixed, on the computer too: six addresses and the petrol link on a vehicle's page opened an error page, the dates on the graphs in Analytics were one day early, "+ Add Type" on Classify Expenses did not open or close.
- [ ] **5. Odometer on or off for each client**
  - Today Vehicles and Odometer are one permission, so the odometer cannot be turned off alone.
  - To ask: is a client a person who logs in, and does the admin switch it or each person for themselves?

## Plan for item 3: the agreed demo

The owner approved the design in [`notes-todo-demo.html`](notes-todo-demo.html) (open it in a browser). Build it one part at a time.

- [x] **A. Expense categories on one line** that slides right, on Expenses and Personal expenses. Nothing else in the list changes. No list on the right side, and no setting for it.
- [x] **B. Notes: Diary / Cards switch** on the page, Diary first. The last look is remembered in the browser.
- [x] **C. To-do** (tests: TodoTest, todo_test.py)
  - Pages: list, Add, Edit and view. Its own page, not on the Dashboard.
  - Fields: title, description, purpose, for whom (names suggested from family and friends), where, what to take, priority, end date, several optional photos (new Cloudinary folder `todos`).
  - Priority: High, Medium, Low, Other. Other works like everywhere else: a text box and "Add to list for next time".
  - Status is changed in the list: Not done, Postponed, Done. Postponed asks for the new date, every move is kept, and it stays Postponed until Done.
  - Tabs All, Not done, Postponed, Done, with the standard filter box.
- [x] **D. Rest of Notes** (tests: NoteTest, notes_test.py)
  - "Normal notes" becomes "My notes", opens first, and new notes go there.
  - Pin limit: 3 at first, 1 to 10 in Settings. Above it: "Unpin a note first".
  - The section can be changed on the note or in Edit (not for My Day). "+ Add section" sits beside the tabs.
  - Search by title and text. Several optional photos, the old photo stays. A page to view one note.
- [x] **E. Standard filter box** on To-do, Income, Expenses and Personal expenses
  - Own filters, Period (All time, Today, This month, Last month, This year, Custom; To-do also Late and No date), Start date, End date. Below: search box, Reset, Search.
  - Picking a Period searches at once. Typing dates makes it Custom.
  - Income keeps its page, "Show tabs by Payment method / Source" and its tabs. Its search covers description, source, method and notes.
- [x] **F. Limits in Settings, My choices**
  - Added one by one as rows, with tabs Normal and Personal: every, or only one, month, week or day.
  - The Limits page only shows what is left now and the history.
- [x] **G. Calendar** (tests: CalendarTest, calendar_test.py)
  - Each day shows expenses, personal expenses, notes, to-dos, and trips, activities and food. Each kind can be switched off.
  - Pressing a day lists everything with totals and links. An expense in both lists counts once, under Personal. The week starts on Monday. Only what the person may see.

## Plan for item 4: reports and exports in PDF

- Today: `/reports` shows reports and exports CSV only. Settings exports CSV and JSON. Statements, the Daily Cash Register, Classification and Petrol have print pages that the browser saves as PDF. No PDF package is installed.
- First suggestion: one shared print layout for every report, saved as PDF from the browser, so no new package is needed. A real downloaded file needs a package and the owner's OK.
- To fix on the way: L10 in [`mediumissue.md`](mediumissue.md) (the report's `module` and dates are not checked).
- Decided 2026-12-19: money reports only (income, expenses, personal expenses, limits), one alone or several together in one PDF; a print page saved as PDF, no new package; on it: name and logo, totals, totals by category with a bar chart, every entry, no photos; the PDF button on a list follows its filters; CSV and JSON stay; whoever may open a page may make its report.
- The Reports page stays as it is and only gets a PDF button. Charts in the categories' own colours. Expenses and Personal expenses: donut, bars by category, stacked bars by week or month. Income: donuts by source and by payment method, and money left day by day (the owner chose both). Normal expenses against income: where the income went, and month by month. Tallies: a small table.
- Demo: [`reports-demo.html`](reports-demo.html). The owner approved it on 2026-12-19: build it. The yellow strip "Choose for Income" is only in the demo.

Built one part at a time:

- [x] **1. "Make a PDF" page** (tests: ReportPdfTest, reports_test.py): dates, tick boxes, CSV beside each list, a button on Reports. The sheet it opens has the name, logo, totals, tallies, every entry and limits.
- [x] **2. The charts on the sheet**, as in the demo, in each category's own colour.
- [x] **3. PDF button on Income, Expenses and Personal expenses** (tests: ReportListPdfTest), with the filters of the list. The sheet names them, and says what the list shows but the Finance Hub does not count.
- [x] **4. L10**: the report's module and dates are checked (tests: ReportDatesTest). "This Year" on the Reports page shows the whole year, and "Last Month" is right on the 31st.
- [x] **5. Search at the top** (below).

## Still open from before

- [x] Search at the top: "lunch" also finds "Lunch" on the live site (Postgres). The same for the other search boxes: family, lessons, odometer, done by / done to, and finding an expense to link (tests: SearchTest).
- [x] Security (2026-12-20): M1 to M7 in [`mediumissue.md`](mediumissue.md). Settings that count for everybody have their own tick on the Permissions page (tests: SecurityTest).
- [x] Money first (2026-12-20): M13, M14, L13 and everything that counted twice. Every page has the same total now (SameTotalsTest).
- [x] Money and data (2026-12-20): M16, M19, M20, L12 and L15 (tests: SavesAndTagsTest, StatementPrintTotalsTest).
- [x] My limits (2026-12-20): one empty limit is ready, "+ Add a limit" always adds one more and the page no longer jumps; empty ones are not saved. Period also has This week and Last week.
- [x] No more flash and jumps when switching pages (2026-12-20): a page is shown only when it is complete, the menu and the list in Settings stay where they were, and Search, tabs, Save and Delete keep the place on the page (tests: page_switch_test.py).
- [x] "Saved" and error messages always reach the next page (2026-12-20): a lookup in the background could use them up, so sometimes nothing was shown (tests: KeepMessagesTest).
- [x] Notes: deleting a section asks where its notes go (My notes, another section) or deletes them too (tests: NoteTest, notes_test.py).
- [x] Family money: press "In hand" to type what a person really has, on any day. The difference becomes a correction line that can be removed (tests: FamilyMoneyTest, family_money_test.py).
- [ ] The rest of [`mediumissue.md`](mediumissue.md) (done 2026-12-21: L5 to L9, L11, L14, L16, L18 and the + / − button of the Adjust window, tests: BadInputTest, checks_test.py): M21, M22 and the rest of M23 (speed); L2, L3, L4, L17, L19, L20, L21 (clean up and trips); the two places that still have `x-data`.
- [x] Archived category (2026-12-21): the Daily Cash Register, the day page, Today and the Statement no longer count expenses of an archived category, like the wallet. Restoring the category brings them back (tests: DailyRegisterCarryForwardTest).
- [ ] Archived income (owner's decision 2026-12-21, nothing changed yet): the Daily Cash Register, the day page, Today and the Statement leave out income of an archived category, like the wallet (`WalletService`) and every total already do. Today `DailyRegisterService` counts it. Worked out each time, so restoring the category brings it back. Local data has none. Add a test to `DailyRegisterCarryForwardTest` and add it to the rule "What counts in a total is decided only in CountsInTotals".
- [ ] Refunds the same on every page (owner's decision 2026-12-21, nothing changed yet): an expense of ₹500 with ₹100 refunded or paid back counts as ₹400 everywhere: Dashboard, Finance Hub, Analytics, Calendar, limits and the PDF reports, not only the Expenses and Personal pages. The ₹100 is shown separately next to it (for example "₹100 back"). Today `FinanceHubService::row()` uses `totalAmount()` and the reports show the whole amount with the note "It is not taken off here"; use `netAmount()` / `myShareAmount()` (see the rule "Money back is never income or expense" in `.ai/rules/app.md`). Local data has no refunds on expenses, so no total changes there today.
  - Add tests to `SameTotalsTest`, and run the reports, finance_hub and my_money browser tests.
- [ ] Sort order for statements and notes: questions in [`progress.md`](progress.md), "Pending request". Some lists got sorting later.

### Findings for the rest of mediumissue.md (checked 2026-12-20, nothing of it is changed yet)

- **L2** `CreditDebtController::updateStatus` has no route. **L3** unused totals and an overwritten `$selectedDayData` in `DailyBalanceController::index`. **L4** `$wallets` is not used in `dashboard/index.blade.php`. **L5** the totals of the archived tab lack `withTrashed` ("owned" is fixed).
- **L6** raw `month` or dates are parsed in DashboardController (index, buildSpendingChart), DailyBalanceController, AllExpensesController and ExpenseController (`resolveDates`); look at Statement, Classification and Petrol too. **L7** `SavingsController::index` compares a Stringable with `'all'`. **L8** `MistakeController::store` lacks `?? null`. **L9** the time format is not checked in Income, Mistake, PersonalExpense, Food, Petrol, Activity, DailyRecord, Odometer.
- **L11** leftover `?: env(...)` in SettingController (testCloudinary) and CloudinaryService. **L14** `addslashes` in daily_balances/index, analytics/index, expenses/edit, odometer index and show, scooter/trips/index, vehicles/edit; raw source in savings/index. **L16** `domain=all` uses one category_id for two tables and has no pages. **L17** `welcome.blade.php` is left (prove it is unused). **L18** the petrol pages have no `enctype` and no receipt field; `time` only in edit.
- **M21** `expenses/index` calls `isEditableByUser()` for each row; `expenses/show` calls `subItemsExplainedTotal()` several times and compares it with `amount` without GST. **M22** odometer snapshots run several queries for each vehicle. **M23** left: `OsmMapProvider::searchHistoryPlaces` uses plain LIKE.
- **x-data**: `components/option-select.blade.php` looks unused (prove it). In `finance/classification/index.blade.php` a picked tag does not show its colour until it is saved.
- Decided by the owner 2026-12-20: **L19** the Trip Planner becomes "Log trip", for trips already done, with a start and an end time (no future trips). **L20** the places in the code (`OsmMapProvider::localLandmarks`) become the person's own saved places that can be added, changed and deleted; the ones in the code move there with a migration. "414-A Tex Park Road" and "IMIK Technologies" have the same spot: ask which one is wrong. **L21** stay with the free map servers: keep answers longer, and say clearly when they do not answer.

Suspended by the owner, not counted as left: Accounts (3A), Personal money (3B), the rest of Daily To-Do (5: postponing, repeating, morning review) and Shop. Notes in sections (4) and a minimal To-do came with item 2. See [`progress.md`](progress.md).
