<?php

/*
 * Limits for finding entries that repeat and for Coming up. Every number the app uses for this is here.
 */
return [

    // How far back entries are read. The full history is read only when one item is opened.
    'look_back_months' => 24,

    // The middle gap between entries (in days) gives the timing; `entries` is how many different days are
    // needed before it is suggested. A gap in none of these becomes "Every N days".
    'timings' => [
        ['from' => 1, 'to' => 4, 'timing' => '1 day', 'entries' => 6],
        ['from' => 5, 'to' => 9, 'timing' => '1 week', 'entries' => 3],
        ['from' => 13, 'to' => 15, 'timing' => '2 week', 'entries' => 3],
        ['from' => 26, 'to' => 35, 'timing' => '1 month', 'entries' => 2],
        ['from' => 55, 'to' => 66, 'timing' => '2 month', 'entries' => 3],
        ['from' => 85, 'to' => 97, 'timing' => '3 month', 'entries' => 3],
        ['from' => 175, 'to' => 190, 'timing' => '6 month', 'entries' => 3],
        ['from' => 350, 'to' => 380, 'timing' => '1 year', 'entries' => 2],
    ],
    'other_gap_entries' => 3,

    // Not suggested when the gaps jump around: at least this part of them must be within
    // `regular_within` of the middle gap (0.4 = 40%). Daily items are not checked.
    'regular_share' => 0.5,
    'regular_within' => 0.4,

    // Short gaps (under 10 days) with long breaks are not daily or weekly: the average gap may be at most
    // this many times the middle one.
    'short_gap_breaks' => 2.5,

    // Not suggested when nothing was entered for this many turns (and at least this many days).
    'current_turns' => 3,
    'current_days' => 45,

    // Comes often but the gaps jump around: suggested as "No fixed time" after this many different days
    // within the last days.
    'often_entries' => 4,
    'often_days' => 90,

    // When the descriptions differ, a whole category can be suggested. Not these: they hold all kinds of
    // things. With fewer than `often_entries` days the amounts must be within this part of each other.
    'category_steady_within' => 0.25,
    'broad_categories' => [
        'other', 'others', 'personal', 'me', 'family', 'voluntary', 'archived / historical', 'loan / lending',
        'debt repayment', 'transfer', 'shopping', 'travel', 'tour', 'college', 'bills', 'health', 'entertainment',
    ],

    // "This now comes about every N days. Change it?" looks at the last gaps only, and stays quiet
    // when the new gap is within this part of the chosen timing.
    'recent_gaps' => 3,
    'timing_slack' => 0.3,

    // "Still running?" is asked after one whole extra turn; for daily items after this many days.
    'daily_quiet_days' => 10,

    // Expected amount: the last one when the price is steady, else the middle of the last few.
    'recent_amounts' => 6,
    'steady_within' => 0.1,

    // Coming up shows this many months.
    'coming_up_months' => 1,

    // "Is this the same item?": how alike two descriptions must be (percent), and how many are asked at once.
    'same_item_percent' => 88,
    'same_item_questions' => 5,

    // Amounts shown in the small trend line.
    'trend_points' => 8,
];
