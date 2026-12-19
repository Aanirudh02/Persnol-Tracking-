# Personal Finance, Vehicles & Bills Plan — LifeTracker

Plan agreed 2026-12-06; Phases 3 and 4 revised 2026-12-06; Phases 4 and 5 revised 2026-12-12. Progress is tracked in [`progress.md`](progress.md). Built phase by phase: each phase is one commit pushed to `main`, and each phase ends with a data-safety check.

> **⏸ SUSPENDED (2026-12-12):** Phases 3A, 3B, Shop, 4 and 5 are on hold as over-engineering for now. **Resume only when the owner says so.** The designs below are kept for reference. Overall chart: [`plan-flow.html`](plan-flow.html); clickable demo: [`plan-demo.html`](plan-demo.html). The one small piece worth considering on its own is **Self transfer** (ATM withdrawal, cash deposit, credit card bill payment: never income or expense).

**Ground rule:** every change is additive. New columns are optional or have a default, and new screens are separate. Normal expenses, the Daily Cash Register (`DailyRegisterService`) and the income tally keep working exactly as before.

**Data-safety check at the end of each phase:**
1. Run the full test suite.
2. Confirm the migrations only add tables or columns.
3. Make any data fix change only the rows it targets, back up the originals to `audit_logs`, and be reversible with `down()`.
4. Confirm existing totals are unchanged.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | "Other" text box, Family (all), multiple photos | ✅ Done (`258bd53`) |
| 2 | Vehicle types and on/off, petrol/odometer tabs, fuel from expense | ✅ Done (`930b697`) |
| 2.5a | Subcategories for normal and personal expenses; move a category under another | ✅ Done (`df08793`) |
| 2.5b | Money back: change received, given back, refund, paid back (with a pending list) | ✅ Done (not deployed) |
| 3A | Accounts (main + personal), UPI apps, credit cards, Cards & Dues, "By account" register | ⏸ Suspended |
| 3B | Personal income and tally, family transfers, personal register per person, People Ledger | ⏸ Suspended |
| 4 | Notes in sections shown as tabs (My Day diary, Normal notes, your own); text in the database, JSON download | ✅ Built 2026-12-19 in a simple form (no JSON download) |
| 5 | Daily To-Do: Done / Postponed / Left out, morning review, repeating tasks | ✅ Built 2026-12-19 in a minimal form: High/Low, end date, done or not done. The rest stays suspended |
| Shop | Shop page: lists → tick while buying → bill now or on the shop's tab (replaces Bills) | ⏸ Suspended |
| — | Sort order for statements and lists | 💬 To discuss (see `progress.md`) |

**After deploying Phases 1–2:**
- Run `php artisan migrate`. Three migrations run: the `attachments` table, the new `vehicles` columns, and the petrol backfill.
- On the Vehicles page, change the type of any vehicle that isn't a scooty. Existing vehicles start as "Scooty".

---

## Phase 1 — Small changes that apply everywhere ✅

### 1. "Other" opens a text box (all saving forms)
- Picking "Other" in any dropdown of a POST form shows an optional text box under it. Leave it empty to keep "Other".
- **Category dropdowns:** the typed name reuses the category with that name, or creates it.
- **Other dropdowns** (payment method, income source, done by/to): the typed text is saved. Tick **"Add to list"** to also save it as a choice: a lookup option, or a family member for done by/to. Choices can then be managed in Settings.
- **How it works:** the browser part is in `resources/js/app.js`. On the server, `App\Http\Middleware\ResolveOtherChoices` swaps "Other" for the typed value before the controller runs, so each form keeps its own validation.
- **Edit forms** keep a typed value that isn't in the list (`data-current`).

### 2. Personal expense "Done to"
- "Done to" adds **Family (all)** and **Other**. "Done by" adds **Other**. The filter supports Family (all).

### 3. Multiple photos and a gallery
- **New `attachments` table**, shared by any kind of record. Expenses, personal expenses and odometer readings use it.
- **Older photos stay:** the existing `receipt_image` / `odometer_image` column is kept and shown as the first photo.
- **Gallery:** "📷 N photos" opens the image viewer as a gallery, with arrows, ← / → keys and a counter.
- **Editing:** add more photos or tick saved ones to remove them.

---

## Phase 2 — Vehicles, petrol and odometer ✅

### 4. Vehicle type and on/off switch
- **New columns on `vehicles`:**
  - `vehicle_type`: scooty, bike or car. Existing vehicles start as scooty.
  - `is_active`: defaults to on.
- **"Make inactive":** the vehicle leaves the add forms but keeps its history. `Vehicle::defaultFor()` prefers active vehicles.

### 5. Tabs on the Petrol and Odometer pages
- **Two rows of tabs:**
  - **Type:** All, Scooty, Bike, Car
  - **Vehicle:** one tab per vehicle, showing the name and registration number
