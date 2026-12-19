# Progress — Personal Finance, Vehicles & Bills

Status of the plan in [`personalfinanceplan.md`](personalfinanceplan.md). Update this file whenever a phase or fix is pushed.

Last updated: 2026-12-12 (Phases 3–5 suspended)

> **⏸ SUSPENDED (2026-12-12):** 3A, 3B, Shop, 4 and 5 are on hold as over-engineering. Resume only when the owner says so. Reference: [`plan-flow.html`](plan-flow.html) (overall chart) and [`plan-demo.html`](plan-demo.html) (clickable demo).

| Phase | What | Status | Commit |
| --- | --- | --- | --- |
| 1 | "Other" text box, Family (all), multiple photos and gallery | ✅ Done | `258bd53` |
| 2 | Vehicle types and on/off, petrol/odometer tabs, fuel from expense, odometer photos | ✅ Done | `930b697` |
| 2.5a | Subcategories for normal and personal expenses; move a category under another | ✅ Done | `df08793` |
| 2.5b | Money back: change received, given back, refund, paid back (with a pending list) | ✅ Done (not deployed) | `d7b1bbb` |
| 3A | Accounts (main + personal), UPI apps, credit cards, Cards & Dues, "By account" register | ⏸ Suspended | — |
| 3B | Personal income and tally, family transfers, personal register per person, People Ledger | ⏸ Suspended | — |
| 4 | Notes in sections as tabs (My Day diary, Normal notes, your own); text in the database, JSON download | ✅ Built 2026-12-19 in a simple form (no JSON download) | `1c31a33` |
| 5 | Daily To-Do: Done / Postponed / Left out, morning review, repeating tasks | ✅ Built 2026-12-19 in a minimal form: High/Low, end date, done or not done. The rest stays suspended | `1c31a33` |
| Shop | Shop page: lists → tick while buying → bill now or on the shop's tab (replaces Bills) | ⏸ Suspended | — |
| — | Statement and Daily Cash PDF fixes (totals match the pages, print layout, Edit items) | ✅ Done | `9c4be23`, `a498e81` |
| — | Sort order for statements and lists | 💬 To discuss | — |
| UI | Redesign: Settings tabs and categories, compact Add expense / personal, Bulk add views, Income close-out ([plan](uiredesignplan.md), [demo](ui-redesign-demo.html)) | ✅ Done, merged to main 2026-12-12 (not deployed): Parts 1–4, review fixes and polish | 5445a53…b68e522, 752f26b, e037735, 96117ca |

## Done

### Phase 1 (`258bd53`)
- [x] "Other" in any saving form opens an optional text box. A typed category is reused or created. Other fields keep the typed text, and "Add to list" saves it as a choice.
- [x] Personal expense "Done to" has Family (all) and Other. "Done by" has Other.
- [x] Several photos per expense and personal expense (`attachments` table). Older receipts show first.
- [x] Gallery viewer with arrows and keyboard keys.

### Phase 2 (`930b697`)
- [x] Vehicle type (scooty, bike, car) and Make active / Make inactive.
- [x] Type tabs and vehicle tabs (name and registration number) on the Petrol and Odometer pages. Petrol totals follow the tabs.
- [x] Petrol entries with no vehicle were assigned to TVS Pep+. The change is backed up and can be undone.
- [x] "Also log this fill in Petrol" on Petrol/Fuel expenses.
- [x] Several photos per odometer reading.

