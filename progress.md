# Progress — Personal Finance, Vehicles & Bills

Status of the plan in [`personalfinanceplan.md`](personalfinanceplan.md). Update this file whenever a phase or fix is pushed.

Last updated: 2026-12-06

| Phase | What | Status | Commit |
| --- | --- | --- | --- |
| 1 | "Other" text box, Family (all), multiple photos and gallery | ✅ Done | `258bd53` |
| 2 | Vehicle types and on/off, petrol/odometer tabs, fuel from expense, odometer photos | ✅ Done | `930b697` |
| 3 | Personal income and tally, family transfers, personal cash register per person, link to normal income | ⏸ Pending | — |
| 4 | Notes in folders, stored as JSON files | ⏸ Pending | — |
| 5 | Daily To-Do | ⏸ Later | — |
| 4 or 5 | Bills: shopping list → tick while buying → add as expenses | ⏸ Phase to decide | — |
| — | Statement and Daily Cash PDF fixes (totals match the pages, print layout, Edit items) | ✅ Done | `9c4be23`, `a498e81` |
| — | Sort order for statements and lists | 💬 To discuss | — |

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
- [ ] Ask first: Family Members list complete; Card/Bank Transfer balances; which start date.

### Phase 4 — Notes as JSON files (about 2–3 h)
- [ ] Full add/edit note form on the Notes page (not only Quick Record).
- [ ] Folders, with "Normal notes" as the default. Add a folder by typing its name. The Lessons page stays separate.
- [ ] Note content saved as one JSON file per note, through Laravel storage (Cloudinary now, AWS S3 later), with a small index row per note.
- [ ] Ask first: move existing notes into JSON or keep them as they are; is the index row OK; where to store the files.

### Phase 5 — Daily To-Do (later)
- [ ] Ask first: repeating tasks, Dashboard, moving unfinished tasks to the next day.

### Bills (Phase 4 or 5, to decide)
- [ ] Draft shopping list with approximate costs → tick items while buying (actual price) → add bought items as expenses at the end of the day.
- [ ] Stored in the database for now (`bills`, `bill_items`).
- [ ] Ask first: which phase; one expense per item or a grouped expense; normal or personal; move unbought items to a new draft; actual price required or optional.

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
- Personal Cash Register: everyone starts at 0; balances are split into Cash and UPI.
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
