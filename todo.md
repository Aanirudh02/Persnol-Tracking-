# To do

Written 2026-12-18. What is left before the project is mostly done, in the order to do it. Tick an item when it is pushed and add its commit.

## Next, in this order

- [x] **1. Limits for a chosen day, week or month, with follow-up** (534c3ae)
- [ ] **2. Fix Quick record** (the "+" window: Expense, Income, Food, Scooter, Activity, Mistake, Note)
  - To ask: what goes wrong today, and which tabs to keep.
- [ ] **3. Odometer on or off for each client**
  - Today Vehicles and Odometer are one permission, so the odometer cannot be turned off alone.
  - To ask: is a client a person who logs in, and does the admin switch it or each person for themselves?
- [ ] **4. Reports re-engineering**
  - Waits for the owner's description. Don't start before that.
- [ ] **5. Fix Calendar and Timeline**
  - To ask: what goes wrong today.

## Still open from before

- [ ] Security: M1 to M7 in [`mediumissue.md`](mediumissue.md) are marked open (status of 2026-10-07). Check each against today's code first, because the permissions work came later and may have fixed some.
- [ ] Money and data: M14, M16 and M20, the rest of M13 and M19, and the Low list in the same file. Check these the same way.
- [ ] Sort order for statements and notes: questions in [`progress.md`](progress.md), "Pending request". Some lists got sorting later.

Suspended by the owner, not counted as left: Accounts (3A), Personal money (3B), the rest of Daily To-Do (5: postponing, repeating, morning review) and Shop. Notes in sections (4) and a minimal To-do came with item 2. See [`progress.md`](progress.md).

## Prompt for item 1

```text
Do a requirement analysis for limits on normal and personal expenses in this Laravel app. Do not write code yet.

What I want, in my words: "Now the thing is that in limit for normal or personal expense. For that day, that week, that month and can be followed up."

Read first: CLAUDE.md, .ai/rules/index.md and the rules it points to (above all "Limits warn and never block" in .ai/rules/app.md), todo.md, app/Services/SpendingLimitService.php, resources/views/settings/tabs/choices.blade.php, tests/Feature/SpendingLimitTest.php.

How it works today:
- Settings, My choices has tabs Normal expenses and Personal expenses. Each has limits in all (a month, a week from Monday, a day) and limits by category (a month only).
- One amount repeats for every month, week or day. There is no limit for one particular day, week or month.
- They are saved as JSON per person in user_settings: normal_limits, personal_limits, category_limits. Only today's amount is kept, so changing it changes how past periods would look.
- What is left shows on the add and edit expense forms and in the Finance Hub, only for the current day, week and month. The Hub warns from 80%.
- Limits only warn. Saving an expense is never refused. Keep that.

Work out, and ask me with AskUserQuestion where it is my decision:
1. A limit for one chosen day, week or month (for example only this December): does it replace the repeating one for that time?
2. Follow-up: what do I see afterwards? For example a history of each day, week and month with limit, spent, and left or over.
3. When a limit changes, do past periods keep the limit they had then?
4. Is money left over carried to the next period, or does each one start fresh?
5. Do category limits also need a day, a week and a chosen period?
6. Where does the follow-up live: Finance Hub, a page of its own, or Settings? Is a reminder wanted?
7. An expense added, edited or deleted later with an old date: the history should follow it.

Then give me: the requirements in plain words, cases with sample amounts, the screens for computer and phone, the data changes (migrations only add, I run them on production myself), the tests, and the steps in order. Wait for my OK before building.
```
