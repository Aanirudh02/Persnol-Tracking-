# Plan: Friends & Splits, one-time people, recurring expenses, roles

Planned 2026-12-15. **Nothing is built yet.** Clickable demo: [`friends-recurring-demo.html`](friends-recurring-demo.html) (open it in a browser; sample data only, nothing is saved).

## Order

| Step | Part | Migration |
|---|---|---|
| 1 | Friends & Splits, Credits and Debts as one uniform list, person page, payments per entry | `entry_payments` table |
| 2 | One-time person in a split | `friends.is_one_time` |
| 3 | Category tree everywhere; description search on both expense pages; Family balance page | None |
| 4 | Duplicate, recurring marks, last amount, Recurring page | `recurring_marks` table, columns on both expense tables |
| 5 | Roles and permissions table | `permission_role.scope`, picked-people table |

One commit per step, each with tests. Migrations only add tables and columns, and the user runs them on production.

## Decisions made by the user

- The friends list shows name, status and total. Clicking a name opens a person page with the transactions one by one, each with its status.
- A one-time person has a tracked balance but stays out of the friends list. One click saves them as a friend.
- A payment is entered on one chosen debt, credit or split, because one friend can have several open at once.
- The Daily Cash Register stays as it is. Each payment offers "Add this money to it", off by default.
- Personal Expenses show each family member's balance as Given by / Taken by.
- Recurring is only what the user marks: one item, or a whole category. Nothing is guessed.
- The Add form shows the last amount and the change. The reason for a change is optional.
- The category list is a full tree, open by default, with arrows to close one and a "Close all" button at the bottom.
- Each role sets View, Create, Edit and Delete per page to None, Own, Picked or Full. "Picked" covers the user's "one person manager".

## 1. Friends & Splits, Credits, Debts

**Today:** `friends/index.blade.php` shows one large card per person with everything inside, and only the last 5 splits. `credits/index.blade.php` has the add form on top of the list and up to seven actions on each row. A friend or a settlement cannot be edited or deleted.

**New**
- People list: Name, Status (Owes me / I owe / Settled), Entries, Total amount, Actions (Settle, Open, Edit, Delete). It has status filters and a name search.
- `friends.show` person page: all splits, credits, debts and settlements, with Date, Description, Type, Amount, Left, Status (Open / Part paid / Settled) and Actions.
- Credits and Debts use the same table. Add and Edit become `.xf` pages. Today's less common actions (file as expense or income, settle with discount, no-pay settle) move to the credit's own page. None is removed.
- New routes: `friends.show`, `friends.edit`, `friends.update`, `friends.destroy`, and store, update and delete for payments. A person with records cannot be deleted.

**Payments per entry**
- Clicking a debt, credit or split opens it, with Amount, Paid, Left and its payments. "Receive" or "Pay" adds a payment to that entry only.
- "Settle" on a person lists all open entries, each with its own amount box, and shows who pays whom in total. "Fill all" fills every box.
- Credits and debts keep using `credit_debt_payments`. Splits have no payments today, so they get `entry_payments` (`friend_split_id`, `amount`, `paid_on`, `payment_method`, `notes`).
- Old settlements were saved per person, not per entry. They stay untouched and still count in the balance. The person page shows them as "Earlier settlement", and the user can assign one to an entry. Nothing is assigned automatically.
- `FriendBalanceService::forFriend()` stays the only source of the total. A test checks that open entries less unassigned settlements equal it.

**Daily Cash Register option.** Each payment has "Do not change it (as now)" or "Add this money to it", saved as `in_register` (off by default, and off for all old payments). When on, `DailyRegisterService` adds it on the payment date as its own line, never as income or expense. A payment already filed as an income or expense cannot also be added, because it would count twice. A test proves that days without the option keep exactly today's figures.

**Keep:** every delete still asks first through `CreditDebtUnlinkService` and `x-link-choice-dialog`. A split that belongs to an expense is still edited from that expense.

## 2. One-time person

