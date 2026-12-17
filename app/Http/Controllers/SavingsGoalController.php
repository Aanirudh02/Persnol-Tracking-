<?php

namespace App\Http\Controllers;

use App\Models\SavingsGoal;
use App\Services\SavingsGoalService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SavingsGoalController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $goal = SavingsGoal::create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return redirect()->route('savings.index')->with('success', 'Goal '.$goal->name.' saved.');
    }

    public function update(Request $request, SavingsGoal $goal, SavingsGoalService $goals): RedirectResponse
    {
        abort_if($goal->user_id !== $request->user()->id, 403);
        $goals->update($goal, $this->validated($request, $goal));

        return redirect()->route('savings.index')->with('success', 'Goal '.$goal->name.' saved.');
    }

    public function destroy(Request $request, SavingsGoal $goal): RedirectResponse
    {
        abort_if($goal->user_id !== $request->user()->id, 403);
        $goal->delete();

        return redirect()->route('savings.index')->with('success', 'Goal '.$goal->name.' deleted. Its savings are still there.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SavingsGoal $goal = null): array
    {
        $isTaken = function (string $attribute, mixed $value, Closure $fail) use ($request, $goal): void {
            $same = SavingsGoal::query()->where('user_id', $request->user()->id)->when($goal, fn ($query) => $query->whereKeyNot($goal->id))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $value))]);
            if ($same->exists()) {
                $fail('You already have a goal with this name.');
            }
        };

        return $request->validate([
            'name' => ['required', 'string', 'max:100', $isTaken],
            'target_amount' => ['required', 'numeric', 'min:1', 'max:9999999999'],
            'target_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['name.required' => 'Enter a name.', 'target_amount.required' => 'Enter how much you want to save.']);
    }
}
