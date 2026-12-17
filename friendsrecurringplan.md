# Plan: Friends & Splits, one-time people, recurring expenses, roles

Planned 2026-12-15. **All steps (1 to 6), the screen size fix (section 7) and the Finance Hub tabs are built.** Each family member's starting amount is typed in the app, on Family money. Clickable demo: [`friends-recurring-demo.html`](friends-recurring-demo.html) (open it in a browser; sample data only, nothing is saved). The demo shows what each page does. The real pages use the website's own design, colours and components.

## Order

| Step | Part | Migration |
|---|---|---|
| 1 | Friends & Splits, Credits and Debts as one uniform list that opens inside, with payments per entry and extra paid | `entry_payments` table |
| 2 | One-time person in a split | `friends.is_one_time` |
| 3 | GST Enter fix; description search; category tabs; category tree everywhere; one Actions button on every row | None |
| With step 4 | Screen size fix: every page looks right at 100% zoom on all laptops and desktops (section 7) | None |
| 4 | Duplicate; recurring found by the app (normal, family, income); Coming up; monthly payments on credits and debts | `recurring_marks` table, columns on both expense tables, `incomes` and `credit_debts` |
| 5 | Family money: balance per member and money moves | `family_moves` table, columns on `family_members` |
| 6 | Permissions by role and by person | `others` column, per-person tables |

Every step follows "The app grows with the data" below. One commit per step, each with tests. Migrations only add tables and columns, and the user runs them on production.

## Decisions made by the user

- The friends list shows name, status and total. Clicking a name opens a person page with the transactions one by one, each with its status.
- Each debt, credit or split opens **inside the list**, with its payments shown like today's Credits page. "Add payment" shows only while something is pending. Paying more than is left is saved and shown as **Extra paid**.
- The Daily Cash Register stays as it is, unless a payment is added to it.
- A one-time person has a tracked balance but stays out of the friends list. One click saves them as a friend.
- Add and Edit expense keep the current website form. New things are added inside it.
- Every row has one **Actions** button, and all its actions are in that menu. Both expense pages have the same actions.
- Both expense pages have category tabs: All, then one tab for each category.
- Permission changes take effect only after pressing **Save permissions**.
- Recurring is not on the Add form. The app finds repeats and suggests them, and only what the user accepts is tracked. The user can also add one by hand, or mark a row from its "⋯" menu. One that ends is stopped, not deleted.
- Every tracked item has a timing the user can change at any time, on both normal and family pages: Daily, Weekly, Monthly, Yearly, their own gap (for example every 2 weeks), or No fixed time.
- Daily items such as tea, coffee and bus are counted for the month, not compared one by one.
- Normal, family and income recurring are separate pages. One Coming up list shows what is due next.
- Nothing is removed from the two expense pages. The description search goes beside the Reset and Search / Filter buttons.
- In every credit and debt list, the type (Credit / Debt / Split) comes right after the name.
- The Add form shows the last amount and the change when the app knows the item. The reason for a change is optional.
- The category list is a full tree, open by default, with arrows to close one and a "Close all" button at the bottom.
- Family money shows each member's balance and how cash moves between members. Adding it to the user's normal Income is optional and set per person.
- Permissions are a table of checkboxes, for a role and for one person. Ready roles are Admin, Family member and Viewer, and the user can add roles with any name.

## The app grows with the data

Nothing on these pages is a fixed list. Each page is worked out from the entries that exist at that moment, so a new kind of data shows up by itself, without a code change.

**What changes by itself**