- Petrol totals follow the selected tab. Shared component: `<x-vehicle-tabs>`.
- A new petrol entry starts with the default vehicle selected.
- **Data fix:** petrol entries with no vehicle are assigned to TVS Pep+ (else the default vehicle, else the oldest). Each change is backed up to `audit_logs`, and `down()` reverses it.

### 6. Linking petrol and expenses
- **From petrol to expense:** already existed ("add as expense" and "link expense").
- **From expense to petrol (new):** a Petrol/Fuel category expense shows **"Also log this fill in Petrol"** (vehicle, litres, odometer, petrol bunk). It creates the linked petrol entry in the same save.

### 7. Odometer
- The same Type and Vehicle tabs. Several photos per reading.

**Side fix:** `PetrolController::store` now uses `DailyRecord::forUserOnDate`.

---

## Phase 2.5 — Subcategories and money that comes back (agreed 2026-12-11, before 3A)

**Decisions (2026-12-11):** Q3 = A (subcategories come along beside), Q4 = A (same items, new names), scope = Change received, Given back, Refund and **Paid back for an expense** (with a "To be paid back" pending list), income #47 gets a one-time fix. Converting the old "Friend Returned Money" incomes (#11, #37, #38) is optional, through the Fix old entries screen. Delivery: **2.5a** Subcategories, then **2.5b** Money back, one commit each with a data-safety check.

**Applies to normal and personal expenses alike** (your answers 1 and 12): the same form, the same rules and the same screens on both sides.

### A. Subcategories (normal and personal expense categories)
- **One level only:** Category → Subcategory (for example Family → Medicines). Your answer: more levels would be harder to keep tidy.
- **The subcategory is optional.** Out of 10 College expenses, 3 can sit on "College" itself and 4 on "College → Notes". The form shows a subcategory list after you pick a category, with "Other" to type a new one.
- **How it is stored:** one optional `parent_id` column on `expense_categories` and on `personal_expense_categories`. An expense keeps a single `category_id`, pointing to the subcategory when one is chosen.
- **Move, not merge (answer 6).** **Move under…** makes a main category a subcategory of another one. **Make main category** does the reverse. Only the moved category's `parent_id` changes. **No expense row is rewritten**, so a move applies everywhere at once and can be undone.
- **Warning before a move:** "*Shopping* has 42 expenses (₹12,340), 2 subcategories and 2 saved statements. It will become *Family → Shopping*. Totals, filters, statements and the tally will count it under Family." Confirm, audit log, Undo.
- **Totals:** breakdowns total by main category, with a line for each subcategory and one for "(Family itself)". Filtering by a main category includes its subcategories.
- Personal "Me" and system categories (Credits & Debts, Family Transfer) cannot be moved under another category.

**Q3: a category that already has subcategories is moved.** Example: *Shopping* (with *Clothes* and *Groceries*) is moved under *Family*.

| Option | Result | Note |
| --- | --- | --- |
| **A. Bring them along, side by side (recommended)** | Family → Shopping, Family → Clothes, Family → Groceries | Nothing is lost; the warning lists all 3. Rename later if needed. |
| B. Its subcategories become main categories | Family → Shopping; Clothes and Groceries become main categories | Keeps them separate from Family |
| C. Block the move | "Move or make main Clothes and Groceries first" | Safest, but more clicks |

**Q4: saved statements after a move.** Statements find their items again from the categories they were made with (`category_ids`). Example: a "Family" statement for November, and *Shopping* is then moved under Family.

| Option | The Family statement | Total |
| --- | --- | --- |
| **A. Same items, new names (recommended)** | Keeps exactly the items it had; Shopping items in it show as "Family → Shopping" | Never changes |
| B. Follow the move | Now also picks up all Shopping expenses | Grows, with a "changed after a category move" note |
| C. Frozen | Items and names exactly as when taken (names saved with the statement) | Never changes |

New statements: choosing a main category includes its subcategories.

### B. Money that comes back (not expense, not income)

**Your 7 Dec purchase, as recorded today:** a group "Note and pen for college (270)" with Cash ₹300 + UPI ₹30 = ₹330, and an income "Change" Cash ₹50.
- The cash register is **right**: Cash −₹300 + ₹50 = −₹250, UPI −₹30.
- Expenses are **₹50 too high** ("Your spend" ₹330), and income is **₹50 too high**, because change is not earnings. The ₹50 income could also be tallied against other expenses.
- The numbers give a real cost of 300 + 30 − 50 = **₹280**, not ₹270 (to confirm).

**The new way ("original cost", your request):** the expense amount is always the **real cost**. On the form, **Paid with** lists the methods, and each can have **Change received**:

