# Personal Finance, Vehicles & Bills Plan — LifeTracker

Plan agreed 2026-12-06; Phases 3 and 4 revised 2026-12-06. Progress is tracked in [`progress.md`](progress.md). Built phase by phase: each phase is one commit pushed to `main`, and each phase ends with a data-safety check.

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
| 3 | Personal income and tally, family transfers, personal cash register per person, link to normal income | ⏸ Later |
| 4 | Notes page with folders, Bills with items | ⏸ Later |
| 5 | Daily To-Do | ⏸ Later |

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

## Phase 3 — Personal money: income, tally, family transfers, cash register ⏸

**Main rules for this phase:**
- **History stays as it is.** Nothing saved before the **start date** is changed or re-counted. The start date is the day Phase 3 is deployed, kept as a setting (`personal_ledger_start_date`). New entries from that day on follow the new pattern. Older personal expenses stay listed as they are today.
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
- **New table `family_transfers`:**
  - `date`, `time`
  - `from_person` and `to_person` (Me or a family member)
  - `amount`, `payment_method` (cash, UPI and so on)
  - `notes`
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
- **Carry-over:** the closing carries into the next day's opening, the same way the main register does. Cash and UPI are shown separately.
- **Starting point:** every person starts at 0 on the start date. You can enter an opening balance for anyone later. Nothing before that date is counted.
- **Cash and UPI are split:** each person shows a Cash balance and a UPI balance, like the main register.
- **Option B:** a personal expense paid with someone else's money shows only in this register, never in the main one.
- **Independent registers:** the main register and this one each work on their own, even when nothing is linked.

### 12. People Ledger
- **One card per person:** received from outside, transfers in (from whom), transfers out (to whom), spent, and the balance they hold now.
- A card opens that person's full day-by-day history.

**Data-safety check for Phase 3:**
- Only new tables, nullable columns and one setting are added.
- No existing row is updated.
- Tests check that the main register, the normal income tally and the expense totals are exactly the same before and after.

**Estimate:** about 6–8 hours. It is larger than first planned because personal income, the tally and per-person balances were added.

---

## Phase 4 — Notes and Bills ⏸

### 13. Notes page with folders
- **Full add and edit form on the Notes page.** Today, "Add note" only opens the small Quick Record popup. The page gets its own full-size form, and existing notes can be edited in place. Quick Record keeps working as a shortcut.
- **Folders, kept light:**
  - **New table `note_folders`:** `name`.
  - **Notes** get an optional `folder_id`.
  - **Layout:** one Notes page with a folder list. The default folder is **"Normal notes"**.
  - **New folders:** add one by typing its name.
  - **Existing notes** have no folder, so they show under Normal notes without being changed.
  - **No sidebar links** for folders.
- **Storage:** note text stays in the database, because notes are tiny (about 1–2 KB each). Note photos go to Cloudinary, as today. Notes are **not** stored as Cloudinary JSON files: that would make every load and save a download or upload, risk losing notes when two saves overlap, and break search and folder filters.
- **The existing Lessons page stays separate.**

### 14. Bills: store purchases with items
- **Tables:**
  - `bills`: store, date, total, status (ordered, obtained, received), bill category, optional link to an expense or personal expense
  - `bill_items`: name, qty, unit price, amount
- **Bill categories:** pick from the list, or type a new category while adding a bill. It is added to the list.
- **Workflow:** add the bill and its items. Status moves from obtained to received. Once received, one click records it as an expense, with the total from the items.
- **Where data lives (decided 2026-12-06):**
  - Bills and bill items go in the **database**, because they are totalled, filtered by status, store, category and date, and linked to expenses.
  - Notes also stay in the database.
  - Only photos go to Cloudinary.
  - JSON files are used only for backups, never as the main copy. Settings already has "Export JSON". An optional later step could save a dated JSON backup of notes and bills automatically, for example weekly.
- **Storage (kept small):**
  - Photos go to Cloudinary, as the existing uploads do.
  - Before upload, the browser shrinks each photo to about 1600px wide in WebP, around 100–200 KB.
  - Only the image URL is stored. The item rows are plain text.

**Estimate:** about 3.5–5 hours (notes about 1.5–2 hours, bills about 2–3 hours).

---

## Phase 5 — Daily To-Do ⏸ (later)

- Noted for after Phase 4. To be planned in detail then.
- **First idea:** tasks for a date, ticked off when done, with unfinished tasks moving to the next day. Possibly shown on the Dashboard.
