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

## Credit/debt links: ask before every delink (CreditDebtUnlinkService)
User decision 2026-12-14. Credit start is income (got money) or expense (friend paid for something), debt start is expense; repayments are filed only on request (credit → expense, debt → income). Deleting a credit/debt, a filed payment, or an expense / personal expense / income filed from one must ask first through the shared x-link-choice-dialog (client: data-link-choice on the form; server: back()->with('link_choice', ...) when credit_link_action is missing). All rules live in CreditDebtUnlinkService. A record in trash keeps credit_debt_id and its payment pointer so a restore relinks it; "filed" means a live record (relation, not *_id). Filing a payment again calls releaseTrashedFiling so a restored old record can't count twice. Editing a filed payment uses x-linked-sync-prompt (sync_linked[]). Covered by tests/Feature/CreditDebtUnlinkTest.php and tests/Browser/credit_unlink_test.py.

## Merged categories: archived plus merged_into_id, expenses follow on save
CategoryMergeService merges normal/personal categories: all expenses (trash and sub-items too) get the target's category_id, the source is archived with merged_into_id, and the audit log ('merge') keeps the moved ids so "Bring back" can return them. Never delete the source or clear merged_into_id by hand. Features that pick a category by name (Snacks, Petrol, Debt Repayment...) need no special code: FollowsMergedCategory redirects category_id when an Expense/PersonalExpense is saved. Query-builder updates skip that, so use $category->mergeTarget() there. Category lists that include archived ones must add whereNull('merged_into_id').

## Expense delete, archive, restore and grouping go through services
Single and bulk actions on normal and personal expenses share ExpenseDeletionService and ExpenseGroupingService; never repeat that logic in a controller. Delete moves to Archived; deleting from Archived is permanent, for both lists.

## A personal expense's normal copy keeps its own category
syncLinkedNormalExpense() sets the copy's category only on creation, when the personal category changed, or when the copy has none, matching via PersonalCopyService (reuse an existing main/sub before creating one).

## Recurring: entries decide, only the user's decisions are saved
Models with JoinsRecurring (Expense, PersonalExpense, Income) link themselves to a recurring_marks row on save: by description first, then by a category mark; a linked entry stays linked when renamed. Dates, changes, totals and Coming up are worked out from the entries when a page opens (RecurringFinder, RecurringTracker, ComingUpService), never stored. Nothing is suggested twice after "Not recurring", and the app never adds, stops or changes anything by itself. Normal, personal and income books are never added together. The normal copy of a personal expense counts in the normal book unless its original belongs to a Family recurring item; it never makes a normal suggestion mostly by itself. RecurringFinder suggests in three steps: the same description, the same thing written differently, then a whole category (not config broad_categories); "No fixed time" is for things that come often without a pattern. Limits live in config/recurring.php. A suggestion has its own History page (recurring.history, found again from ?entry= or ?category=, never saved) with the same graph and sort as a tracked item, plus a category check. Another kind of entry joins Coming up by giving name, date, amount and link. Covered by tests/Feature/RecurringTest.php and tests/Browser/recurring_test.py.

## Finance Hub totals, predictions, pause and skip
FinanceHubService: the All tab counts an expense that is in both lists once, under Personal; the Normal tab is the same total as the Expenses page, copies included. A running month is compared with the same days of the month before. Predictions (planned_entries) count nowhere as spent or received: "Make it real" opens the Add form with ?planned=, and only a saved form closes it (PlannedEntry::markReal). Pause and Skip are dates on recurring_marks (paused_on, paused_until, skipped_until) read by ComingUpService::nextDate; entries are never changed, and Stop / Start again clear them. Covered by tests/Feature/FinanceHubTest.php and tests/Browser/finance_hub_test.py.

## Shared personal bills: only my part touches normal money
A personal expense paid by several people has personal_expense_payers rows (given, change back). The user's own part goes one of three ways, through PersonalPayerService: adjustment (adjusts_register, moves register and wallets but is not an expense), expense (the "[Personal]" normal copy holds only my part) or none. UserSetting my_part says ask / always / off per person. UserSetting is per person; Setting is shared by everybody.

