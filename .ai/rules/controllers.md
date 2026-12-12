---
paths:
  - 'app/Http/Controllers/**'
---

# Controllers

## Keep Finance payment and voluntary rules
Persist the payment method for each saved-Friend payer on split expenses so the actual payment route remains clear in expense and statement views. Voluntary records remain stored and viewable, but must be excluded from expense totals, statements, and income-tally candidates.

## No category stays empty; never store or show "Other" for it
User decision 2026-12-12: normal expense and income category are optional and saved as NULL, shown as "No category" everywhere (lists, charts, statements). Personal expense category is required ("Pick a category."). Income Source is required; Bulk add rejects a blank income Source ("Pick a source.") instead of saving "Other". Bulk rows follow the same rules as their own Add forms. Select lists for an optional category must start with an empty "No category" option so the browser never picks the first category by itself.
