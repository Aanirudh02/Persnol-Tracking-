---
paths:
  - 'resources/js/**'
---

# Js

## Keyboard shortcuts: never Alt+D, Alt+E, Alt+F or Alt+G
Chrome opens Gemini on Alt+G (it fired on the second press even with preventDefault), and Alt+D/E/F belong to browser menus. Include GST is Alt+X. Pick new Alt shortcuts outside these and add a check to tests/Browser/expense_forms_test.py.

## Add/Edit forms: Enter never saves, Ctrl+Enter does
Expense, personal expense and income forms (.xf) are keyboard-first: Enter (Shift+Enter) moves to the next (previous) field via window.focusNextField and must never submit; Ctrl+Enter saves, Ctrl+Shift+Enter saves & adds another. Choice fields are chip strips (1–9, ← →). Income uses resources/js/income-form.js with finance/income/_form.blade.php (Alt+K don't carry, Alt+O more). The user asked for this; covered by tests/Browser/expense_forms_test.py.
