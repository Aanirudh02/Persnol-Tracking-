# Progress — Personal Finance, Vehicles & Bills

Status of the plan in [`personalfinanceplan.md`](personalfinanceplan.md). Update this file whenever a phase or fix is pushed.

Last updated: 2026-12-06

| Phase | What | Status | Commit |
| --- | --- | --- | --- |
| 1 | "Other" text box, Family (all), multiple photos and gallery | ✅ Done | `258bd53` |
| 2 | Vehicle types and on/off, petrol/odometer tabs, fuel from expense, odometer photos | ✅ Done | `930b697` |
| 3 | Personal income and tally, family transfers, personal cash register per person, link to normal income | ⏸ Pending | — |
| 4 | Notes page with folders, Bills with items | ⏸ Pending | — |
| 5 | Daily To-Do | ⏸ Later | — |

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

## Pending

### Phase 3 — Personal money (about 6–8 h)
- [ ] Start date setting (`personal_ledger_start_date`): history before it stays as it is.
- [ ] Personal income using the personal expense categories, with "Separate" or "+ Add to Main" (optional link to a normal income).
- [ ] Personal tally by category (personal income vs personal expense).
- [ ] Family transfers in any direction (Father → Me, Me → Mother, Mother → Father, Me → Father …). On the personal side they are never expense or income.
- [ ] Optional "+ Add to Main" on transfers involving Me: money in becomes a normal income, money out a normal expense, both in the "Family Transfer" category.
- [ ] `paid_by_member_id` on new personal expenses.
- [ ] Personal Daily Cash Register per person (Option B), split into Cash and UPI, with carry-over. Everyone starts at 0, and openings can be entered later.
- [ ] People Ledger: one card per person.
- [ ] Data-safety check: main register, normal income tally and expense totals unchanged.

### Phase 4 — Notes and Bills (about 3.5–5 h)
- [ ] Full add/edit note form on the Notes page (not only Quick Record).
- [ ] Note folders: default "Normal notes", add a folder by typing its name. Text stays in the database, not in Cloudinary JSON. The Lessons page stays separate.
- [ ] Bills with items and bill categories (type a new one), obtained/received status, one click to record as an expense.
- [ ] Bill photos compressed in the browser and uploaded to Cloudinary.

### Phase 5 — Daily To-Do (later)
- [ ] To be planned after Phase 4.

## Decisions (2026-12-06)
- "Father" (dad) and "Abba" (grandfather) are different people.
- Personal Cash Register: everyone starts at 0; balances are split into Cash and UPI.
- Transfers are separate; "+ Add to Main" is optional (money in → income, money out → expense).
- Notes: folders with "Normal notes" as the default. Text stays in the database.
- Bills and bill items are stored in the database, and only photos go to Cloudinary. JSON is used only for backups (optional automatic weekly backup later), not as the main copy.
- Daily To-Do moves to Phase 5.

## Before or after deploying
- [ ] Run `php artisan migrate` (Phases 1–2 add `attachments`, the vehicle columns, and the petrol backfill).
- [ ] On the Vehicles page, change the type of any vehicle that isn't a scooty.
- [ ] Known existing issue (not from this work): 4 `GPayAuditorTest` tests fail because their role setup misses `display_name`.