## Approximate expenses live only in the Approximation section
is_approximate rows are normal/personal expenses that count in every total and show an "Approx" badge (x-approx-badge), but are added, edited and deleted only in finance/approximations. Its form is x-expense-form with `approximate`, and saving calls the normal or personal controller's store/update, then ApproximateExpenseService::mark(); so a new field on those forms works there too. Leave out only the parent and the Petrol log. An approximate row is always one record (several methods go in the breakdown note). KeepApproximateInItsSection redirects every other finance route for them; bulk actions, income tally and parent pickers skip them. "Make it real" opens an Add form with ?approx=normal-12; saving it deletes the approximate row and keeps approx_amount on the real one.

## Limits warn and never block; goals join savings by name
Limits are set only in Settings, My choices (all rows saved at once by SpendingLimitService::save()); the Limits page (finance/limits) only shows what is left now and the history. Table spending_limits, per person, apart for normal and personal expenses, for all expenses (category_id 0) or a category with its subcategories. A row is for every month/week/day from starts_on, or for only one (is_single), which wins for its time; an empty amount means no limit. Changing or removing "every" counts from the running period and never edits earlier rows, so history keeps the limit it had. Spent, left, history and results are worked out from the expenses each time, like that book's Finance Hub total; never store them. The user wants this simple and chose warnings only: never refuse a save. SavingsGoalService: savings_goals matches savings.goal_or_category by name (case ignored), so renaming a goal renames it in the savings; deleting a goal keeps them. Personal food (food_entries.book) makes a personal expense and never goes under a normal expense.

## Family money: balances are worked out, moves are not income or expense
FamilyMoneyService works out money in hand (started with + taken - given - spent) from family_moves and personal expenses each time; never save a balance. The person who paid is matched by name (done_by, payers.name), so rename a member only through FamilyMemberNameService. A move touches my Income or Expenses only when linked (income_id / expense_id); always save and delete moves with FamilyMoveService so the linked entry follows.

## Every new route needs a page in AccessService::PAGES
CheckAccess (on all signed-in routes) refuses a route that AccessService::needs() does not know, and tests/Feature/PermissionsTest.php fails. Name the route after its page (page.index, .create, .store, .edit, .update, .destroy) or add it to SPECIAL. A new page also needs its permissions and role ticks in a migration. Never put permission middleware on single routes.

## Another person's records: auth()->user() is the owner, AccessService::actor() is who is signed in
While "Records of" shows someone else, CheckAccess makes that person the signed-in user of the request, so pages keep using $request->user()->id and need no filter of their own. Use actor() for anything about the real person (name in the header, rights). User::isAdmin() already answers for the actor. Always write forms with the csrf directive: it adds _person, so a form saves for the person it was opened for. Own-account pages go in OWN_ONLY or OPEN.

## Change received: the amount is always the cost, change goes back to the giver
gave + somebody added - change = cost, for any person and any amount (a bill of 208: Abba gave 500, I added 10, 302 came back, so he paid 198 and I paid 10). The form's "X is what was given, not the cost" only moves the number; the server always gets the cost. "Somebody added" on a personal expense is turned into Several people paid (PersonalPayerService::peopleFromChange). In Combination a friend's Change back is taken off before validation (ExpenseFormInput::takeOffFriendChange) and noted. The expense always counts the change as back with the giver. When somebody else kept it, KeptChangeService saves that once, on adding: a family money move (personal), a credit I owe or my income (friend). It is an entry of its own and does not follow later edits. Covered by tests/Feature/KeptChangeTest.php and tests/Browser/my_money_test.py.

## The app clock is India time
config app.timezone is Asia/Kolkata (it was UTC until 2026-12-19, so a day began at 5:30 in the morning). Use now() and today() as they are. created_at and updated_at from before that date were stored in UTC.

## The + menu only links to real Add forms
QuickRecordService::ITEMS lists the shortcuts; never put a form inside the + window again (the copies went out of step). Each link carries ?back=, and ReturnToQuickRecord sends a successful *.store (or scooter.start) back there; only local paths are allowed. A new shortcut needs an Add page of its own and a row in ITEMS. Covered by tests/Feature/QuickRecordTest.php and tests/Browser/quick_record_test.py.