| When this comes in | The app does this |
|---|---|
| A new category or subcategory | It gets its own tab, its place in the tree and its totals from the first entry |
| A new payment method | It appears in the Method filter and the payment card |
| A new family member | They get a row in Family money, and appear in Done by, Done to and Who gave whom |
| A new friend or one-time person | They appear in the lists and balances |
| An expense or income that starts to repeat | It is suggested as recurring, with its timing |
| The timing changes, for example monthly becomes every 2 months | The app asks: "This now comes about every 60 days. Change it?" |
| The amount changes | The new amount becomes the last amount, and the change is shown |
| Entries stop coming | The app asks "Still running?" |
| A description is written a little differently, for example "Airtel recharge" and "Airtel recharge 349" | The app asks if they are the same item, and remembers the answer |
| A new page is added to the app | It gets its row in the permission table, with every box off except for Admin |

**Coming up** is worked out again after every entry:
- Next date: the last date plus the item's timing. If the user's real dates keep falling on another day, the expected day follows them.
- Expected amount: the last amount for items with a steady price (rent, recharge). For items that go up and down (electricity, vegetables), the middle value of the last few, shown as "about".
- It covers expenses, family expenses, income, and monthly credit and debt payments. Another kind of entry can join by giving a name, date, amount and link.
- With too few entries it says "Not enough entries yet" and does not guess.

**Who decides**
- The app suggests and the user decides. It never adds, changes, stops or deletes an entry by itself.
- The user's answer always wins. A timing, name or category set by the user is not changed back, and a refused suggestion does not return. A real change later is shown as a new question.
- Each suggestion says why, for example "6 times, about every 7 days".

**How it is built**
- The limits, such as how many entries are needed and how many days count as weekly, are in one config file, so they can be adjusted in one place.
- One service finds the repeats and one works out Coming up. Normal, family and income all use the same two, so they behave the same.
- Results are calculated from the entries when the page opens. Only the user's decisions are saved. Editing or deleting an old entry therefore corrects everything.
- These are plain date and amount rules on the user's own data. No data is sent to an outside service.
- The app reads only the entries needed: the last 24 months for finding repeats, and the full history only when one item is opened.

**Tests:** a new category, method or member appears without a code change; a changed timing raises the question; the user's choice is kept after new entries; an edited or deleted entry corrects the next date; the same data gives the same result on MySQL and Postgres.

## 1. Friends & Splits, Credits, Debts

**Today:** `friends/index.blade.php` shows one large card per person with everything inside, and only the last 5 splits. `credits/index.blade.php` has the add form on top of the list and up to seven actions on each row. A friend or a settlement cannot be edited or deleted.

**New**
- People list: Name, Status (Owes me / I owe / Settled), Entries, Total amount, Actions (Settle, Open, Edit, Delete). It has status filters and a name search.
- `friends.show` person page: all splits, credits and debts with Date, Type, Description, Amount, Paid, Left and Status (Open / Part paid / Settled / Extra paid). Each line opens in place.
- Credits, Debts and Splits use the same list, so they look and work the same. There the columns start with Date, Name, Type, Description.
- The opened line reuses `credits/_payments.blade.php`: note, Original / Paid / Left boxes, each payment with "Register as expense" or "Add as income" (or the link to the record already made), Edit and Delete, and the Add payment form.
- Today's long row of links becomes two menus and two buttons. Nothing is removed:
  - **Settle:** paid in full, settle with a discount, settle without paying.
  - **File as:** normal expense, personal expense, income.
  - **Edit** and **Delete**.
- New routes: `friends.show`, `friends.edit`, `friends.update`, `friends.destroy`, and store, update and delete for payments. A person with records cannot be deleted.

**Payments per entry**
- "Settle" on a person lists all open entries, each with its own amount box, and shows who pays whom in total.
- Credits and debts keep using `credit_debt_payments`. Splits have no payments today, so they get `entry_payments` (`friend_split_id`, `amount`, `paid_on`, `payment_method`, `notes`, `in_register`).
- A split payment is not an income or an expense, because the bill already counts only my share. It can be added to the Daily Cash Register instead, as its own line. Off by default. A test proves that days without it keep exactly today's figures.
- Old settlements were saved per person, not per entry. They stay untouched and still count in the balance. The person page shows them as "Earlier settlement", and the user can assign one to an entry.

