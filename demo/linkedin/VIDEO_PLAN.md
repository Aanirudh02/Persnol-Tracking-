# ExpenseHub LinkedIn video: recording plan

About 2 minutes 10 seconds, 1920×1080, 30 fps. Real screen recordings of the demo app with fictional data.
Captions are burned in and also exported as `.srt`. Timings, labels and captions all come from
`scenes.json`; change them there.

## Before recording

- [ ] Demo app running: `python demo/linkedin/run_demo_app.py` (see `README.md`). Sign in as the demo person.
- [ ] Check the demo data looks right before you record anything: open each page in the table below once.
      If a page shows something different from what its caption says (e.g. no recurring suggestion),
      change the caption in `scenes.json` to what the page really shows. Never edit the screen.
- [ ] Record between 09:00 and 20:50 (no wake-up or sleep prompt), and not on Sunday evening (petrol reminder).
- [ ] Browser: Chrome, a fresh profile (no bookmarks bar, no extensions), window maximised, zoom 110–125% so
      text is readable on a phone. Hide the Windows taskbar. Notifications off (Focus assist).
- [ ] Recorder: OBS (window capture, 1920×1080, 30 fps, MP4/MKV) or Xbox Game Bar (Win+Alt+R).
- [ ] One recording per scene, saved as `demo/linkedin/clips/<scene id>.mp4`. Record 2–3 seconds longer than
      the scene; the builder cuts it to length. Move the mouse slowly; pause on what the caption names.

## Scene by scene

Labels (top-left) are drawn by `build_video.py`. Transitions are a 0.3 s fade between every scene, nothing
else. Zooms are optional: add them in Clipchamp (built into Windows 11) or record at a higher browser zoom.

| # | Time | Scene | What to show (real pages) | Zoom / focus | On-screen label |
| --- | --- | --- | --- | --- | --- |
| 1 | 0:00–0:07 | Intro card | Drawn by the builder | — | ExpenseHub · Everyday money for me and my family |
| 2 | 0:07–0:16 | Dashboard | `/dashboard`: Spent today, Total Monthly Spend, Payment Category Balances. Scroll slowly once | Payment Category Balances | Dashboard |
| 3 | 0:16–0:28 | Add an expense | Finance → Expenses → Add. Type: 240, "Team lunch", category Food, UPI. Use Enter between fields, Ctrl+Enter to save | The form, then the "saved" message | Add an expense · Ctrl+Enter saves |
| 4 | 0:28–0:38 | Expense list | Expenses list with the new row on top. Click the Food tab, then Utilities to show Electricity / Broadband / Mobile recharge | Category tabs and the category badges | Expenses by category |
| 5 | 0:38–0:54 | Daily cash register | Finance → Daily Cash Register. Pick the 18th (freelance income in, lunch out) or the 8th (Gym membership marked [Personal]). Point at Opening, Income, Expense, Closing for Cash, UPI and Bank Transfer | The day's row, then the transactions breakdown | Daily cash register · Opening + Income − Expenses = Closing |
| 6 | 0:54–1:05 | Personal & household | Finance → Personal expenses: "Done by" Amma (Monthly groceries, Vegetables and fruits), then a "Done by Me" row | The Done by column | Personal & household expenses |
| 7 | 1:05–1:17 | Family money | Finance → Family: Amma, Appa, Kavya in hand. Open Amma: started with, + ₹8,000 household money, − groceries | Amma's in-hand amount | Family money · balance in hand |
| 8 | 1:17–1:29 | Recurring | Finance → Recurring: a suggestion (Electricity bill), then the tracked list (House rent, Broadband). Then Coming up with next dates | The suggestion, then the next dates | Recurring · Coming up |
| 9 | 1:29–1:39 | Friends | Finance → Credits: Rahul (partly paid), Karthik (due in two weeks), Sneha (paid). Open one to show its payments | Status and what is still due | Credits & debts with friends |
| 10 | 1:39–1:50 | Petrol & reports | Petrol: switch between Activa 6G and Swift, odometer column. Then Reports → Make a PDF for last month | Odometer column; the report sheet | Petrol by vehicle · Reports |
| 11 | 1:50–2:05 | Tech stack card | Drawn by the builder | — | How it's built |
| 12 | 2:05–2:10 | Closing card | Drawn by the builder (add `--name "Your Name"`) | — | ExpenseHub · Thanks for watching |

If you record early in a month (before the 8th), pick days from last month in scene 5.

## Voice-over script

Calm, normal speed (about 150 words a minute). Read it while the finished silent video plays so the timing
matches the captions, or skip the voice: the captions carry everything.

1. *(Intro)* This is ExpenseHub, a web app I built with Laravel to track my own and my family's everyday money.
2. *(Dashboard)* Everything here is fictional demo data. The dashboard shows today's spending, the month's total, and the balance of each payment method.
3. *(Add)* Adding an expense is quick: amount, description, category and how I paid. The form is keyboard-first. Enter moves to the next field, and Ctrl+Enter saves.
4. *(List)* The new expense appears in the list. Category tabs filter it, and a category can have subcategories, like Utilities: electricity, broadband and mobile recharge.
5. *(Register)* The daily cash register works like a cash book. For each payment method, cash, UPI and bank, it starts from the opening balance, adds income, subtracts expenses, and shows the closing balance. Personal expenses I paid myself are included, marked Personal.
6. *(Personal)* Personal expenses are a separate book. Household spending is recorded under whoever paid: here, my mother's groceries from the money I gave her.
7. *(Family)* Family money shows what each member has in hand: what they started with, plus what they received, minus what they gave or spent. It is worked out from the entries each time.
8. *(Recurring)* ExpenseHub notices entries that repeat, like the electricity bill, and suggests tracking them. Tracked items, like rent and broadband, show their next date under Coming up.
9. *(Friends)* Money lent to friends, or borrowed from them, is tracked with every repayment, so I always know what is still due.
10. *(Petrol, reports)* Petrol fills are recorded per vehicle with the odometer reading, and Reports turn any period into a summary I can save as a PDF.
11. *(Stack)* It's built with Laravel 13 on PHP 8.4, with Blade, Tailwind CSS and Vite, MySQL locally and PostgreSQL in production. Laravel's migrations, validation, authentication and Eloquent let me focus on the money rules, not the plumbing.
12. *(Close)* Thanks for watching.

## Captions

`captions.srt` (34 captions, at most 2 lines, under 20 characters a second). The builder burns them in
(white on a dark box, bottom centre) and writes `output/expensehub-linkedin-demo.srt` to upload as well.

## Closing screen

Dark navy card, centred: **ExpenseHub** / Thanks for watching / "Your Name · Built with Laravel".
No logos of other companies, no claims.

## Build

```powershell
winget install Gyan.FFmpeg                       # once
python demo/linkedin/build_video.py --name "Your Name" [--voiceover voice.m4a]
```

Then watch `demo/linkedin/output/expensehub-linkedin-demo.mp4` end to end, on a phone too, before posting.
