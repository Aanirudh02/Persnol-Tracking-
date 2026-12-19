<?php

namespace App\Http\Controllers;

use App\Services\AccessService;
use App\Services\SpendingLimitService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SpendingLimitController extends Controller
{
    private const PAGES = ['normal' => 'expenses', 'personal' => 'personal-expenses'];

    public function __construct(private SpendingLimitService $limits, private AccessService $access) {}

    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $books = array_filter(
            ['normal' => 'Normal expenses', 'personal' => 'Personal expenses'],
            fn (string $book): bool => $this->access->allowsHere(self::PAGES[$book].'.view'),
            ARRAY_FILTER_USE_KEY,
        );
        $book = array_key_exists((string) $request->string('book'), $books) ? (string) $request->string('book') : (string) array_key_first($books);
        $period = array_key_exists((string) $request->string('period'), SpendingLimitService::PERIODS) ? (string) $request->string('period') : 'month';
        $categories = $this->limits->choices($userId, $book);
        $categoryId = $categories->contains('id', $request->integer('category')) ? $request->integer('category') : 0;

        return view('finance.limits.index', [
            'books' => $books,
            'book' => $book,
            'period' => $period,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'now' => $this->limits->status($userId, [], $book)->concat($this->limits->categoryStatus($userId, $book)),
            'history' => $this->limits->history($userId, $book, $categoryId, $period),
            // They are set in Settings, which is only ever a person's own
            'canSet' => $this->access->owner() === null && $this->access->allowsHere(self::PAGES[$book].'.edit'),
        ]);
    }

    /**
     * All the rows of Settings → My choices → My limits at once.
     */
    public function store(Request $request): RedirectResponse
    {
        $sent = $request->validate([
            'limits' => ['nullable', 'array:'.implode(',', array_keys(self::PAGES))],
            'limits.*' => ['array', 'max:100'],
            'limits.*.*' => ['array'],
            'known' => ['nullable', 'array'],
            'known.*' => ['integer'],
        ]);
        $userId = $request->user()->id;
        $books = array_filter(self::PAGES, fn (string $page): bool => $this->access->allowsHere($page.'.edit'));
        abort_if(array_diff_key($sent['limits'] ?? [], $books) !== [], 403);

        $rules = [];
        foreach ($sent['limits'] ?? [] as $book => $rows) {
            $categories = $this->limits->choices($userId, $book)->pluck('id');
            foreach ($rows as $index => $row) {
                $isSingle = ($row['repeats'] ?? null) === 'one';
                $isMonth = ($row['period'] ?? null) === 'month';
                $rules += collect([
                    'category_id' => ['nullable', 'integer', Rule::in($categories)],
                    'period' => ['required', Rule::in(array_keys(SpendingLimitService::PERIODS))],
                    'repeats' => ['required', 'in:one,every'],
                    'month' => [Rule::requiredIf($isSingle && $isMonth), 'nullable', 'date_format:Y-m'],
                    'date' => [Rule::requiredIf($isSingle && ! $isMonth), 'nullable', 'date_format:Y-m-d'],
                    'amount' => [Rule::requiredIf(! $isSingle), 'nullable', 'numeric', 'min:1', 'max:9999999999'],
                ])->mapWithKeys(fn (array $rule, string $field): array => ["limits.{$book}.{$index}.{$field}" => $rule])->all();
            }
        }
        $checked = $rules === [] ? [] : $request->validate($rules, [
            'limits.*.*.category_id.in' => 'Pick a category from the list.',
            'limits.*.*.month.required' => 'Pick the month.',
            'limits.*.*.date.required' => 'Pick a date.',
            'limits.*.*.amount.required' => 'Enter the limit.',
            'limits.*.*.amount.min' => 'Enter 1 or more.',
        ])['limits'];

        $byBook = $this->rowsByBook($checked);
        foreach (array_keys($books) as $book) {
            $this->limits->save($userId, $book, $byBook[$book] ?? [], array_map(intval(...), $sent['known'] ?? []));
        }

        return redirect()->to(route('settings.index').'#choices')->with('success', 'Your limits are saved.');
    }

    /**
     * @param  array<string, array<int|string, array<string, mixed>>>  $limits
     * @return array<string, list<array{category_id: int, period: string, is_single: bool, date: CarbonInterface, amount: ?float}>>
     */
    private function rowsByBook(array $limits): array
    {
        $byBook = [];
        $problems = [];
        foreach ($limits as $book => $rows) {
            $seen = [];
            foreach ($rows as $index => $row) {
                $isSingle = $row['repeats'] === 'one';
                $field = $row['period'] === 'month' ? 'month' : 'date';
                $date = match (true) {
                    ! $isSingle => today(),
                    $field === 'month' => Carbon::createFromFormat('!Y-m', $row['month']),
                    default => Carbon::createFromFormat('!Y-m-d', $row['date']),
                };
                $start = SpendingLimitService::range($row['period'], $date)[0]->toDateString();
                $key = implode('|', [(int) ($row['category_id'] ?? 0), $row['period'], $isSingle ? $start : 'every']);
                if ($isSingle && SpendingLimitService::isOver($row['period'], $date)) {
                    $problems["limits.{$book}.{$index}.{$field}"] = 'This is over. Pick one that is running or still to come.';
                } elseif (isset($seen[$key])) {
                    $problems["limits.{$book}.{$index}.period"] = 'This limit is already above.';
                }
                $seen[$key] = true;
                $byBook[$book][] = [
                    'category_id' => (int) ($row['category_id'] ?? 0), 'period' => $row['period'], 'is_single' => $isSingle, 'date' => $date,
                    'amount' => isset($row['amount']) ? round((float) $row['amount'], 2) : null,
                ];
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        return $byBook;
    }

    /**
     * Close the result of last week or last month in the Finance Hub.
     */
    public function seen(Request $request): RedirectResponse
    {
        $key = $request->validate(['key' => ['required', 'string', 'regex:/^(normal|personal)-(week|month)-\d{4}-\d\d-\d\d$/']])['key'];
        $this->checkBook((string) strtok($key, '-'));
        $this->limits->closeResult($request->user()->id, $key);

        return back();
    }

    private function checkBook(string $book): void
    {
        abort_unless($this->access->allowsHere(self::PAGES[$book].'.edit'), 403);
    }
}