**Extra paid**
- Today `CreditDebtController::addPayment()` refuses more than the remaining amount. It will accept it, and the form says before saving how much is extra.
- The extra counts in the balance the other way: ₹10 extra on a credit means the friend owes me ₹10. `CreditDebt::remaining()` stays at 0 or more, and a new `extraPaid()` gives the rest.
- "Got ₹10 back" or "Gave ₹10 back" records the return as a negative payment, and the entry becomes Settled.
- `FriendBalanceService::forFriend()` stays the only source of the total, and a test covers extra paid and returned.
- Only the amount owed can be filed as an expense or income. The limit in `alreadyExpensedError()` and `alreadyIncomeError()` stays, so the extra part is not counted as spending.

**Keep:** every delete still asks first through `CreditDebtUnlinkService` and `x-link-choice-dialog`. A split that belongs to an expense is still edited from that expense.

## 2. One-time person

- The person is saved in `friends` with `is_one_time = true`, so splits, balances and settlements work without new logic.
- They are left out of every friend dropdown and appear under the "One-time" filter. The totals at the top include them, shown separately.
- The split row gets "Add one-time person" and "Already paid me".
- `ExpenseController` checks the payer against saved friends in several places. The one-time person is created in the same transaction as the expense, so a failed save leaves nobody behind.

## 3. Expense pages and the Add form

**GST and Enter (fix):** the GST box comes after Description in `expense-form.blade.php`, so `focusNextField` jumps from GST to Category and skips Description. New order: Alt+X opens GST, Enter goes to Description, Enter goes to Category. Shift+Enter goes back the same way. The same component serves the normal and personal forms, so both are fixed together. Add the check to `tests/Browser/expense_forms_test.py`.

**Same form for both:** every improvement goes into the shared component, so Add expense and Add personal expense stay the same.

**Category tree and search**

- **Cause:** `select[data-category-picker]` in `app.js` splits the list in two, so the expense filters, Quick Add and the Credits form show main categories only. The Add expense form already lists subcategories, but names the parent only while searching.
- **Fix:** one tree list for all of them, built into the shared searchable list. It still opens below its field. Closed categories are remembered in the browser.
- **Search box:** it sits to the left of Reset in the filter card and works together with the other filters. The cards, Active / Archived / Unlogged tabs, Open & settled, filters and grouping all stay.
- **Search:** add `search` on `description` to `ExpenseController@index` and `PersonalExpenseController@index`, applied to both the rows and the totals. This also fixes the links from Credits to Expenses, which already send `search` but are ignored today. Use `LOWER(description) LIKE ?` so MySQL and Postgres give the same results.
- **Per person:** Expenses results show each split friend's current balance. Personal Expenses results show Given and Taken for each family member in them.

**Category tabs** (normal and personal)
- They sit in the empty space beside the total, above the list: **All**, then one tab for each main category, with its count and amount. The highest amount comes first.
- Clicking a category shows only its expenses and its total, and opens a second line of tabs for its subcategories.
- The tabs follow the filters, search, Active / Archived tab and Open & settled. Only categories with entries are shown.
- Totals are counted on the server for all pages of results, not only the rows on the screen. The choice stays in the page address, so Back and page 2 keep it.
- On desktop the tabs wrap to more lines. On phone they are one line that scrolls sideways.

**One Actions button on every row**
- Expense menu: Settle (or Reopen), Duplicate, Edit, Recurring, Money back, Archive, Delete. Personal rows also have "Also record as normal expense". Delete is last and red.
- Grouped expenses: Add to group, Rename, Details, Ungroup. Archived rows: Restore and Delete.
- The same button is used on friends, recurring and family money rows. A row with a single action keeps a plain button.
- It works with the keyboard: Enter opens it, the arrows move, Esc closes it.
- The other columns stay: Group tick box, Date, Description, Category, Amount, Method, Paid by.

## 4. Duplicate and recurring

