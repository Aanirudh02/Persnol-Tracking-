<?php

namespace App\Services;

use App\Models\FoodEntry;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PersonalExpensePayer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The personal expense made from Personal food items. It follows the items it was made from.
 */
class FoodPersonalExpenseService
{
    public function __construct(private PersonalPayerService $payers) {}

    /**
     * @param  array{description: string, amount: float, gst_amount: float, date: string, time: string, payment_method: string, is_voluntary: bool, done_by: ?string, my_part: ?string}  $data
     */
    public function create(int $userId, bool $isSnack, array $data): PersonalExpense
    {
        $doneBy = filled($data['done_by']) ? trim($data['done_by']) : PersonalExpensePayer::ME;
        $expense = PersonalExpense::create([
            'user_id' => $userId,
            'category_id' => $this->category($userId, $isSnack)->id,
            'description' => Str::limit($data['description'], 250),
            'amount' => $data['amount'],
            'gst_amount' => $data['gst_amount'],
            'date' => $data['date'],
            'time' => $data['time'],
            'payment_method' => $data['payment_method'],
            'notes' => '(From Food / Snack log)',
            'done_by' => $doneBy,
            'classification' => app(ExpenseClassificationService::class)->standard($userId),
            'is_voluntary' => $data['is_voluntary'],
            'is_archived' => false,
        ])->refresh();

        $isMine = strcasecmp($doneBy, PersonalExpensePayer::ME) === 0;
        $myPart = $data['my_part'] ?? ($this->payers->defaultChoice($userId) ?: 'none');
        $this->payers->applyMyPart(new Request(['my_part' => $isMine ? $myPart : 'none']), $expense);

        return $expense;
    }

    /**
     * The expense equals its items; with none left it goes, so it stops being counted. One that is settled,
     * or was changed to several people or methods, is left as it is.
     */
    public function sync(int $personalExpenseId): void
    {
        $expense = PersonalExpense::query()->find($personalExpenseId);
        if (! $expense || $expense->is_closed || $expense->payers->isNotEmpty() || $expense->paymentLines->isNotEmpty()) {
            return;
        }

        $entries = FoodEntry::query()->where('personal_expense_id', $personalExpenseId)->where('auto_create_expense', true)->get();
        if ($entries->isEmpty()) {
            $expense->removeLinkedNormalExpense();
            $expense->delete();

            return;
        }

        $expense->update([
            'amount' => round((float) $entries->sum('amount'), 2),
            'gst_amount' => round((float) $entries->sum('gst_amount'), 2),
            'description' => Str::limit($entries->pluck('item_name')->implode(', '), 250),
            'date' => $entries->min('date'),
        ]);
        if ($expense->expense_id !== null) {
            $expense->syncLinkedNormalExpense();
        }
    }

    private function category(int $userId, bool $isSnack): PersonalExpenseCategory
    {
        $name = $isSnack ? 'Snacks' : 'Food';

        return PersonalExpenseCategory::query()->selectableFor($userId)->whereRaw('LOWER(name) = ?', [strtolower($name)])->first()
            ?? PersonalExpenseCategory::create([
                'user_id' => $userId, 'name' => $name, 'icon' => $isSnack ? 'cookie' : 'utensils', 'color' => '#f97316', 'is_archived' => false,
            ]);
    }
}