## Notes sections and To-do stay minimal
User decision 2026-12-19. Notes tabs: My notes (note_section_id empty, opens first, new notes go there), My Day (is_my_day, one note per person and day, cannot be moved), the person's own note_sections, starting with Lessons and Ideas, and All. Deleting a section keeps its notes in My notes. Pins are limited per person (UserSetting note_pins, 3 at first, 1 to 10): above it a note is saved without the pin and says so. To-do (todo_tasks) is on its own pages only: not on the Dashboard, no repeating or reminders unless the user asks. Its status is worked out from done_at and is_postponed; postponing asks for the new date and keeps every move in `moves`. Priority is high, medium, low or a text typed under Other (option type todo_priority). Covered by tests/Feature/TodoTest.php, NoteTest.php and tests/Browser/todo_test.py, notes_test.py.

## Reports as PDF: a print page, totals like the Finance Hub
User decision 2026-12-19: "Make a PDF" (reports.make) opens a sheet (reports.pdf) that the browser saves as PDF; no PDF package. ReportService takes expenses from FinanceHubService::entries() and counts income like getMonthlyStats (whole amount, no archived category), so totals equal the Hub. An expense in both lists counts once, under Personal, only when both are in the report; alone, Expenses is the Normal total, and the page says what moved. Whoever may open a list may make its report, also without the Reports tick; ReportService::parts() and exportCsv check each list. Limits come from SpendingLimitService::between(). What has data-live on the page follows every choice (resources/js/report-form.js). Covered by tests/Feature/ReportPdfTest.php and tests/Browser/reports_test.py, which saves a real PDF.

## Search typed words with whereLike, never with a plain like
The live site is Postgres, where where('x', 'like', ...) keeps small and capital letters apart, so "lunch" misses "Lunch". MySQL and SQLite hide this. Use whereLike / orWhereLike for everything a person types. tests/Feature/SearchTest.php writes the Postgres SQL without a server and checks for ilike.

## What counts in a total is decided only in CountsInTotals
User decision 2026-12-20: archived, settled (is_closed) and voluntary expenses, parts of another expense, and those in an archived category ("archived is like deleted") are in no total, for normal and personal expenses. Use Expense/PersonalExpense/Income::countedFor($userId), voluntaryFor() and settledFor() for the numbers shown next to a total, and notCountedBecause() for the words; never write these filters in a controller. To add both lists use FinanceService::eachOnce(): a personal expense and its normal copy count once, under Personal. Voluntary has its own number, never in the total. A petrol fill that becomes an expense goes through FuelExpenseService::alreadyTyped() so a typed petrol expense is not doubled. The cash register is separate: settled and voluntary money did leave it. Covered by tests/Feature/SameTotalsTest.php.

## Categories, settings for everybody and tags each have one place
- Lists and rules of any category use UsableCategory: `Model::query()->usableBy($userId)` and `Model::usableRule($userId)`. Own and shared ones, plus those the person has entries in already (old entries must stay editable).
- `Setting` counts for everybody: a route that changes one needs `shared-settings.edit` (AccessService::SPECIAL) and its part of the page shows only with that tick. What is per person goes in `UserSetting`.
- Tags of expenses go through ExpenseClassificationService (names, nameOf, rule, whereTagged). Old words in the data (necessary, unwanted, discretionary) are read as the name they mean and never rewritten.
- A save of an expense, personal expense or income runs in one DB::transaction, also its photos, links and copies.

## Background lookups must not use up the messages of the next page
Found 2026-12-20: a fetch (the "last time" hint on the expense forms) between a save and the next page used up the flashed "Saved" message or the field errors, so the page showed nothing. Middleware KeepMessagesForThePage reflashes for GET requests made in the background (expectsJson or Sec-Fetch-Mode other than navigate). Keep it in the web group, and send Accept: application/json with every fetch. Covered by tests/Feature/KeepMessagesTest.php.
