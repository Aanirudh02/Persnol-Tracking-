# UI redesign plan: Settings, Add expense, Bulk add, Income close-out

Agreed with the user on 2026-12-11. The clickable demo is [`ui-redesign-demo.html`](ui-redesign-demo.html): open it in a browser. The bar at the top switches screens and Desktop/Phone width. Nothing in it is saved.

> **Branch rule:** build this on a separate branch (for example `ui-redesign`), **not on `main`**. Push the branch and merge into `main` only after the user has reviewed it. This applies to this redesign only; other work still goes straight to `main`.

## Scope

| # | Part | Changes | DB | Estimate |
|---|---|---|---|---|
| 1 | Settings page | Tabs, category tree, add/edit category dialog with colours, drag and drop | No | 4–5 h |
| 2 | Add expense + Add personal expense | Shared "Enter opens every dropdown", compact keyboard form, payer cards, Split, wider personal pop-up | Personal payment lines: one additive migration | 7–9 h |
| 2b | Edit expense + Edit personal expense (optional) | Same layout as part 2 | No | +2 h |
| 3 | Bulk add | Four views (Expense, Personal, Income, All in one), Tally column for income, keyboard sheet | No | 4–5 h |
| 4 | Income close-out | Close period setting, auto-close as Unaccounted, close dialog | One additive migration | 4 h |

Total: about 19–23 h (+2 h with the edit forms). One commit per part on the branch, each with tests and the usual data-safety check (additive migrations only, existing totals and register closings unchanged, `DailyRegisterService` untouched unless part 4 adds an adjustment the user chose).

Other screens (expense lists, statements, register) stay as they are.

## Decisions

- **Words:** an expense you are done with is **Settled**; an income is **Closed**. The leftover of a closed income is **Kept** (still with you) or **Unaccounted** (spent, not recorded).
- **Income close-out:** Settings → Income sets "Close income after" (Off / 30 / 60 / 90 days). When it passes, the income closes by itself as **Unaccounted** with no register link. Reopen it to tally more; a reopened income does not auto-close again. When closing early, the user picks Kept or Unaccounted; Unaccounted can link to an existing register adjustment or add one.
- **Dropdowns:** every `<select>` in a form becomes a searchable list (one shared script in `resources/js/app.js`). The real `<select>` stays hidden underneath, so forms and existing scripts keep working. Opt out with `data-native`. No new package.
- **Personal expense** Add and Edit are full pages with the same layout as Add / Edit expense (changed 2026-12-12: the pop-up did not suit the form). Every form has Cancel.
- **Dropdown lists** always open below their field and never flip while typing. Add expense picks no category for you.

## 1. Settings page

- Desktop: left menu in groups (Account, Money, App, Data). Phone: a list; tapping a row opens it, "← Settings" goes back. Each tab has its own address (`/settings#categories`) so a save returns to the same tab.
- Tabs: Profile · Password & security · Users & roles · Expense categories · Income · Payments & wallets · Classifications · Dashboard · Reminders · Other lists · Backup & export · Tools. The two duplicate classification blocks become one.
- **Expense categories** (Normal | Personal, the same tree):
  - Each main category is a row; ▸ opens its subcategories. Edit / Move / Archive / Delete live in one ⋯ menu; disabled items say why.
  - **+ New category** and each row's **+ Sub** open a dialog: name, "Main category" or "Under a category", colour, live preview ("College → Lab fees"), "Save & add another".
  - **Colours:** 16 swatches, a custom colour (picker or hex), and "Same as <main>" for subcategories. Clicking a category's dot opens a quick colour picker.
  - Drag a category onto another to make it a subcategory; drag a subcategory to the "make main" strip. On a phone use ⋯ → "Move under…". The existing move warning and Undo stay (reuse the current move-preview / move / undo routes).

## 2. Add expense and Add personal expense

Order: **Amount + Include GST → Description → Category (+ subcategory) → Payment type → Change received → Pay with more than one method → Record as combination → Date & time → More.**

Every existing option is kept:

