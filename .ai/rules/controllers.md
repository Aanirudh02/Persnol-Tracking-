---
paths:
  - 'app/Http/Controllers/**'
---

# Controllers

## Keep Finance payment and voluntary rules
Persist the payment method for each saved-Friend payer on split expenses so the actual payment route remains clear in expense and statement views. Voluntary records remain stored and viewable, but must be excluded from expense totals, statements, and income-tally candidates.

## No category stays empty; never store or show "Other" for it
User decision 2026-12-12 (revised the same day): every expense needs a category — normal expense, Quick Add, Bulk add expense rows and personal expense ("Pick a category."); a sub-item takes its parent's category. Income category stays optional (NULL, shown as "No category"); income Source is required, and Bulk add rejects a blank Source ("Pick a source.") instead of saving "Other". Old expenses saved without a category stay NULL and show "No category" (never "Other"). Bulk rows follow the same rules as their own Add forms. A required category select starts with an empty "Choose a category" option so the browser never picks one by itself.