**Duplicate** (row action) opens the Add form filled in, with today's date and the description selected. It does not copy the receipt, splits, credit link, change or refund, or the Settled state.

**How the app finds repeats**
- It groups entries of one book by description, ignoring capital letters, month names and years, so "Broadband bill, November" and "Broadband bill, December" are the same item.
- The middle value of the gaps between dates gives the timing:

| Usual gap | Timing | Needed before it is suggested |
|---|---|---|
| Up to 4 days | Daily | 6 entries |
| 5 to 9 days | Weekly | 3 entries |
| 26 to 35 days | Monthly | 2 entries |
| 350 to 380 days | Yearly | 2 entries |
| Anything else | Every N days | 3 entries |

- Suggestions appear under "Found by the app" with the timing filled in. The user presses **Track**, **Edit** (name, category, timing, usual amount, next date) or **Not recurring**. A refused item is not suggested again, but can still be added by hand.
- The same Edit form is on every tracked item, found or added. Each one also has **Stop** and **Delete**.
- Yearly items can be marked by hand after the first entry, because the app needs two years to find them.

**Timing:** a list on every tracked row. Changing it moves the item to the right group at once. It works the same on the normal, family and income pages.

| Group | What it shows |
|---|---|
| Daily, No fixed time | Times this month, total this month, total for the same days last month, change |
| Weekly, Monthly, Yearly, own gap | Last date, amount, change, small trend line, next date (late / today / in N days) |

**Adding one by hand:** "Add recurring" on each page asks for the name, category, what repeats, timing, usual amount (optional) and next date. It works before the first entry exists. Later entries with the same description join it by themselves.

**When something stops**
- **Stop** asks for the date and an optional reason. The item moves to a **Stopped** group with its history. It leaves the totals and Coming up. Its entries are not changed.
- The app asks "Still running?" when nothing is entered for one whole extra turn (for daily items, 10 days). The answers are **Still running** and **It stopped**. The app never stops an item by itself.
- **Start again** brings it back with a new next date. If a stopped item is entered again, it shows "Entered again on …".
- **Delete** removes only the tracking, after asking. The entries stay. The app does not suggest the item again.

**Pages**
- **Recurring** (normal), **Family recurring** (personal) and **Recurring income** are never added together.
- Clicking a name opens its history with a chart: each amount, or each month's total for daily items.
- **Coming up** lists the next month by date: timed items, expected income and monthly payments. It shows "To pay, about" and "To receive, about". It is worked out each time and saves nothing.
- **Pause** (until a day, or until resumed), **Resume**, **Skip next time** and **Undo skip** were added on 2026-12-17. A paused item is in its own group and leaves the totals and Coming up.
- **Predictions** on Coming up (added 2026-12-17): name, amount, date and category of something expected. It counts nowhere until "Make it real", which opens the Add form filled in so anything can be changed before saving.
- **Finance Hub** (2026-12-17) has three tabs: All, Personal expenses, Normal expenses. Each has a month picker, the change against last month, Needs attention, the next 5 of Coming up, top categories and the biggest and latest expenses.
- The app never creates an expense or income by itself. "Add again" opens the form filled in.

**Monthly payments:** an open credit or debt can have an amount and a day for each month. It shows "3 of 6 paid" and the next date, and appears in Coming up. Payments are added as usual.

**Add form:** nothing new to fill in. When the description or category matches a tracked item, it shows the last amount, the change and an optional reason. For daily items it shows only how many times and how much this month.

**Data**
- `recurring_marks`: `user_id`, `book` (normal / personal / income), `match` (item / category), `category_id` or `personal_category_id`, `name`, `match_key`, `every_count`, `every_unit` (day / week / month / year; empty for No fixed time), `usual_amount`, `next_date`, `set_by_user` (timing chosen by the user), `asked_on`, `stopped_on`, `stop_reason` (all nullable), `status` (tracked / stopped / refused).
- `expenses`, `personal_expenses` and `incomes`: `recurring_mark_id` (nullable). Both expense tables also get `amount_change_note` (nullable).
- `credit_debts`: `monthly_amount` and `monthly_day` (nullable).

