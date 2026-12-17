<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\PersonalExpenseCategory;
use App\Models\PlannedEntry;
use App\Models\RecurringMark;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Predicted expenses and income on Coming up. "Make it real" opens the Add form filled in; saving that
 * form closes the prediction (PlannedEntry::markReal).
 */
class PlannedEntryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $planned = PlannedEntry::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return redirect()->route('coming-up.index')->with('success', $planned->name.' added to Coming up. It is not counted until you make it real.');
    }

    public function update(Request $request, PlannedEntry $planned): RedirectResponse
    {
        $this->authorizePlanned($request, $planned);
        $planned->update($this->validated($request));

        return redirect()->route('coming-up.index')->with('success', $planned->name.' saved.');
    }

    public function destroy(Request $request, PlannedEntry $planned): RedirectResponse
    {
        $this->authorizePlanned($request, $planned);
        $planned->delete();

        return back()->with('success', $planned->name.' removed from Coming up.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $userId = $request->user()->id;
        $validated = $request->validate([
            'book' => ['required', Rule::in(RecurringMark::BOOKS)],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'due_on' => ['required', 'date'],
            'category_id' => ['nullable', Rule::in(ExpenseCategory::query()->selectableFor($userId)->pluck('id'))],
            'personal_category_id' => ['nullable', Rule::in(PersonalExpenseCategory::query()->selectableFor($userId)->pluck('id'))],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['name.required' => 'Enter a name.', 'due_on.required' => 'Pick the date.']);

        return [
            ...$validated,
            'category_id' => $validated['book'] === 'normal' ? ($validated['category_id'] ?? null) : null,
            'personal_category_id' => $validated['book'] === 'personal' ? ($validated['personal_category_id'] ?? null) : null,
        ];
    }

    private function authorizePlanned(Request $request, PlannedEntry $planned): void
    {
        abort_if($planned->user_id !== $request->user()->id, 403);
        abort_if($planned->done_on !== null, 404);
    }
}