### Fixes after Phases 1–2
- [x] `9961e18`: the receipt button did nothing, because the gallery code was in a layout no page uses. Receipts now also show for grouped expenses and on All Expenses.
- [x] `aca54da`: deleted the unused `resources/views/layouts/app.blade.php`.
- [x] Daily Cash Register statement (PDF): every printed page has its own total, each month starts a new page with a month total ("till <date>" for the current month), a month-wise summary table follows, and the grand total appears once at the end. Before, the full total was repeated on every page.
- [x] Expense and personal expense statements (print): the same page totals, month totals ("till <date>" for the current month), month-wise summary and a single statement total. A note appears if the items changed after the statement was taken. A month that ends on its last day is no longer marked "till".
- [x] Weekly Petrol Check reminder has an × that hides it for the rest of the week. It comes back the next week if no petrol is recorded.
- [x] Pop-up messages ("Statement created successfully!") and reminder banners are no longer printed over statements.
- [x] `9c4be23`: statement total now matches the Expenses page. Cause: the page leaves out **closed** (settled) and **archived** expenses, but the statement counted them (Nov: ₹3,020 vs ₹2,760 = 4 closed items, ₹260). They stay listed, marked "Closed · not counted", with a "Total including closed/archived" line. Personal statements follow the Personal Expenses page (archived not counted, closed counted). Saved totals are recounted by a data fix (backed up, can be undone).
- [x] Statement print: pages break by row height (long notes take more room), so every printed sheet ends with its own total, with no total-only pages and no rows cut across sheets. Smaller print layout, wider description, category and method in one column, A4 margins.
- [x] Category breakdown sorted largest first, with % share. A ₹0.00 row says who paid ("Paid by Dharaneesh J").
- [x] Personal expense statements use the same page, so they have all of the above (tested).
- [x] `a498e81`: Daily Cash Register PDF: pages break by row height (long adjustment notes take more room), A4 margins. The income and expense lists now have page, month and grand totals and a month-wise table, each list starts on a new page, and a check line confirms each list adds up to the register ("✓ matches the register above", or the difference in red). The register counts money that left your wallet: closed expenses are included; friend-paid, unlogged and archived ones are not. Note: before 1 Dec 2026 a month's closing doesn't carry into the next month (existing register rule), so a range starting earlier shows a smaller "After".
- [x] **Edit items** on a saved statement: tick items to leave out (for example "Sent to dad"), Save items. They are not deleted: listed under "Left out of this statement" and can be put back. The total is recounted.

## Pending

### Trips / Trip Planner for multiple vehicles (2026-12-12) ✅
- [x] Trips page (sidebar "Trips") has the Type tabs (All / Scooty / Bike / Car with counts) and Vehicle tabs (`x-vehicle-tabs`). Trips with no vehicle count under the default vehicle (the Scooty Pep+ migration already gives old trips one).
- [x] Totals (distance, trips, riding time, litres, cost) follow the selected type or vehicle, with the scope named under each card.
- [x] Latest odometer comes from that vehicle's odometer readings and petrol fills (`Vehicle::lastOdometers`, moved from VehicleController): one figure for one vehicle, one line per vehicle on All, "—" when there is none (it showed "0 km").
- [x] Trip Planner picks the vehicle first: it starts on the vehicle (or type) chosen on the Trips tabs, else the default; it lists active vehicles only, and shows the vehicle's last odometer and fuel price. The title follows the vehicle ("Bike ride") until you type your own.
- [x] Estimates use that vehicle's own mileage and its latest fuel price (`Vehicle::latestFuelPrice`: its own last fill, else the last fill with the same fuel, so a new bike is priced but a diesel car never uses petrol). The preview shows the estimated cost; trip cards show icon, name, registration and km/L.
- [x] Tests: `TripsPerVehicleTest` (6). No migration; `DailyRegisterService` untouched. Pages checked on local MySQL.
- [ ] After pulling: `npm run build`.