```
Note and pen for college          Cost ₹280
  UPI    ₹30
  Cash   gave ₹300 · change ₹50 → ₹250
```
- Expense ₹280, no "Change" income.
- **Register (answer 9):** the day shows the change: "Cash: Note and pen −₹300, change +₹50 = −₹250". The closing is the same as today.
- It also works on a group: the Cash ₹300 entry gets "change ₹50" and the group shows Total ₹280, Breakdown UPI ₹30 · Cash ₹250 (gave ₹300).
- If the change comes back by another method (gave cash, shop GPays ₹30 back), the register shows Cash −₹300 and GPay +₹30.

**Cases and what is in 2.5 (answer 11, recommended):**

| Case | In 2.5? | How |
| --- | --- | --- |
| 1. **Given back** (got ₹50, spent ₹30, returned ₹20) | ✅ | Button on the income; income shows ₹50 − ₹20 = ₹30 net; tally needs ₹30; register −₹20 on the day returned |
| 2. **Change received** (7 Dec purchase) | ✅ | As above |
| 4. **Refund** later (returned item, online refund) | ✅ | Refund on the expense, dated the refund day: expense net drops, register +amount that day, not income |
| 6. **Paid back for an expense** (friend pays back the xerox, company pays back via Sanjeev bro) | ✅ | "Paid back" line on the expense (kind `paid_back`, with who paid). Not income; expense net drops; register +amount that day. Optional **To be paid back by …** on an expense, with a **Waiting to be paid back** list. A friend's share of a split expense keeps using Friend splits. |
| 3. **Change pending** (shop gives it next time) | ⏸ 3A | Fits Dues (shop tabs) in 3A. Today's Credits & Debts records a recovery as income, which is wrong for change |
| 5. **Swap** (cash for GPay) | ⏸ 3A | A `money_transfer` between accounts |

"Given back" on personal expenses arrives with personal income in 3B. Everything else is the same for normal and personal from 2.5.

**Storage (proposed):**
- On `expenses` and `personal_expenses`: optional `change_received` and `change_method`. `amount` stays the real cost, so every existing total keeps working.
- One new table `money_backs` (kind: `given_back`, `refund` or `paid_back`; linked to an income, expense or personal expense; amount, method, date, time, note).
- The register service gets one **additive** read: given back = money out, refund and change by another method = money in, and change shown in the day detail. A test proves that days with none of these give exactly today's numbers.

**Q10: entries recorded the old way:** income #47 ("Change" ₹50, 7 Dec) gets a one-time data fix: change ₹50 on the Cash ₹300 entry, income #47 removed, group total ₹280, register closing unchanged, backed up and reversible. For the rest, converting is **optional** (old incomes keep working; income and expense totals each stay higher by those amounts). Do not convert automatically, because only you know which "Change" income belongs to which purchase. A **Fix old entries** list (Settings) shows the candidates: incomes named change/return/given back, and voluntary expenses. For each one you choose the purchase or income it belongs to, see the before → after (the register closing must stay the same), then convert. It is backed up to the audit log and can be undone. You can also leave them as they are.

---

## Phase 3 — Personal money: income, tally, family transfers, cash register ⏸

**Main rules for this phase:**
- **History stays as it is.** Nothing saved before the **start date** is changed or re-counted. Deploying changes nothing on its own: Phase 3 starts only when you switch on **"Personal ledger"** in Settings. That day is saved as the start date (`personal_ledger_start_date`). Switching it off hides the new pages but keeps their data, and switching it back on keeps the first start date. New entries from that day on follow the new pattern. Older personal expenses stay listed as they are today.
- **People come from the database.** Family Members (`family_members`, in the production database) is the only list of people. Nothing is hard-coded, and a person added there gets a balance automatically.
- **Your current setup is untouched.** The normal expense and income categories, the main Daily Cash Register (`DailyRegisterService`) and the income tally don't change.
- **Personal and normal work on their own.** A personal entry can optionally be linked to a normal one, the same way personal expenses already have "Separate" or "+ Add to Main". Without a link, each side still works fully.

### 8. Personal income
- **New table `personal_incomes`:**
  - `date`, `time`, `amount`, `payment_method`, `description`
  - `category_id`: uses the **same category list as personal expenses** (`personal_expense_categories`), so income and spending line up category by category
  - `received_by`: the family member who got the money, or Me
  - `source`: where the money came from, for example "Father's salary"
  - `income_id`: optional link to a normal income
- **Linking to normal income is optional.**
  - **"Separate" (default):** it exists only in personal.
  - **"+ Add to Main":** it creates or updates a linked normal income, the same way "+ Add to Main" already works for personal expenses.
  - A normal income can also be linked to an existing personal income. Removing the link leaves both entries in place.
- **The normal income categories don't change.** A linked normal income uses a category matching the personal category's name, as personal expenses already do.

### 9. Personal tally (by category)
- **New page:** for each personal category, it shows personal income, personal expense and the difference, for a chosen month or date range.
- **It counts only personal entries** from the start date on. It is a separate page from the normal income tally and doesn't affect it.