**Rules**
- A linked entry stays linked when its description changes. Otherwise the description decides, then a category mark. An item wins over a category.
- A category with different bills under it (Recharge → Mobile, TV, Internet) asks timing and usual amount for each subcategory, not once for the whole category. Each one gets its own due date and stop.
- A category mark covers its subcategories. Two phone numbers in one category should be two items, or their amounts are compared with each other.
- The change is calculated, never saved, so editing an old amount stays correct. It compares the full bill, not only my share.
- Archived, deleted and voluntary entries are left out.
- Month ends are kept safe: a monthly item on the 31st is due on the 30th or 28th in shorter months.

## 5. Family money

This takes the family transfers part out of the suspended Phase 3B. The rest of Phases 3 to 5 (accounts, credit cards, shop, personal income) stays suspended.

**Money in hand per member:** started with + money taken − money given − spent
- **Taken** and **Given** are cash moves between members, for example Dad → Mom, Mom → Dad, Grandpa → Me.
- **Spent** is what the member paid in Personal Expenses (`done_by`), for anyone.
- "Outside" as the giver covers salary or pension coming into the family.
- Members come from `family_members`. "Family (all)" can be spent for, but holds no money.

**Pages**
- Balance: one row per member with Started with, Money taken (from whom), Money given (to whom), Spent and **Money in hand**. Clicking a name lists every move with the money in hand after it.
- Money moves: Given by → Taken by, with Edit, Delete and "Give back", which tracks how much is not returned yet.
- Who gave whom: a table of givers against takers with totals.
- Settings: for each member, "Add to my Income" when they give me money, and "Add to my Expenses" when I give them money.

**Data**
- `family_moves`: `user_id`, `date`, `from_member_id`, `to_member_id`, `is_from_outside`, `amount`, `payment_method`, `notes`, `returns_move_id`, `income_id`, `expense_id`. An empty member means Me.
- `family_members`: `opening_balance`, `opening_as_of`, `add_to_income`, `add_to_expense`.

**Rules**
- A move is not an income or an expense unless its tick is on. The person's setting only fills in the tick. Editing or deleting the move updates or removes the linked record.
- A money move that is not linked never touches the Daily Cash Register.
- Each member's balance starts at their starting amount and date. Expenses and moves before that date are not counted, so old entries do not make a wrong balance.
- `done_by` is saved as text today. New entries also save the member, and old ones are matched by exact name. Names that match nobody are listed so the user can fix them.

## 6. Roles and permissions

**Built on 17 Dec 2026, both parts.** Settings, Users & roles, Permissions. Every route needs a tick of its page. Another person's records open with "Records of" at the top of a page, one person at a time, starting on Mine.

**Before:** roles and permissions existed, but most finance routes did not check them. The Settings screen could add a user, but had no permission table.

**New screen:** a table of checkboxes with two tabs.
- Rows are the pages. Columns are View, Create, Edit and Delete for **Own records**, the same four for **Other people's records**, and an All box.
- **By role** sets the ticks for everyone with that role.
- **By person** shows one person's role ticks, and any box can be changed for that person only. Changed boxes are highlighted, and "Reset to role" removes them.
- "Other people they can reach" is Everyone or chosen people, set for each person. This covers someone who looks after one other person's records.
- **Save permissions** and **Cancel changes** stay visible at the bottom. Nothing changes for anyone until Save, including new, renamed and deleted roles. Leaving the page with unsaved changes asks first.
- Ticking Create, Edit or Delete also ticks View. Unticking View clears the other three.

**Data**
- `permission_role.others` (boolean): off is own records, on is other people's records. Existing rows stay own.
- `permission_user`: `permission_id`, `user_id`, `others`, `allowed`. A row here wins over the role.
- `user_access`: the people a user can reach, and `users.can_reach_everyone`.

