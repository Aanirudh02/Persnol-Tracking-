{{-- Tips for a tidy category list. Advice only: nothing here is checked or enforced. --}}
@php
    $categoryRules = [
        ['Keep 8 to 12 main categories', 'The tabs stay short and one look shows where the money goes.'],
        ['Main = the area, sub = the detail', 'Food → Snacks, Vehicle → Petrol. A subcategory still counts in its main total.'],
        ['One meaning, one category', 'Two names for the same thing (Snacks and My Snacks) split the total. Merge them.'],
        ['Short names', 'One or two words, first letters capital, correct spelling: Mobile Recharge.'],
        ['Add a subcategory after about 5 expenses', 'For one or two, use the main category; the description already has the detail.'],
        ['Up to about 7 subcategories in one main', 'More than that is hard to scan. Merge the small ones.'],
        ['Not for people, shops or payment types', 'The form has its own fields for those.'],
        ['One colour per main category', 'Let subcategories use “Shade of” it. Avoid white and very pale colours: the dot disappears.'],
        ['Keep “Other” small', 'When the same kind of expense keeps landing there, give it its own category.'],
        ['Archive what you stopped using', 'Old expenses keep their category, and the lists get shorter.'],
    ];
    $categoryLayouts = [
        ['Simple', 'Main categories only. Fastest to fill in, least detail.', false, [
            ['Food', []], ['Vehicle', []], ['Home', []], ['Health', []], ['Recharge', []], ['College', []], ['Shopping', []], ['Other', []],
        ]],
        ['Balanced (suggested)', 'A few main categories, subcategories only where you spend often.', true, [
            ['Food', ['Snacks', 'Sweets', 'Hotel Food']],
            ['Vehicle', ['Petrol', 'Service']],
            ['Recharge', ['Mobile', 'TV', 'Internet']],
            ['Home', ['Groceries', 'Vegetables', 'Bills']],
            ['Health', ['Doctor', 'Medicine']],
            ['College', ['Fees', 'Xerox']],
            ['Temple', ['Kanikkai', 'Kuladeivam', 'Other Temples']],
            ['Functions', ['Birthday', 'Wedding']],
            ['Shopping', []],
            ['Other', []],
        ]],
        ['Detailed', 'More subcategories, for exact reports. Takes more care on each entry.', false, [
            ['Food', ['Breakfast', 'Lunch', 'Dinner', 'Snacks', 'Juice', 'Sweets']],
            ['Car', ['Fuel', 'Service', 'Insurance', 'Parking']],
            ['Scooter', ['Petrol', 'Service', 'Insurance']],
            ['Recharge', ['Mobile', 'TV', 'Internet', 'Apps']],
            ['Home', ['Groceries', 'Vegetables', 'Power', 'Water', 'Repairs']],
            ['Health', ['Doctor', 'Medicine', 'Tests']],
        ]],
    ];
    $categoryActions = [
        ['Merge into…', 'Both mean the same thing'],
        ['Move under…', 'It is a detail of a bigger category'],
        ['Make main category', 'A subcategory has grown important'],
        ['Archive', 'You no longer use it'],
    ];
@endphp
<div id="category-rules" style="margin: 0" class="hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-2xl w-full max-h-[90vh] flex flex-col border border-slate-200 dark:border-slate-800 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="category-rules-title">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 dark:border-slate-800 px-6 py-4">
            <div>
                <h3 id="category-rules-title" class="font-bold text-base text-slate-900 dark:text-white">Rules for a tidy category list</h3>
                <p class="mt-0.5 text-xs text-slate-500">Suggestions only. Nothing stops you from doing it your way.</p>
            </div>
            <button type="button" data-rules-close aria-label="Close" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
        </div>
        <div class="overflow-y-auto px-6 py-5 space-y-5">
            <ol class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                @foreach($categoryRules as [$rule, $why])
                    <li class="flex gap-3">
                        <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-indigo-50 text-[11px] font-extrabold text-indigo-700">{{ $loop->iteration }}</span>
                        <span class="min-w-0">
                            <span class="block text-sm font-bold text-slate-800 dark:text-slate-100">{{ $rule }}</span>
                            <span class="block text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ $why }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>

            <div class="space-y-2">
                <p class="text-xs font-bold text-slate-700 dark:text-slate-200">Example structures <span class="font-medium text-slate-500">· pick one, mix them, or make your own</span></p>
                @foreach($categoryLayouts as [$layout, $about, $isOpen, $mains])
                    <details name="category-layout" class="rounded-2xl border border-slate-200 dark:border-slate-700 px-4 py-3" @if($isOpen) open @endif>
                        <summary class="cursor-pointer text-sm font-bold text-slate-800 dark:text-slate-100">{{ $layout }} <span class="block text-xs font-medium text-slate-500 sm:inline">{{ $about }}</span></summary>
                        <ul class="mt-3 space-y-2">
                            @foreach($mains as [$main, $subs])
                                <li class="flex flex-wrap items-center gap-1.5 text-xs">
                                    <b class="min-w-20 text-slate-800 dark:text-slate-100">{{ $main }}</b>
                                    @foreach($subs as $sub)
                                        <span class="rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 font-semibold text-slate-600 dark:text-slate-300">{{ $sub }}</span>
                                    @endforeach
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>

            <div class="rounded-2xl bg-slate-50 dark:bg-slate-800 px-4 py-3">
                <p class="mb-2 text-xs font-bold text-slate-700 dark:text-slate-200">Which action to use (⋯ menu)</p>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-xs">
                    @foreach($categoryActions as [$action, $when])
                        <dt class="font-bold text-slate-800 dark:text-slate-100">{{ $action }}</dt>
                        <dd class="text-slate-500 dark:text-slate-400">{{ $when }}</dd>
                    @endforeach
                </dl>
            </div>

            <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-900">
                <b>Normal categories to move or merge, but not rename:</b> Food, Snacks, Petrol, Loan / Lending and Debt Repayment.
                The app files some expenses under these names, so after a rename it would create the old name again.
            </p>
        </div>
    </div>
</div>
