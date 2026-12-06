# Personal Finance, Vehicles & Bills Plan — LifeTracker

Plan agreed 2026-12-06. Built phase by phase: each phase is one commit pushed to `main`, and each phase ends with a data-safety check.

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
| 3 | Family money flow, Personal Cash Register, People Ledger | ⏸ Later |
| 4 | Note categories in the sidebar, Bills with items | ⏸ Later |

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

## Phase 3 — Family money flow and a separate cash register ⏸

### 8. Money between family members (Dad → Mom → Me)
- **New table `family_transfers`:**
  - `date`
  - `from_person` and `to_person`
  - `amount`
  - `origin_source`, for example "Dad's salary"
  - `parent_transfer_id`, which chains the hand-offs
  - `notes`
- **Personal expenses** get two optional fields:
  - `funded_by`: whose money paid for it
  - `funded_transfer_id`: which transfer it came from
- **"Mom gave me money"** can be linked to an income entry.
- **No family logins for now.** You enter everything yourself.

### 9. Separate Personal Daily Cash Register (Option B)
- **New, separate parts:** a `PersonalRegisterService` and a `personal_daily_balances` table.
- **Each day shows:** opening, money received from transfers, money spent on personal expenses, and closing. The closing carries into the next day.
- **Option B:** a personal expense paid with someone else's money shows only in the Personal Register, not in the main one.
- **Independent registers:** the main register and the personal register each work on their own, even when nothing is linked.
- **Untouched:** `DailyRegisterService` and existing data are not changed.

### 10. People Ledger
- One card per person.
- **Each card shows:** money received (and from whom), money given (and to whom), money spent, and the balance still with that person.
- A card opens the full chain of transfers.

---

## Phase 4 — Notes and Bills ⏸

### 11. Note categories with their own sidebar link
- **New table `note_categories`:** `name`, `icon`, `color`, `show_in_nav`. Notes get an optional category (`notes.category_id`).
- **Sidebar:** each category with `show_in_nav` on gets its own link (for example 📘 Lesson, 🏋️ Exercise), which opens the notes filtered to that category.
- The existing **Lessons** page stays separate.

### 12. Bills: store purchases with items
- **Tables:**
  - `bills`: store, date, total, status (ordered, obtained, received), bill category, optional link to an expense or personal expense
  - `bill_items`: name, qty, unit price, amount
- **Bill categories:** pick from the list, or type a new category while adding a bill. It is added to the list.
- **Workflow:** add the bill and its items. Status moves from obtained to received. Once received, one click records it as an expense, with the total from the items.
- **Storage (kept small):**
  - Photos go to Cloudinary, as the existing uploads do.
  - Before upload, the browser shrinks each photo to about 1600px wide in WebP, around 100–200 KB.
  - Only the image URL is stored. The item rows are plain text.