### 10. Family transfers (cash moving between us)
- **A transfer is neither an expense nor an income.** It only moves money from one person to another, so the family's total stays the same.
- **Saved in `money_transfers`** (see 11b), one table for every kind of transfer:
  - `date`, `time`
  - `from_account_id` and `to_account_id`; the people come from who owns each account
  - `amount`, `payment_method` (cash, UPI and so on), `upi_app`
  - `notes`, `to_be_returned`
- **Every direction works.** For example:
  - Father gives Me ₹1000
  - I give Mother ₹500
  - Father takes ₹200 from Mother
  - Father takes ₹100 from Me
- **Each transfer moves money for exactly two people:** it goes out of `from_person` and into `to_person`. Nothing is counted twice, and on the personal side a transfer never shows up as spending.
- **Optional "+ Add to Main" for transfers that involve Me.** The default is "Separate": the transfer stays only in Family Transfers and the Personal Cash Register.
  - **Money in** (Father → Me ₹1000): "+ Add to Main" also records a **normal income** in the "Family Transfer" category, so it shows in the main register.
  - **Money out** (Me → Father ₹10 change): "+ Add to Main" also records a **normal expense** in the "Family Transfer" category.
  - **Kept in sync:** editing or deleting the transfer updates or removes its linked entry. Removing the link leaves the transfer as it is.
- **Names are separate people:** "Father" (dad) and "Abba" (grandfather) are two family members with their own balances.
- **Personal expenses (new entries only):** they get `paid_by_member_id`, so the "Done by" person's balance goes down. Older entries keep their text name and aren't re-counted.

### 11. Personal Daily Cash Register (per person, Option B)
- **New, separate parts:** a `PersonalRegisterService` and a `personal_daily_balances` table, with one row per person per day.
- **Each person's day:**
  - opening
  - \+ personal income received
  - \+ transfers in
  - − transfers out
  - − personal expenses they paid
  - = closing
- **Carry-over:** the closing carries into the next day's opening, the same way the main register does.
- **Starting point:** every account starts at 0 on the start date. You can enter an opening balance for any account later. Nothing before that date is counted.
- **Balances by account, not by payment method** (changed 2026-12-09, see 11a): each person shows one line per account (Cash, each bank account, each credit card, each dues tab).
- **Option B:** a personal expense paid with someone else's money shows only in this register, never in the main one.
- **Independent registers:** the main register and this one each work on their own, even when nothing is linked.

### 11a. Accounts, credit cards and credits (added 2026-12-09)

**Why:** UPI and a debit card take money from the same bank account, so a separate "UPI balance" and "Card balance" would be wrong. Father also has several bank accounts. So money is held in **accounts**, and the payment method only says *how* the money moved.