Ready roles: **Admin** (everything, locked), **Family member** (own records; today's `User` role with a new display name) and **Viewer** (view only). The user can add a role with any name: choose a role to copy from, then change any tick. Ticks can also be copied into an existing role later. The original role is not changed. Roles can be renamed or deleted. A role that someone still has cannot be deleted. The last Admin cannot be removed or given a lower role.

**Build in two parts**
1. **6a:** the screen, the permission check on every route, and hidden buttons. Records stay own-only.
2. **6b:** other people's records, one page at a time, through one shared query helper. Those pages get a person filter that starts on "Mine", so totals never mix people by accident.

Tests for every page: no tick gives 403, an own-only user cannot open another person's record by its URL, reach stops at the chosen people, and a person's own change wins over the role.

## 7. Right size on every laptop and desktop

Noted 2026-12-16. **Built with step 4 on 2026-12-17**, with the sizes in the table below.

**Goal:** at 100% browser zoom, every page looks right on any laptop or desktop, from a small laptop to a large monitor. Nobody should need to zoom out. This is not a fix for one laptop only.

**Problem:** at 100% zoom everything is too large and little fits on the screen. It went unnoticed because the app was being used at 75% zoom.

**Cause**
- `resources/css/app.css` sets the base font to 17px on every screen (the browser default is 16px). The sidebar, spacing, buttons and most text are sized from it. The theme also makes the `text-xs` to `text-2xl` sizes larger than Tailwind's defaults.
- Windows scaling and text size leave the page less room than the screen's resolution suggests. The laptop where this was found is 1920×1080, but the page gets only about 1371×600 CSS pixels.

**Planned fix**
- The base font follows the width the page really gets, so scaling, text size and browser zoom are all covered. Starting sizes, to be adjusted after looking at the pages:

| Page width (CSS px) | Typical screen | Base font |
|---|---|---|
| Below 1024 | Phone, tablet | 17px, as today |
| 1024 to 1439 | Small laptop, or a laptop with Windows scaling | 14px |
| 1440 to 1919 | Larger laptop, normal monitor | 15px |
| 1920 and wider | Large monitor | 16px |

- The content width is limited by `max-w-7xl`, which shrinks with the base font. On wide monitors, let lists and tables use more of the width so there are no large empty sides. Keep forms at a comfortable reading width.
- Low screens (about 600px high) matter as much as narrow ones: the header, the sidebar and the form save bar must leave enough room for the page.
- Change the base font, not CSS `zoom`, which can put dropdowns and menus in the wrong place.
- Text with a fixed size in px (such as `text-[10px]`, `text-[11px]` and the Add forms) does not change with the base font. Check that it still looks right beside the other text, and that no text becomes too small to read.

**Check**
- Every sidebar page and Add form at 1024×768, 1280×720, 1366×768, 1371×600, 1440×900, 1536×864, 1920×1080 and 2560×1440, with before and after screenshots.
- Nothing overflows sideways, buttons do not wrap badly, and menus and dropdowns open in the right place.
- Just below and above each width in the table, the page does not jump or break.
- Browser zoom from 75% to 125% still works.
- Phone and tablet pages stay the same.
- Add these sizes to the browser tests, so later pages are checked too.

## Added on 17 Dec 2026 (built)

- **Bill paid by several people** (personal): what each gave and got back. My own part is an adjustment, also a normal expense, or only saved; Settings, My choices decides whether it asks.
- **Approximation:** expenses with an amount that is not exact, normal or personal. They count as "Approx" until made real as normal or personal; approx, actual and difference are kept.
- **Food & Snacks:** All, Normal and Personal. Personal food makes a personal expense.
- **Limits:** month, week and day for normal expenses, per person. They warn, never block.
- **Savings goals:** target, date, what is left and how much to save a month.

## Please confirm before building

**Starting amounts:** each family member's balance needs the amount they have on the day this goes live. Without it their money in hand starts at ₹0.
