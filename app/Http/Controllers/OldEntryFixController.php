<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Income;
use App\Services\OldEntryFixService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings → Fix old entries (Phase 2.5b): turn old "Change" incomes and voluntary expenses
 * into change, paid back, refund or given back, one pair at a time, with a preview and Undo.
 */
class OldEntryFixController extends Controller
{
    public function __construct(private readonly OldEntryFixService $fixes) {}

    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $incomes = $this->fixes->candidateIncomes($userId)
            ->map(fn (Income $income): array => ['income' => $income, 'targets' => $this->fixes->targetExpensesFor($income)]);
        $expenses = $this->fixes->candidateExpenses($userId)
            ->map(fn (Expense $expense): array => ['expense' => $expense, 'targets' => $this->fixes->targetIncomesFor($expense)]);

        return view('settings.old_entries.index', [
            'incomes' => $incomes,
            'expenses' => $expenses,
            'recentFixes' => $this->fixes->recentFixes($userId),
            'modeLabels' => OldEntryFixService::MODE_LABELS,
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        [$mode, $income, $expense] = $this->pair($request);

        try {
            $preview = $this->fixes->preview($mode, $income, $expense);
        } catch (ValidationException $exception) {
            return redirect()->route('old-entries.index')->withErrors($exception->errors());
        }

        return view('settings.old_entries.preview', ['preview' => $preview, 'modeLabels' => OldEntryFixService::MODE_LABELS]);
    }

    public function convert(Request $request): RedirectResponse
    {
        [$mode, $income, $expense] = $this->pair($request);

        try {
            $this->fixes->apply($mode, $income, $expense);
        } catch (ValidationException $exception) {
            return redirect()->route('old-entries.index')->withErrors($exception->errors());
        }

        return redirect()->route('old-entries.index')->with('success', 'Converted. The cash register closing is unchanged. You can undo it below.');
    }

    public function undo(Request $request, AuditLog $log): RedirectResponse
    {
        if ($log->user_id !== null && $log->user_id !== $request->user()->id) {
            abort(403);
        }

        try {
            $this->fixes->undo($log);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('success', 'Fix undone. The old entries are back as they were.');
    }

    /**
     * @return array{0: string, 1: Income, 2: Expense}
     */
    private function pair(Request $request): array
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:'.implode(',', array_keys(OldEntryFixService::MODE_LABELS))],
            'income_id' => ['required', 'integer'],
            'expense_id' => ['required', 'integer'],
        ]);

        $userId = $request->user()->id;

        return [
            $validated['mode'],
            Income::query()->where('user_id', $userId)->findOrFail($validated['income_id']),
            Expense::query()->where('user_id', $userId)->findOrFail($validated['expense_id']),
        ];
    }
}