- The person is saved in `friends` with `is_one_time = true`, so splits, balances and settlements work without new logic.
- They are left out of every friend dropdown and appear under the "One-time" filter. The totals at the top include them, shown separately.
- The split row gets "Add one-time person" and "Already paid me".
- `ExpenseController` checks the payer against saved friends in several places. The one-time person is created in the same transaction as the expense, so a failed save leaves nobody behind.

## 3. Category tree and search

- **Cause:** `select[data-category-picker]` in `app.js` splits the list in two, so the expense filters, Quick Add and the Credits form show main categories only. The Add expense form already lists subcategories, but names the parent only while searching.
- **Fix:** one tree list for all of them, built into the shared searchable list. It still opens below its field. Closed categories are remembered in the browser.
- **Search:** add `search` on `description` to `ExpenseController@index` and `PersonalExpenseController@index`, applied to both the rows and the totals. This also fixes the links from Credits to Expenses, which already send `search` but are ignored today. Use `LOWER(description) LIKE ?` so MySQL and Postgres give the same results.
- **Per person:** Expenses results show each split friend's current balance. Personal Expenses results show Given and Taken for each family member in them.

**Family balance page** (normal friends are not part of it)
- One row per family member, plus Me and Family (all): Given by them, Taken by them, Balance, Own spending. Clicking a name lists the entries with Given by and Taken by.
- Given is what they paid for someone else (`done_by`). Taken is what was spent for them (`done_to`). Balance is Given less Taken, shown as "gave more" or "took more". Own spending does not change it.
- Money spent for Family (all) stays on its own row and is not divided between members.
- The names come from `family_members`. Old entries store names as text, so they are matched by exact name; names that do not match are listed as "Other names", not dropped. An empty `done_by` or `done_to` counts as Me, as the current filters do.
- It uses existing personal expenses only, and is not a credit or a debt. Cash handed over without a purchase is the Family transfers part of Phase 3B, which is still suspended.

## 4. Duplicate and recurring

**Duplicate** (row action) opens the Add form filled in, with today's date and the description selected. It does not copy the receipt, splits, credit link, change or refund, or the Settled state.

**Data**
- `recurring_marks`: `user_id`, `book` (normal / personal), `match` (item / category), `category_id` or `personal_category_id`, `name`, `is_active`.
- `expenses` and `personal_expenses`: `recurring_mark_id` (nullable) and `amount_change_note` (nullable).

**Rules**
- An item keeps its mark when duplicated, even if the description changes. A category mark covers every expense in that category and its subcategories. If both apply, the item wins.
- Two phone numbers in one category should be marked as two items. Otherwise their amounts are compared with each other.
- The change is calculated, never saved, so editing an old amount stays correct. It compares the full bill, not only my share.
- Archived, deleted and voluntary expenses are left out.

**Recurring page:** tabs All / Normal / Personal, with last amount, change, small trend line, next expected date (average gap) and "Add again". Clicking a name shows the chart and the history with reasons. The app never creates an expense by itself.

## 5. Roles and permissions

**Today:** roles and permissions exist, but most finance routes do not check them, and `isAdmin()` is the only strong check. The Settings screen can add a user, but has no permission table.

**New**
- `permission_role.scope`: `own`, `picked` or `full`. No row means None.
- `user_access`: which people a user with "Picked" may reach.
- Starting roles: **Main Admin** (all Full, locked), **Manager** (the people picked for them), **Member** (own), **Viewer** (view only, own and picked). New roles can be added by copying one.
- Create, Edit and Delete can never be wider than View.
- The last Main Admin cannot be removed or given a lower role.

**Build in two parts**
1. **5a:** the table, the permission check on every route, and hidden buttons. Records stay own-only.
2. **5b:** Picked and Full, one module at a time, through one shared query helper. Pages that show other people's records get a person filter that starts on "Mine", so totals never mix people by accident.

Tests for every module: None gives 403, Own cannot open another user's record by its URL, and Picked stops at the picked people.

## Please confirm before building

**Cash given inside the family without a purchase** (for example, Dad gives me ₹1,000): the Family balance page does not include it. Adding it means resuming the Family transfers part of Phase 3B.
