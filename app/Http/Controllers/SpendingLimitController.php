<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpenseCategory;
use App\Models\SpendingLimit;
use App\Services\AccessService;
use App\Services\SpendingLimitService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $categories = $this->categories($userId, $book);
        $categoryId = $categories->contains('id', $request->integer('category')) ? $request->integer('category') : 0;

        return view('finance.limits.index', [
            'books' => $books,
            'book' => $book,
            'period' => $period,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'now' => $this->limits->status($userId, [], $book)->concat($this->limits->categoryStatus($userId, $book)),
            'coming' => $this->limits->coming($userId, $book),
            'history' => $this->limits->history($userId, $book, $categoryId, $period),
            'canEdit' => $this->access->allowsHere(self::PAGES[$book].'.edit'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $book = $request->validate(['book' => ['required', Rule::in(array_keys(SpendingLimitService::BOOKS))]])['book'];
        $this->checkBook($book);
        $isSingle = $request->input('repeats') === 'one';
        $isMonth = $request->input('period') === 'month';
        $isOff = $request->boolean('is_off');
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', Rule::in($this->categories($request->user()->id, $book)->pluck('id'))],
            'period' => ['required', Rule::in(array_keys(SpendingLimitService::PERIODS))],
            'repeats' => ['required', 'in:one,every'],
            'month' => [Rule::requiredIf($isSingle && $isMonth), 'nullable', 'date_format:Y-m'],
            'date' => [Rule::requiredIf($isSingle && ! $isMonth), 'nullable', 'date_format:Y-m-d'],
            'is_off' => ['sometimes', 'boolean'],
            'amount' => [Rule::requiredIf(! $isOff), 'nullable', 'numeric', 'min:1', 'max:9999999999'],
        ], [
            'category_id.in' => 'Pick a category from the list.',
            'month.required' => 'Pick the month.',
            'date.required' => 'Pick a date.',
            'amount.required' => 'Enter the limit.',
            'amount.min' => 'Enter 1 or more.',
        ]);
        $date = match (true) {
            ! $isSingle => today(),
            $isMonth => Carbon::createFromFormat('!Y-m', $validated['month']),
            default => Carbon::createFromFormat('!Y-m-d', $validated['date']),
        };
        if (SpendingLimitService::range($validated['period'], $date)[1]->lt(today())) {
            throw ValidationException::withMessages([$isMonth ? 'month' : 'date' => 'This is over. Pick one that is running or still to come.']);
        }

        $limit = $this->limits->set(
            $request->user()->id, $book, (int) ($validated['category_id'] ?? 0), $validated['period'], $isSingle, $date,
            $isOff ? null : (float) $validated['amount'],
        );
        $when = $isSingle ? SpendingLimitService::nameOf($limit->period, $limit->starts_on) : "every {$limit->period}";

        return $this->backTo($book)->with('success', $isOff ? "No limit for {$when}." : 'Limit of ₹'.number_format($limit->amount, 2)." saved for {$when}.");
    }

    public function destroy(Request $request, SpendingLimit $limit): RedirectResponse
    {
        abort_if($limit->user_id !== $request->user()->id, 403);
        $this->checkBook($limit->book);
        $this->limits->remove($limit);

        return $this->backTo($limit->book)->with('success', $limit->is_single ? 'Back to the usual limit, if there is one.' : 'Limit removed. Earlier times keep theirs.');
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

    private function backTo(string $book): RedirectResponse
    {
        return redirect()->route('limits.index', $book === 'normal' ? [] : ['book' => $book]);
    }

    private function checkBook(string $book): void
    {
        abort_unless($this->access->allowsHere(self::PAGES[$book].'.edit'), 403);
    }

    /**
     * Voluntary spending is in no total, so a limit would never count anything.
     *
     * @return Collection<int, ExpenseCategory|PersonalExpenseCategory>
     */
    private function categories(int $userId, string $book): Collection
    {
        return SpendingLimitService::BOOKS[$book]::query()->selectableFor($userId)->with('parent')->get()->toBase()
            ->reject(fn (ExpenseCategory|PersonalExpenseCategory $category): bool => (bool) $category->is_voluntary)
            ->values();
    }
}