| Today | New place |
|---|---|
| Include GST, GST amount | Chip beside Amount (Alt+X; Alt+G is taken by Gemini in Chrome); GST amount opens inline |
| Petrol: also log fuel, vehicle, litres, odometer, bunk | Box under Category when it is Petrol/Fuel |
| Payment method (incl. Split) | Chips 1–6 (6 = Split) |
| Change received, came back by | Row (Alt+R) |
| Pay with more than one method, lines with change | Row (Alt+M); Alt+L adds a line |
| Record as combination, payers (name, share, paid, method), your share / paid, 7 quick buttons, summary | Row (Alt+C); payer cards "Payer #1 · × Remove"; Alt+A adds a payer |
| Date, time | Date (T = today, Y = yesterday), time |
| Under parent expense, Voluntary, Unlogged, receipt + photos, notes | "More" row (Alt+O) |
| Personal: Done by, Done to, Also record as normal expense | Done by / Done to under Payment type; "Also record" in More |

Personal gains "Pay with more than one method" (needs payment lines for personal expenses). Combination stays normal-only.

### Keyboard map

| Keys | Does |
|---|---|
| Enter / Shift+Enter | Next / previous field |
| Enter, ↓ or typing on a dropdown | Open the list (typing filters); ↑↓ + Enter picks and moves on; Esc closes |
| Subcategory: 0 / 1–9 / + / Enter / Esc | None / pick / add new / done / back to Category |
| Payment type: 1–6 or ← → | Pick (6 = Split) |
| Alt+X, Alt+R, Alt+M, Alt+L, Alt+C, Alt+A, Alt+O | GST, Change, More than one method, + line, Combination, + payer, More |
| Space / Enter on an option row | Open or close it / skip it |
| Ctrl+Enter, Ctrl+Shift+Enter | Save, Save & add another |
| ? | Shortcut list |

Avoid Alt+D, Alt+E and Alt+F (browser menus) and Alt+G (Chrome opens Gemini).

## 3. Bulk add

- Four views at the top: **Expense**, **Personal**, **Income** (only that type, no Type column) and **All in one** (all three in one sheet, Type column, "new rows as" picker). Rows from every view are kept and **Save all** saves them together.
- Income rows have a visible **Tally (income)** column, default **Tally current expenses** (or Tally for future / Standalone). A note explains the choices; the footer shows "Tallied to current expenses".
- Keyboard: Enter → next cell (a new row at the end), Shift+Enter back, E / P / I on the Type cell, Ctrl+D copies the cell above, Alt+N adds a row, Alt+O opens the row's options, Alt+Backspace removes the row, Ctrl+Enter saves.
- The Options column becomes a drawer under the row: time, unlogged, change received (expense); done by, done to, add to main (personal); don't carry to next day (income). The ⋯ button shows how many are set.
- Phone: each row is a card.

## UI rules (must hold everywhere)

1. **Split ⇄ Pay with more than one method are one switch.** Picking Split turns the row on; picking another type turns it off; turning the row on picks Split; turning it off goes back to the type used before Split.
2. **Off means not saved.** A row that is off (GST, Change received, More than one method, Combination, fuel box) is not sent, and the server ignores its fields too.
3. **At least one.** While Combination is on there is at least one payer; while More than one method is on there is at least one line. The last × Remove is disabled; turning the row off removes them all.
4. **Two lines fill each other:** with exactly two payment lines, typing one fills the other with the balance. The breakdown must match the bill (amount + GST, or "you paid" when Combination has payers) before saving.
5. **GST:** turning it on moves the cursor to GST amount; bill = amount + GST.
6. **Change:** the amount stays the real cost; "came back by" never lists Split.
7. **Category and subcategory:** changing the category resets the subcategory to None; picking a subcategory in the list sets both; a new subcategory is created only on save; Me and Voluntary show no subcategory strip.
8. **Fuel box** shows only for a Petrol/Fuel category (main or sub), normal expenses only.
9. **Combination** uses Payment type as what *you* paid with; payer names come from saved friends; the payment method is stored for every payer (existing rule).
10. **Bulk add:** changing a row's type clears its category and options (income starts on Tally current expenses); switching views never deletes rows; Ctrl+D on Category only copies from a row of the same type; empty rows are skipped; any problem row blocks Save all and is marked.
11. **Categories:** one level; Me and Voluntary cannot move or get subcategories; names are unique among siblings; archiving a main category archives its subcategories; Delete is disabled (with the reason) when it has expenses or subcategories.
12. **Income close-out:** closing never changes the Daily Cash Register unless the user picks "add an adjustment".

## Order of work (on the branch)

1. Settings tabs, category tree, dialog and colours
2. Shared dropdown script, Add expense, personal pop-up (+ edit forms if wanted)
3. Bulk add sheet
4. Income close-out