### UI polish (2026-12-12)
- [x] **One accent colour:** the app's slate (brand) instead of indigo on forms, dropdowns and Bulk add; the Add buttons on Expenses / Income / Personal and the income form buttons are all slate (they were sky, green and pink). Green / red stay for money meaning only.
- [x] **Compact forms:** Amount + Include GST + Description on one row; Change received / More than one method / Combination as tiles side by side (one that is on opens full width); Date + Time + More on one row (Date and Time share a row on phones too). Payment chips fit on one line.
- [x] **Calmer hints:** a field's hint shows only while it is focused; Alt badges show only while Alt is held; key numbers on chips only with keyboard focus; the "Space turns it on or off" line is gone; one short footer line.
- [x] **System icons** (the sidebar's outline icons) instead of emoji on the option rows and the fuel box.
- [x] **Small fixes:** one page header (`x-form-header`) on Add/Edit expense, personal and income; "Manage" sits in the Category label; GST amount labelled like other fields; inputs one height so labels line up.
- [x] Fixes found while testing: the empty "Sub" strip no longer shows without a category (custom `display` beat Tailwind's `hidden`); a category with no subcategories shows only "+ Add subcategory"; clicking a sub chip (None) picks it and moves on with no flicker; the save bar sticks again, above the phone bottom bar (the page body was a scroll container, which breaks sticky).
- [x] Tests: 13 Playwright browser tests (5 new: one-row date/time/More, phone save bar above the bottom nav, no empty Sub strip, None moves on without flicker, Alt badges); full suite 298/302 (the 4 known GPayAuditorTest failures).

### UI redesign fixes after review (2026-12-12, branch `ui-redesign`)
- [x] Searchable dropdowns always open **below** the field and stay there while you type (before, the list could open above and jump below as it filtered). On opening, the page scrolls to make room.
- [x] Add expense starts with **no category** (it was Snacks): Enter opens the list, Enter picks.
- [x] Include GST is now **Alt+X**: Chrome opens Gemini on Alt+G. Alt+R and the other shortcuts are unchanged.
- [x] **Cancel** on every form: Add/Edit expense, Add/Edit personal expense, Bulk add, Add income, income close-out.
- [x] **Add / Edit personal expense are pages** (same look as Add expense, with Save & add another on Add); the pop-up is gone. The personal expense page has an Edit button.
- [x] Tests: 6 new feature tests (`ExpenseFormPagesTest`); 8 Playwright browser tests (`tests/Browser/expense_forms_test.py`, Python, on a throwaway SQLite database: list opens below, no default category, Enter picks, Alt+X / Alt+G, Alt+R, Cancel, personal pages, Bulk add Cancel). The "opens below" test fails on the old code. Full suite 298/302 (the 4 known GPayAuditorTest failures).
- [ ] After pulling: `npm run build`.

### UI redesign part 4 — Income close-out (`96117ca`, branch `ui-redesign`, not merged)
- [x] Answered 2026-12-12: the setting covers all incomes, counted from each income's date (turning it Off opens them again); Standalone incomes never auto-close; reopening removes an adjustment its close added.
- [x] Settings → Income: "Close income after" Off / 30 / 60 / 90 days.
- [x] Auto-close: an income with money left untallied past the period counts as **Closed · Unaccounted (auto)**. It is worked out when shown, so nothing is written and no scheduled job is needed. Reopened and Standalone incomes never auto-close.
- [x] Money Received: All / Open / Closed tabs with counts, a status pill per row ("Closes itself in N days" in the last week), Close… and Reopen. The total stays the same on every tab.
- [x] Income tally page: Close-out card. Choose **Kept** (still with me) or **Unaccounted** (spent, not recorded). Unaccounted can: leave the register alone (default), link to an existing negative adjustment in the same method (no change), or **add an adjustment** of −leftover on a day you pick (1 Dec 2026 to today). An auto-closed income can still be marked Kept or linked. While it is closed, tallies can't be added or removed: "Reopen to tally". Reopening removes exactly the adjustment its close added; such an income never auto-closes again.
- [x] Wording: expenses say **Settled** (badge, Settle button, "Settled only" filter, totals, statements "Settled · not counted", dashboard, credits). Incomes say **Closed**, with the leftover **Kept** / **Unaccounted**.
- [x] Data-safety: one additive migration (`2026_12_12_070140`, six nullable columns on `incomes`); `DailyRegisterService` untouched; 11 new tests (auto-close, reopen, tally blocked or allowed, Kept/link leave the register byte-identical, add adjustment shifts only that method from that day on and reopen restores it, refused days and methods, list filters, totals and register identical across migrate down/up and close-out). Full suite 292/296 (the 4 known GPayAuditorTest failures). Migrate → rollback → migrate checked on local MySQL.
- [ ] After deploying: `php artisan migrate` and `npm run build`; then pick a period in Settings → Income.

### UI redesign part 3 — Bulk add sheet (`e037735`, branch `ui-redesign`, not merged)
- [x] Answered 2026-12-12: personal rows start with "Add to main expenses" ticked (as before); an empty description still saves as the category name; the sheet always opens on All in one.
- [x] Views Expense / Personal / Income / All in one only hide rows; Save all sends every row together. Type column (E / P / I keys) only in All in one; "new rows as" picker.
- [x] Tally (income) column, default "Tally current expenses"; note under the sheet; footer "Tallied to current expenses". (A request with no tally choice still saves Standalone, as before.)
- [x] Options drawer under each row (Alt+O; ⋯ shows how many differ from the defaults): time; unlogged, change received + came back by (expense, new); done by, done to, add to main (personal); don't carry, income category (income).
- [x] Keyboard: Enter / Shift+Enter, Ctrl+D (Category only from a row of the same type), Alt+N, Alt+Backspace (with Undo), Ctrl+Enter, ? sheet (reuses the Part 2 shortcut sheet). Part 2 searchable dropdowns in every cell. Phone: each row is a card.
- [x] Rules: changing a row's type clears its category and options; fields of another type are disabled and the server drops them; a row with a description but no amount is a problem, not skipped; Split is refused; any problem row blocks Save all, nothing is saved, the row is marked.
- [x] Fix: the "Other" text box no longer appears for a disabled dropdown; a hidden searchable dropdown now really hides.
- [x] Data-safety: no migration; `DailyRegisterService` untouched; 7 new tests (each type, mixed batch, change received, register closings, earlier closings unchanged); full suite passes except the 4 known GPayAuditorTest failures.


### Phase 2.5 — Subcategories and money that comes back (before 3A)
Design: plan section "Phase 2.5". Same for normal and personal.

- [x] Answered 2026-12-11: subcategories for normal and personal expenses; one level; optional; move (not merge); register shows change; Given back on income is fine; expense amount = real cost ("original"), not cost + change.
- [x] Answered 2026-12-11 (round 2): real cost ₹280 (notes ₹270 + pen ₹10); Q3 = subcategories come along beside; Q4 = same items, new names; scope = Change received, Given back, Refund, Paid back (with a "To be paid back" pending list); income #47 gets a one-time fix; converting #11, #37 and #38 is optional (Fix old entries screen); two commits.
- [x] 2.5a (`df08793`): subcategories for normal and personal expense categories.
  - Forms: Category → optional Subcategory on add expense, edit expense, personal expense (add and edit), quick add, credits "record as personal expense", and the Expenses / Personal Expenses filters. An expense can stay on the main category alone. Bulk entry, classification and the settings lists show subcategories indented.
  - Settings: categories shown as a tree; "Under …" when adding; **Move** (warning with expenses, total, subcategories and saved statements; Confirm) and **Make main category**; **Undo this move** banner (audit log). Subcategories come along when their main category moves. "Me" (personal) and voluntary categories stay main. A category with subcategories cannot be deleted.
  - Totals by main category: statements (with subcategory lines and "<Main> itself"), dashboard, analytics, expense breakdown and calculator, All Expenses, classification, finance dashboard. Lists show "College → Xerox".
  - Filters, search and new statements for a main category include its subcategories. Saved statements keep their items; only names change.
  - Edge cases: "Other" picked as a subcategory adds the typed name under the same main category; edit keeps an archived category instead of silently switching it; a subcategory whose main is archived stays selectable; no expense row is rewritten by a move.
  - Data-safety: one additive migration (nullable `parent_id`), rolls back cleanly; with no subcategories every total is the same as before; `DailyRegisterService` untouched; 16 new tests; full suite 217/221 (the 4 known GPayAuditorTest failures).
  - After deploying: run `php artisan migrate` and `npm run build`.
- [x] Answered 2026-12-11 (round 3): net cost on the main pages (Expenses, expense details, Personal Expenses, saved statements, income tally, cash register); Dashboard, Analytics, Classification and Breakdown charts still show cost for now. A refund comes off the expense's own month; the register shows it on the day it came in. Waiting list = its own page, linked from Credits & Debts.
- [x] 2.5b: money back.
  - **Change received:** add/edit expense and personal expense have a "Change received" box (amount = real cost; "came back by" another method is allowed). Payment lines take "Amount given" + "Change back"; each group row stores its cost and its change; a one-record breakdown allows change on one line only.
  - **`money_backs`:** Given back (income), Refund and Paid back (expense or personal expense, with who). Panel on the income, expense and new personal expense detail pages: add, list, remove (audit log), capped at what is left. Personal refunds reach the main expense and register only when linked ("+ Add to Main", also later).
  - **To be paid back by … + Waiting to be paid back page** (normal and personal together, by person, one-click Paid back). Tab with count on Income/Expenses/Personal; banner on Credits & Debts. Not recorded as income.
  - **Register:** same-way change shows "gave ₹300, change ₹50" with only the cost leaving; change by another method, given back, refund and paid back are money out/in on their own day (`money_back_in/out`). Register PDF has a "Money back & change" list and its income/expense checks still match. Today page shows them.
  - **Net cost:** Expenses "Your spend", list rows ("↩ ₹60 back · net ₹40"), Personal Expenses totals, saved statements (total, rows, breakdowns), income tally (net income and net expense).
  - **Fix old entries** (Settings): candidate incomes (change/return/refund/given back) and voluntary expenses; pick the purchase or income, see before → after with the register closing per method, convert, Undo. Same day/method only, so closings never change.
  - **#47 one-time fix:** migration `2026_12_11_073606_…`, runs only if #47 (Cash ₹50, 7 Dec) and #185 (Cash ₹300, group #16, no change yet) still match exactly; backed up in the Fix old entries format (Undo there) and reversed by `down()`. The group name "Note and pen for college(270)" is left as you wrote it.
  - Whole-app check (`14b9c5c`): wallet balances (Dashboard, Finance dashboard, GPay auditor's UPI balance) count money back like the register; the GPay auditor matches UPI refunds/paid back/given back and "amount given" on purchases with change, so they aren't flagged as missing income; edits cannot lower an amount below what already came back; the Income page total and rows show what was kept; split expenses warn against recording a friend's share twice.
  - Data-safety: one additive migration (nullable columns + `money_backs`); with no change or money back every register day and total is the same (tested); 25 new tests; full suite 241/245 (the 4 known GPayAuditorTest failures); migrate → rollback → migrate checked on local MySQL.
- [ ] **Release (all of 2.5 in one deploy):** fresh backup (`powershell -ExecutionPolicy Bypass -File E:\My_Tracker_backups\backup-supabase.ps1`) → deploy → `php artisan migrate` (3 pending from 6 Dec + 2.5a + 2.5b, including the #47 fix) → `npm run build`. Then optionally use Settings → Fix old entries for #11, #37, #38.
- [ ] Data-safety check after each: tests, additive migrations only, existing totals and register closings unchanged.

### Phase 3 — Accounts and personal money (3A about 8–10 h, 3B about 8 h)
- [ ] "Personal ledger" switch in Settings; the day it is switched on becomes `personal_ledger_start_date`. History before it stays as it is.
- [ ] `money_accounts` per person, shared by main and personal (cash, bank, credit card, dues, wallet), with a default account per payment method (plan 11a).
- [ ] Credit cards: purchase counts on its date, bill payment is a transfer, fees are expenses, refunds, EMI, limit and due-date reminder.
- [ ] Dues (shop tabs): expense now, payment later as a transfer. Friends keep using the existing Credits & Debts.
- [ ] "To be returned" on family transfers and personal expenses, shown in the People Ledger.
- [ ] Personal income using the personal expense categories, with "Separate" or "+ Add to Main" (optional link to a normal income).
- [ ] Personal tally by category (personal income vs personal expense).
- [ ] Family transfers in any direction (Father → Me, Me → Mother, Mother → Father, Me → Father …). On the personal side they are never expense or income.
- [ ] Optional "+ Add to Main" on transfers involving Me: money in becomes a normal income, money out a normal expense, both in the "Family Transfer" category.
- [ ] `paid_by_member_id` on new personal expenses.
- [ ] Personal Daily Cash Register per person (Option B), one line per account, with carry-over. Every account starts at 0, and openings can be entered later.
- [ ] People Ledger: one card per person.
- [ ] Data-safety check: main register, normal income tally and expense totals unchanged.
- [x] Answered 2026-12-09: Family Members complete (from the database); balances per account; start date = when the setting is switched on; handle credit cards and credits.
- [x] Answered 2026-12-09 (second round): account + UPI app (Google Pay, PhonePe) on normal expenses; card purchase = expense + credit; wallets and splits only on personal; Shop gets its own menu item; main-side card planned (plan 11b).
- [ ] 3A: UPI app sub-choice; account on normal and personal entries; `money_transfers`; Pay card bill; Cards & Dues page; "By account" register (the "By payment method" view stays unchanged).
- [ ] Ask first: the 3 questions under "Still to answer before building 3A" in the plan.

### Phase 4 — Notes in sections as tabs (about 4 h, plan revised 2026-12-12)
- [x] Answered 2026-12-12: note text stays in the database (private, searchable, covered by the backup), photos go to Cloudinary `notes/user-<id>`, with a "Download my notes (JSON)" button. This replaces the JSON-files-in-Cloudinary plan. My Day = one diary page per day.
- [ ] `note_sections` (My Day + Normal notes built in, add / rename / reorder / delete, which moves notes to Normal notes); nullable `notes.note_section_id` (no section = Normal notes).
- [ ] Tabs on the Notes page with counts; search across all sections; sort newest / oldest / title / pinned.
- [ ] My Day: one entry per day, ← → / date picker / Today, days with an entry marked; Quick Record "My Day" adds to today's entry.
- [ ] Full Add / Edit note page (keyboard-first form), Move to section, several photos per note (`attachments`), JSON download per tab or all.
- [ ] Ask first: starting sections besides My Day and Normal notes; should My Day entries show in search on other tabs.

### Phase 5 — Daily To-Do (about 6–7 h, plan revised 2026-12-12)
- [x] Answered 2026-12-12: each task ends as Done, Postponed (to a chosen day) or Left out; unfinished tasks are reviewed the next morning (nothing moves by itself); repeating tasks daily / weekdays / weekly / monthly.
- [ ] `todo_tasks` + `todo_task_events` (history: postponed from → to, reasons), `todo_repeats` (copies worked out when shown, saved when acted on).
- [ ] Postpone choices: later today, tomorrow, day after, weekend, next Monday, pick a date, Someday; each shows that day's task count, amber over the daily limit; "Postponed 3×" badge with suggestions.
- [ ] Morning review card ("Yesterday's leftovers"): Done / Move to today / Postpone / Left out, plus "Move all to today" and "Leave all out"; Overdue count until reviewed.
- [ ] To-Do page tabs (Today, Upcoming, Someday, History, Repeating), quick add, day summary, Dashboard card, weekly look-back; tasks beside the My Day entry.
- [ ] Ask first: daily limit (8?), High priority wanted, reminders later.

### Shop (after 3A, about 5 h)
- [ ] Shop menu item: shops, lists with items, tick while buying, close the bill paid now or on the shop's tab.
- [ ] Ask first: grouped expense or one per item; normal or personal; carry unbought items; actual price required.

## Pending request — sort order for statements and lists (to discuss, not started)

**Your intent (2026-12-06):** choose how entries are ordered, so a statement or list is easy to read and short.
- **Sort options:** date oldest → newest, date newest → oldest, amount high → low, amount low → high.
- **Expense and personal expense statements:** pick the order when generating a statement, and be able to edit a saved statement to change its format or order later.
- **Daily Cash Register statement:** pick the order when it is first generated.
- **Lists:** the same sort choice on the Notes list and the future Daily To-Do list.

**Questions to answer before building:**
1. Default order: newest first (as now), or oldest first?
2. When sorting by amount, should a statement still be split month by month with page and month totals, or become one list across all months?
3. Daily Cash Register: the running balance only makes sense in date order. Should amount sorting there apply only to the income and expense lists below the register, not the day-by-day register?
4. Should the chosen order be saved with each statement, so it prints the same way every time?
5. Besides order, what else does "change the format" of a saved statement mean: title, columns shown, grouping by category or person?
6. Notes and To-Do: sort by date only, or also by title, pinned first, or done/not done?

## Decisions (2026-12-06)
- "Father" (dad) and "Abba" (grandfather) are different people.
- Personal Cash Register: everyone starts at 0. Balances were first split into Cash and UPI; since 2026-12-09 they are kept per account (cash, each bank, each card, dues), because UPI and card take from the same bank and Father has several accounts.
- Transfers are separate; "+ Add to Main" is optional (money in → income, money out → expense).
- Notes: folders with "Normal notes" as the default.
- Bills: stored in the database for now (JSON may be considered later), and kept portable for a possible move to AWS. Bills are shopping lists first (draft → purchasing → done).
- Notes: content is stored as JSON files (your choice), one file per note, with a small database index.
- Daily To-Do moves to Phase 5.

## Before or after deploying
- [ ] Run `php artisan migrate` (Phases 1–2 add `attachments`, the vehicle columns, and the petrol backfill; statements add `excluded_expense_ids` and recount saved totals).
- [ ] When printing, untick "Headers and footers" in the browser's print dialog to drop the date/URL lines.
- [ ] On the Vehicles page, change the type of any vehicle that isn't a scooty.
- [ ] Known existing issue (not from this work): 4 `GPayAuditorTest` tests fail because their role setup misses `display_name`.