- **New table `money_accounts`**, shared by the main and personal sides (Me's HDFC is the same account in both):
  - `family_member_id` (empty = Me)
  - `name`, for example "Father SBI", "Me HDFC", "Me HDFC credit card", "Ravi Kirana tab"
  - `kind`:
    - `cash`: every person gets one automatically
    - `bank`: covers UPI, debit card, net banking and cheque
    - `credit_card`
    - `dues`: money owed to a shop or a person outside the family (pay later)
    - `wallet`: Paytm, Amazon Pay and so on (rarely used; personal side only)
  - `bank_name`, `last4`, `opening_balance`, `opening_as_of`, `is_active`
  - For credit cards only: `credit_limit`, `statement_day`, `due_day`
- **Every personal income, personal expense and transfer gets an `account_id`** (and `to_account_id` for transfers) next to its payment method.
  - UPI, a debit card or a bank transfer from SBI all reduce **the same SBI account**.
  - Each person can set a **default account per payment method** (Me + UPI → HDFC), so the form usually fills itself.
- **Moving money between your own accounts** (ATM withdrawal, cash deposit, bank to bank) is a transfer from a person to themselves. It is never an expense or income.
- **Split payments on personal expenses** (your answer: rare, personal side only): one personal expense can have two or more payment lines, each with its own method and account, for example ₹300 cash + ₹200 from Father SBI.

**Credit card (spend now, pay the bill later) — your choice: expense + credit:**
- **Purchase:** it is **an expense and a credit at the same time**. The expense counts **on the purchase date**, in its category and tally. No bank money moves yet. The card's **outstanding** (what you owe the bank) goes up, and the purchase is listed as an open credit on the card until a bill payment covers it.
- **Bill payment:** a transfer from a bank account to the card. Outstanding goes down. It is **not** an expense, because the purchases were already counted, so nothing is counted twice.
- **Interest, late fee, annual fee, GST on fees:** these are real expenses, in a "Bank charges" category.
- **Refund to the card:** reduces outstanding and reverses the original expense. **Cashback** is a personal income.
- **EMI:** the full purchase counts on the purchase date. Each EMI is a bill payment (a transfer), and only the interest is an expense.
- **Cash withdrawal on the card:** a transfer from the card to Cash, plus a fee expense.
- **Add-on card:** a card belongs to one person (for example Father) but anyone can use it. "Done by" says who spent, and the card's owner owes the bank.
- **On screen:** the card shows outstanding, limit, available limit, and the next statement and due date. A reminder appears before the due date.

**Credits (buy now, pay later to someone outside the family):**
- **Shop tab** (kirana, milk, medical shop): a `dues` account per shop, managed from the new **Shop** page (see the Shop section below). The purchase counts as an expense on the bill date, and the dues go up. A payment to the shop is a transfer from Cash or a bank account to the tab, not an expense. This works like a credit card without a limit or due date.
- **A friend lends you money or pays for you:** this already exists as Credits & Debts (`credit_debts`, which personal expenses can already link to). Phase 3 reuses it and doesn't build a second one. When you repay the friend, the payment comes from one of your accounts.
- **Inside the family:** money given within the family is a **family transfer**, never a credit, because the family's total stays the same. If it must be paid back, tick **"to be returned"** on the transfer and the People Ledger shows who owes whom.

**A person's position:**
- **Holds:** Cash + bank accounts
- **Owes:** credit card outstanding + dues
- **Net:** holds − owes

**Real-life examples, and what each balance does:**

| What happens | Recorded as | Balance changes | Counted as spending? |
| --- | --- | --- | --- |
| I pay ₹250 lunch by UPI from HDFC | Expense, Me, HDFC | Me HDFC −250 | Yes, Food |
| Father pays ₹1,800 electricity by UPI from his SBI | Expense, Done by Father, Father SBI | Father SBI −1,800 | Yes, Bills |
| I buy ₹3,000 shoes on my credit card | Expense, Me, card | Card owes +3,000 | Yes, on the purchase date |
| I pay the card bill ₹3,000 from HDFC | Transfer HDFC → card | HDFC −3,000, card owes −3,000 | No (already counted) |
| Card charges ₹350 late fee | Expense, card | Card owes +350 | Yes, Bank charges |
| ₹500 refund comes back to the card | Refund on the original expense | Card owes −500 | Shoes now count ₹2,500 |
| Monthly groceries ₹2,400 on the kirana tab | Expense, Kirana tab | Kirana owes +2,400 | Yes, Groceries |
| Mother pays the kirana ₹2,400 in cash | Transfer, Mother Cash → Kirana tab | Mother Cash −2,400, Kirana owes 0 | No |
| Father gives me ₹1,000 cash | Family transfer, Father Cash → Me Cash | Father −1,000, Me +1,000 | No |
| I withdraw ₹2,000 at an ATM | Transfer, Me HDFC → Me Cash | HDFC −2,000, Cash +2,000 | No |
| Father moves ₹10,000 from SBI to his Canara account | Transfer, Father SBI → Father Canara | Totals unchanged | No |
| I pay ₹600 for Mother's medicine from HDFC; she will return it | Expense (Done by Me, Done to Mother) + "to be returned" | Me HDFC −600; ledger: Mother owes Me 600 | Yes, Medical |
| Father's salary ₹40,000 comes into SBI | Personal income, Father SBI | Father SBI +40,000 | Income |
| Friend Ravi pays ₹500 for my movie ticket | Existing Credits & Debts, linked to the expense | No account moves until I repay | Yes, Entertainment |

### 11b. Accounts, UPI apps and credit cards on the main side (added 2026-12-09)

**Why:** you want the normal expense form to choose between your two bank accounts, to say which UPI app was used, and to handle your credit card. Today the main Daily Cash Register (`DailyRegisterService`) keeps one balance per payment method (Cash, UPI, and Card only if switched on). That can't work for accounts:
- UPI and a debit card take from the same bank, but they would be two separate balances.
- Two bank accounts would be mixed into one "UPI" balance.
- A credit-card purchase would reduce a "Card" balance as if money had left, and paying the bill by UPI would then reduce UPI again: **counted twice**.

So the main side needs real planning, not just a new field.

**1. UPI apps as a sub-choice of the payment method**
- When the method is **UPI**, a second dropdown asks for the app: **Google Pay, PhonePe, Paytm, Other**. You can edit the list in Settings, like the other dropdowns. It is stored as a lookup type `upi_app`.
- When the method is **Card**, the account picker decides whether it was a debit card (from a bank) or a credit card.
- **New nullable columns** on `expenses`, `incomes` and `personal_expenses`: `upi_app` and `account_id`. Old rows stay empty and keep working.
- **Bonus:** the GPay Auditor can match only "Google Pay" entries, instead of every UPI entry.

**2. Account on normal expenses and incomes**
- The form shows an **Account** dropdown with your own accounts (Cash, HDFC, SBI, your credit card). The account is chosen automatically from the payment method's default (UPI → HDFC), and you can change it.
- **Split payments**, which normal expenses already support ("Payment breakdown"), get an account on each line.

**3. Main register: a new "By account" view; the current view stays**
- `DailyRegisterService` and the current **"By payment method"** view are **not changed**, so every past month looks exactly as it does today.
- A new `AccountRegisterService` adds a **"By account"** view, starting on the day you switch on the setting. Each account gets one line a day: opening + income − expenses ± transfers ± adjustments = closing, carried to the next day.
- **Credit card lines** show **Owed**, not money. They are left out of "Money in hand" and shown under "Owed": in hand = cash + banks, owed = cards + dues.
- **An entry with no account** (old style, or filled quickly) goes to its method's default account, so the view is never missing money.
- After switching on, the page opens on "By account", and "By payment method" stays one click away.

**4. Credit card on the main side**
- **Purchase:** a normal expense with method Card and your credit card as the account. It counts in expense totals and statements on the purchase date. The card's Owed goes up.
- **Card bill payment:** a **Pay card bill** button on the card. It saves a transfer from HDFC (or SBI) to the card. It **is not an expense**, so expense totals, statements and the income tally don't change. HDFC goes down and Owed goes down.
- **Part payment or minimum due:** pay any amount; the remaining owed carries forward.
- **Cards & Dues page:** each card and shop tab shows owed, limit, statement and due dates, open purchases, payments, and a reminder a few days before the due date.
- **Fees and interest** are normal expenses in "Bank charges". A **refund** goes against the original expense. **Cashback** is income.

**5. One table for every transfer: `money_transfers`**
It holds family transfers (Father → Me), your own moves (ATM: HDFC → Cash), card bills (HDFC → card) and shop payments (Cash → Kirana tab). It replaces the planned `family_transfers` table. A transfer is never an expense or income, so totals stay correct.

**Main-side examples:**

| What happens | Expense totals | "By account" view |
| --- | --- | --- |
| ₹250 lunch, UPI → Google Pay → HDFC | +250 Food | HDFC −250 |
| ₹1,200 groceries, UPI → PhonePe → SBI | +1,200 Groceries | SBI −1,200 |
| ₹999 headphones on the credit card | +999 Electronics | Card owed +999 |
| Pay the card bill ₹999 from HDFC | No change | HDFC −999, card owed 0 |
| ATM ₹2,000 from SBI | No change | SBI −2,000, Cash +2,000 |
| Salary ₹30,000 into HDFC | Income +30,000 | HDFC +30,000 |
| Debit card ₹500 at a shop, from SBI | +500 | SBI −500 (same account as UPI) |

### 12. People Ledger
- **One card per person:** received from outside, transfers in (from whom), transfers out (to whom), spent, what they hold per account, what they owe (cards and dues), and what is still to be returned within the family.
- A card opens that person's full day-by-day history.

**Data-safety check for Phase 3:**
- Only new tables, nullable columns, one lookup type and one setting are added.
- No existing row is updated.
- Tests check that the "By payment method" register, the normal income tally and the expense totals are exactly the same before and after.
- Tests check that a card bill payment and an ATM withdrawal never change expense or income totals.

**Proposed build order (each its own commit, with its own safety check):**
- **3A, accounts and cards (about 8–10 h):** `money_accounts`, UPI apps, account on normal and personal entries, `money_transfers`, credit cards, the Cards & Dues page, and the "By account" main register.
- **3B, personal money (about 8 h):** personal income and tally, family transfers, the per-person register, and the People Ledger.
- **Shop (about 5 h):** shopping lists, ticking items, closing a bill now or later on the shop's tab. It needs 3A first.

**Estimate:** about 21–23 hours in total.

**Answered (2026-12-09):**
1. Family Members: the list is complete, and it is read from the database.
2. Card, UPI and bank transfers from one bank all reduce the same account, and Father has several accounts. So balances are kept per account (11a).
3. Start date: the day you switch on the setting.
4. Credit cards and credits must be handled (11a).

**Answered (2026-12-09, second round):**
1. Normal expenses get an account choice (you have two banks), and UPI gets app sub-choices (Google Pay, PhonePe).
2. A credit-card purchase is an **expense + a credit**.
3. Wallets and split payments: rare, and built for personal expenses only.
4. Shops get their own page in the menu (see Shop below).
5. Card on the main side needs full planning: done in 11b.

**Still to answer before building 3A:**
1. Is the **"By account"** view (new) next to the **"By payment method"** view (unchanged) right, with "By account" as the default after you switch on?
2. Your accounts: which banks and cards do you have? For example "HDFC (UPI default)", "SBI", "HDFC credit card".
3. When Father sends you money (a family transfer into your account), should it count in the **main income tally** automatically, or only when you press "+ Add to Main"? It shows in your account balance either way.

---

## Phase 4 — Notes in sections (each section is a tab) ⏸

**Your decisions (2026-12-12), replacing the JSON-files plan from 2026-12-06:**
- **Note text stays in the database (Supabase).** Photos go to Cloudinary in your own folder. A **"Download my notes (JSON)"** button gives a portable copy (for a later move to AWS, or as an extra copy).
- **Each section is a tab** on the Notes page: **My Day**, **Normal notes**, and any section you add.
- **My Day is one diary page per day**, with that day's to-do list beside it (once Phase 5 is built).

**Why not JSON files in Cloudinary under your username** (your idea, and why it was changed):
- **Not private:** a Cloudinary file opens for anyone who has its link. Notes are private.
- **Not in your backup:** `backup-supabase.ps1` saves only the database, so notes in Cloudinary would be missing from every backup.
- **No full search:** search could only look at titles, not inside the note text.
- **Usernames change:** a path like `notes/<username>/…` breaks when the name changes. Photo folders use the user id instead.
- **More moving parts:** every save would be a database write plus a Cloudinary upload, and the two can get out of step.

The database keeps it simple. The JSON download gives you the portable copy you wanted.

### 13. Sections as tabs
- **New table `note_sections`:** `user_id`, `name`, `kind` (`day` for My Day, `list` for the others), `sort_order`, `is_default`.
  - **My Day** and **Normal notes** are built in. A migration adds both for every user, and a new user gets them when they first open Notes. They can be renamed but not deleted.
- **`notes` gets a nullable `note_section_id`.** A note with no section is in Normal notes, so every existing note shows there as it is. No existing row is changed.
- **Tabs:** My Day | Normal notes | your sections | **+ Section**. Each tab shows its note count. On a phone the tabs scroll sideways.
- **Manage sections:** add one by typing its name, rename it, or move it left or right. Deleting a section warns how many notes it has and moves them to Normal notes; it never deletes them.
- **Search:** the search box looks in every section by default (title, text, tags), and each result shows its section. An "Only this tab" switch narrows it.
- **Sort:** newest first (default), oldest first, title A→Z, or pinned first. This answers the Notes part of the pending sort request.

### 14. My Day (one diary page per day)
- Opens on **today**. Use ← → to move between days, a date picker to jump, and **Today** to come back. A small strip marks the days that have an entry.
- **One entry per day:** text, tags and photos. You can open an earlier day and write it later.
- **Saving:** Save button or Ctrl+Enter, like the other forms (Enter never saves). Unsaved text is kept in the browser, and leaving with unsaved changes asks first.
- **Beside the entry (from Phase 5):** that day's tasks with Done / Postponed / Left out counts, so the day's note and plan sit together.
- **Quick Record** gets a "My Day" choice that adds the text to today's entry.

### 15. Other sections (lists of notes)
- **Note cards:** title, first lines, date, tags, pin and photo count. Pinned notes come first.
- **Full Add / Edit note page** (not only Quick Record), in the same keyboard-first form style as Add expense: Section, Title, Text, Date, Tags, Pin, Photos. Ctrl+Enter saves, and errors show under each field.
- **Move to another section:** the Section field on Edit, or ⋯ → "Move to…" on a card.
- **Quick Record** keeps working and saves to Normal notes unless you pick a section.
- **The Lessons page stays separate.**

### 16. Photos and the JSON download
- **Photos:** several per note, using the existing `attachments` table and gallery (Phase 1). A note's old single photo (`image_path`) shows first. New photos go to the Cloudinary folder `notes/user-<id>`.
- **Download my notes (JSON):** one file with every section and note (text, date, tags, pinned, photo links). Each tab also has its own download.
- **Backups:** the note text is in Supabase, so the existing backup script already covers it.

**Data-safety check for Phase 4:** one new table and one nullable column; existing notes stay unchanged under Normal notes; tests check that search, pin and old photos still work.

**Small questions before starting Phase 4:**
1. Besides My Day and Normal notes, which sections should be there from the start (for example Ideas, Study, Work)? Or none, and you add them yourself?
2. Should My Day entries show up in the search on other tabs, or only on the My Day tab?

**Estimate:** about 4 hours.

---

## Phase 5 — Daily To-Do ⏸

**Your decisions (2026-12-12):**
- Every task ends as one of **Done**, **Postponed** (to a day you choose) or **Left out**.
- Unfinished tasks are **reviewed the next morning**. Nothing moves by itself.
- **Repeating tasks:** daily, weekdays, weekly or monthly.

### 17. Tasks and their outcomes
- **New table `todo_tasks`:** `user_id`, `title`, `notes`, `planned_date` (empty = Someday), optional `time`, `priority` (normal or high), `status` (`open`, `done`, `left_out`), `done_at`, `left_out_reason`, `original_date`, `postponed_count`, `todo_repeat_id`, `sort_order`.
- **New table `todo_task_events`**, the history of each task: created, done, postponed (from date → to date, reason), left out (reason), reopened. An old day therefore still shows "Postponed → Mon 15 Dec" for a task that moved on.
- **Three outcomes on every task:**
  - **✅ Done:** ticked, with the time. Can be undone.
  - **⏭ Postponed:** pick when (see 18). The task moves to that day and stays open; the old day keeps a greyed "Postponed" line.
  - **✖ Left out:** not doing it. Optional reason: not needed any more, can't do it, someone else did it, or your own words. It stays in History and is no longer counted as pending.
- **Reopen** works from Done or Left out.

### 18. Postponing well (planning)
- **When to:** Later today, Tomorrow, Day after tomorrow, This weekend (Saturday), Next Monday, Pick a date, or **Someday** (no date; it waits in the Someday tab).
- **See the load before you choose:** each choice shows how many tasks that day already has ("Tomorrow · 6 tasks", "Sat · 2 tasks"). A day over your daily limit (setting, default 8) is shown in amber.
- **Optional reason** (no time, waiting for something, not urgent), shown in the task's history.
- **Keeps the story:** "Planned 10 Dec · postponed 2×" stays on the task.
- **Stuck tasks:** a task postponed 3 or more times gets a "Postponed 3×" badge, and the review suggests doing it today, setting a firm date, splitting it into smaller tasks, or leaving it out.
- **Repeating tasks:** a day's copy can be postponed only up to the day before its next copy; after that, choose Done or Left out. This avoids two copies of the same task on one day.

### 19. Morning review ("Yesterday's leftovers")
- When you open To-Do, My Day or the Dashboard and an earlier day still has open tasks, a card lists them by day.
- **For each task:**
  - **Done:** you did it but forgot to tick it. It is recorded on its own day.
  - **Move to today**
  - **Postpone:** the choices in 18.
  - **Left out**
- **All at once:** "Move all to today" and "Leave all out".
- **Until you review:** they show as **Overdue** with a count, and nothing moves on its own.

### 20. Repeating tasks
- **New table `todo_repeats`:**
  - `title`
  - `rule`: daily, weekdays, weekly on chosen days, or monthly on day N
  - `start_date`, optional `end_date`
  - `is_active`
- **Each day's copy is worked out when the day is shown.** It is saved only when you tick, postpone or leave it out, so no scheduled job is needed. This is the same approach as the income auto-close.
- **Editing:** "This day only" or "This and all future days". Stopping a series keeps its history.

### 21. Pages
- **To-Do** in the menu, with tabs: **Today** | **Upcoming** (next 7 days, by day) | **Someday** | **History** (Done and Left out, with filters) | **Repeating**.
- **Quick add:** type and press Enter. Chips set the day (Today / Tomorrow / Sat / Pick) and High priority. Shortcuts avoid Alt+D/E/F/G.
- **Day summary line:** "Done 5 · Postponed 2 · Left out 1 · Open 1".
- **Sort:** time, priority, or the order you drag them into. This answers the To-Do part of the pending sort request.
- **My Day tab (Phase 4)** shows the day's tasks beside the diary entry.
- **Dashboard card:** today's tasks, done so far, and an Overdue alert.
- **Weekly look-back:** % done, how many were postponed or left out, and the most-postponed tasks.

**Data-safety check for Phase 5:** new tables only; nothing existing changes.

**Small questions before starting Phase 5:**
1. Is a daily limit of 8 tasks right for the amber warning?
2. Do you want High priority, or are all tasks equal?
3. Do you want reminders (a notification at a task's time)? That would come later, after the basics.

**Estimate:** about 6–7 hours.

---

## Shop — shopping lists, buy, bill now or later ⏸ (after 3A)

**Your decision (2026-12-09):** **Shop** is its own item in the menu. It replaces the earlier "Bills" plan, and shop tabs (pay later) are part of it.

**Shops:** a list of shops you buy from (kirana, milk, medical, vegetable…). A shop can have a **tab** (a `dues` account, 11a) for buying now and paying later.

**How a list works:**
1. **Write the list:** pick a shop (optional), add items with quantity and an approximate price, and save. The list shows the estimated total.
2. **While buying:** tick items one by one, and type the actual price if it differs. Unticked items stay open.
3. **Close the bill** (it can be later the same day, or days later, the "time gap"):
   - **Paid now:** choose the account (Cash, HDFC via Google Pay…). The bought items become expenses on the bill date.
   - **On the shop's tab:** the items become expenses on the bill date, and the shop's Owed goes up. You pay the tab later from Cards & Dues or the Shop page, as a transfer.
4. **Status:** Draft → Buying → Billed (paid or on tab).

- **Storage:** tables `shops`, `shop_lists` and `shop_list_items`, plain columns only, so they move easily to AWS later.
- **List categories:** pick one, or type a new one.
- **Receipt photos** (optional) go to Cloudinary, shrunk in the browser first.

**Ask before starting Shop:**
1. Should bought items become **one grouped expense** with the items under it (recommended; the app already has expense groups), or one expense per item?
2. Normal expense, personal expense, or a choice for each list?
3. Should unbought items move to a new list for the next trip?
4. Should the actual price be required when ticking an item, or optional (falling back to the approximate price)?

**Estimate:** about 5 hours.
