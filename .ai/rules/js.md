---
paths:
  - 'resources/js/**'
---

# Js

## Keyboard shortcuts: never Alt+D, Alt+E, Alt+F or Alt+G
Chrome opens Gemini on Alt+G (it fired on the second press even with preventDefault), and Alt+D/E/F belong to browser menus. Include GST is Alt+X. Pick new Alt shortcuts outside these and add a check to tests/Browser/expense_forms_test.py.

## Add/Edit forms: Enter never saves, Ctrl+Enter does
Expense, personal expense and income forms (.xf) are keyboard-first: Enter (Shift+Enter) moves to the next (previous) field via window.focusNextField and must never submit; Ctrl+Enter saves, Ctrl+Shift+Enter saves & adds another. Choice fields are chip strips (1–9, ← →). Income uses resources/js/income-form.js with finance/income/_form.blade.php (Alt+K don't carry, Alt+O more). The user asked for this; covered by tests/Browser/expense_forms_test.py.

## Food & Snacks form is an .xf keyboard-first form too
resources/views/food/_form.blade.php + resources/js/food-form.js follow the expense/income form rules: Enter never saves, Ctrl+Enter saves, Ctrl+Shift+Enter saves & adds another (server redirects to food.index?add=1, form reopens). Shortcuts: Alt+N item row, Alt+X GST, Alt+S snack/tea, Alt+O more. Expense tracking (none/separate/sub_item/voluntary) and payment method are chips; the link picker shows only for sub_item and the payment chips only when an expense is created. The server requires parent_expense_id for sub_item. Covered by tests/Browser/expense_forms_test.py.
