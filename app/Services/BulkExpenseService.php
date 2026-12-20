<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseGroup;
use App\Models\ExpenseStatement;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PersonalExpenseGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bulk actions on the Expenses and Personal expenses lists. Both lists behave the same; every
 * action runs in one transaction, checks that each record is the user's, and writes an audit log.
 *
 * The type is 'normal' or 'personal'.
 */
class BulkExpenseService
{
    /** Actions offered on the Active tab and on the Archived tab. */
    public const ACTIVE_ACTIONS = ['category', 'group', 'add_to_group', 'settle', 'reopen', 'archive', 'classification', 'statement', 'delete'];

    public const PERSONAL_ACTIONS = ['done', 'record_normal'];

    public const ARCHIVED_ACTIONS = ['restore', 'delete'];

    public function __construct(
        private ExpenseListQuery $listQuery,
        private ExpenseDeletionService $deletion,
        private ExpenseGroupingService $grouping,
        private FinanceService $financeService,
        private ExpenseFormInput $formInput,
        private CategoryTreeService $tree,
        private CategoryMergeService $merges,
        private PersonalCopyService $copies,
    ) {}

    /**
     * The ticked records, or everything the list's filters match ("Select all N results").
     * Refuses ids that are not the user's.
     *
     * @return Collection<int, Expense|PersonalExpense>
     */
    public function selection(string $type, int $userId, Request $request): Collection
    {
        $status = $request->input('status', 'active') === 'archived' ? 'archived' : 'active';

        if ($request->boolean('select_all')) {
            $filters = new Request([...(array) $request->input('filters', []), 'status' => $status]);
            $query = $this->listQuery->for($type, $userId, $filters);
            $query->inCategory($filters->input('category_id'));

            return $this->nonEmpty($query->with($this->relations($type))->orderBy('id')->get());
        }

        $ids = collect($request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:5000'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Tick at least one row.'])['ids'])->map(fn ($id): int => (int) $id)->unique()->values();

        $model = $this->model($type);
        abort_if($model::withTrashed()->where('user_id', $userId)->whereKey($ids->all())->count() !== $ids->count(), 403, 'Some of those expenses are not yours.');

        $query = $model::query()->where('user_id', $userId)->whereKey($ids->all());
        $this->listQuery->inTab($query, $status);
        $records = $query->with($this->relations($type))->orderBy('id')->get();

        if ($records->count() !== $ids->count()) {
            throw ValidationException::withMessages(['ids' => 'The list changed since you ticked these. Reload the page and tick them again.']);
        }

        return $records;
    }

    /**
     * What an action would do, shown before anything changes.
     *
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @return array<string, mixed>
     */
    public function preview(string $type, int $userId, string $action, Collection $records): array
    {
        $skipped = [];
        $eligible = $records->filter(function ($record) use ($action, &$skipped): bool {
            $reason = $this->skipReason($action, $record);
            if ($reason !== null) {
                $skipped[] = $this->skippedLine($record, $reason);
            }

            return $reason === null;
        })->values();

        $preview = [
            'count' => $records->count(),
            'total' => $this->totalOf($records),
            'eligible_count' => $eligible->count(),
            'eligible_total' => $this->totalOf($eligible),
            'skipped' => $skipped,
            'categories' => $records
                ->groupBy(fn ($record): string => $record->category?->label ?? 'No category')
                ->map(fn (Collection $group, string $label): array => ['label' => $label, 'count' => $group->count(), 'total' => $this->totalOf($group)])
                ->sortByDesc('total')
                ->values()
                ->all(),
            'copies' => 0,
            'whole_groups' => ['groups' => 0, 'expenses' => 0],
        ];

        if ($action === 'category' && $type === 'normal') {
            $preview['copies'] = PersonalExpense::query()->where('user_id', $userId)->whereIn('expense_id', $records->pluck('id'))->count();
        }

        if ($action === 'delete') {
            $whole = $this->wholeGroups($type, $records);
            $preview['whole_groups'] = ['groups' => $whole->count(), 'expenses' => $whole->sum(fn (array $group): int => $group['records']->count())];
        }

        return $preview;
    }

    /**
     * Carry the action out.
     *
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    public function apply(string $type, int $userId, string $action, Collection $records, Request $request): array
    {
        if ($request->filled('expected_count') && (int) $request->input('expected_count') !== $records->count()) {
            throw ValidationException::withMessages(['ids' => 'The list changed since you opened this. Close it and try again.']);
        }

        return DB::transaction(function () use ($type, $userId, $action, $records, $request): array {
            if ($action === 'category') {
                return $this->changeCategory($type, $userId, $records, $request);
            }

            $skipped = [];
            $eligible = $records->filter(function ($record) use ($action, &$skipped): bool {
                $reason = $this->skipReason($action, $record);
                if ($reason !== null) {
                    $skipped[] = $this->skippedLine($record, $reason);
                }

                return $reason === null;
            })->values();

            return match ($action) {
                'delete' => $this->delete($type, $records, $eligible, $skipped, $request),
                'group' => $this->group($type, $userId, $eligible, $skipped, $request),
                'add_to_group' => $this->addToGroup($type, $userId, $eligible, $skipped, $request),
                'settle' => $this->each($type, $action, $eligible, $skipped, fn ($record) => $record->markClosed(), 'marked as settled'),
                'reopen' => $this->each($type, $action, $eligible, $skipped, fn ($record) => $record->reopen(), 'reopened'),
                'archive' => $this->each($type, $action, $eligible, $skipped, fn ($record) => $this->deletion->archive($record), 'archived'),
                'restore' => $this->each($type, $action, $eligible, $skipped, fn ($record) => $this->deletion->restore($record), 'restored'),
                'record_normal' => $this->each($type, $action, $eligible, $skipped, fn (PersonalExpense $record) => $record->syncLinkedNormalExpense(), 'recorded as normal expenses'),
                'classification' => $this->changeClassification($type, $eligible, $skipped, $request),
                'done' => $this->changeDone($eligible, $skipped, $request),
                'statement' => $this->statement($type, $userId, $eligible, $skipped, $request),
            };
        });
    }

    /**
     * Put back the categories and classifications of one bulk change, on the expenses that still
     * have what that change gave them.
     *
     * @return array{restored: int, kept: int}
     */
    public function undo(string $type, int $userId, AuditLog $log): array
    {
        if ($log->module !== $this->auditModule($type) || (int) $log->user_id !== $userId) {
            abort(403);
        }
        if ($log->action !== 'bulk_category') {
            throw ValidationException::withMessages(['undo' => 'This change was already undone.']);
        }

        return DB::transaction(function () use ($type, $userId, $log): array {
            $restored = 0;
            $kept = 0;

            foreach (['normal', 'personal'] as $kind) {
                $after = $log->new_values[$kind] ?? [];
                if ($after === []) {
                    continue;
                }

                $before = $log->old_values[$kind] ?? [];
                $categories = $this->categoryModel($kind);
                $records = $this->model($kind)::withTrashed()->where('user_id', $userId)->whereKey(array_keys($after))->get()->keyBy('id');
                $this->merges->keepItemsOfOlderStatements($kind, $this->categoryIdsIn($before, $after));

                foreach ($after as $id => $fields) {
                    $record = $records->get((int) $id);
                    if ($record === null || (isset($fields['category_id']) && (int) $record->category_id !== (int) $fields['category_id'])) {
                        $kept += $kind === $type ? 1 : 0;

                        continue;
                    }

                    $changed = false;
                    foreach ($fields as $field => $value) {
                        $old = $before[$id][$field] ?? null;
                        if ((string) $record->{$field} !== (string) $value || ($field === 'category_id' && $old !== null && ! $categories::query()->whereKey($old)->exists())) {
                            continue;
                        }
                        $record->{$field} = $old;
                        $changed = true;
                    }

                    if ($changed) {
                        $record->save();
                        $restored += $kind === $type ? 1 : 0;
                    } elseif ($kind === $type) {
                        $kept++;
                    }
                }
            }

            AuditService::log(
                module: $this->auditModule($type),
                recordId: $log->record_id,
                action: 'bulk_category_undo',
                oldValues: $log->new_values,
                newValues: $log->old_values,
                reason: 'Undo of change #'.$log->id,
            );
            $log->update(['action' => 'bulk_category_undone']);

            return ['restored' => $restored, 'kept' => $kept];
        });
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function changeCategory(string $type, int $userId, Collection $records, Request $request): array
    {
        $input = $request->validate([
            'category_id' => ['required', 'integer'],
            'subcategory' => ['nullable', 'string', 'max:20'],
            'new_subcategory' => ['required_if:subcategory,new', 'nullable', 'string', 'max:80'],
            'classification' => ['nullable', app(ExpenseClassificationService::class)->rule($userId)],
            'personal_category_id' => ['nullable', 'integer'],
        ], [
            'category_id.required' => 'Pick a category.',
            'new_subcategory.required_if' => 'Type the name of the new subcategory.',
        ]);

        $target = $this->targetCategory($type, $userId, (int) $input['category_id'], (string) ($input['subcategory'] ?? ''), $input['new_subcategory'] ?? null);
        $classification = app(ExpenseClassificationService::class)->nameOf($input['classification'] ?? null, $userId);

        $skipped = [];
        $eligible = $records->filter(function ($record) use (&$skipped): bool {
            $reason = $this->skipReason('category', $record);
            if ($reason !== null) {
                $skipped[] = $this->skippedLine($record, $reason);
            }

            return $reason === null;
        })->values();

        // The other half of each pair: the personal expense behind a "[Personal]" row, or the copy of a personal one
        $partnerType = $type === 'normal' ? 'personal' : 'normal';
        $personalTarget = $type === 'personal' ? $target : null;
        if ($type === 'normal') {
            $partners = PersonalExpense::query()->where('user_id', $userId)->whereIn('expense_id', $eligible->pluck('id'))->get();
            if ($partners->isNotEmpty() && filled($input['personal_category_id'] ?? null)) {
                $personalTarget = PersonalExpenseCategory::query()->selectableFor($userId)->whereNull('merged_into_id')->whereKey($input['personal_category_id'])->first();
                if ($personalTarget === null) {
                    throw ValidationException::withMessages(['personal_category_id' => 'Pick a personal category from the list.']);
                }
            }
        } else {
            $partners = Expense::query()->where('user_id', $userId)->whereKey($eligible->pluck('expense_id')->filter()->all())->get();
        }
        $partnerTarget = match (true) {
            $partners->isEmpty() => null,
            $type === 'normal' => $personalTarget,
            default => $this->copies->normalCategoryFor($target, $userId),
        };

        $this->pinStatements($type, $eligible, $target->id);
        if ($partnerTarget !== null) {
            $this->pinStatements($partnerType, $partners, $partnerTarget->id);
        }

        $before = ['normal' => [], 'personal' => []];
        $after = ['normal' => [], 'personal' => []];
        $change = function (string $kind, Expense|PersonalExpense $record, ?int $categoryId) use (&$before, &$after, $classification): bool {
            $old = ['category_id' => $record->category_id, 'classification' => $record->classification];
            if ($categoryId !== null) {
                $record->category_id = $categoryId;
            }
            if ($classification !== null) {
                $record->classification = $classification;
            }
            if (! $record->isDirty()) {
                return false;
            }
            $record->save();

            foreach ($old as $field => $value) {
                if ($record->wasChanged($field)) {
                    $before[$kind][(string) $record->id][$field] = $value;
                    $after[$kind][(string) $record->id][$field] = $record->{$field};
                }
            }

            return true;
        };

        $changed = $eligible->filter(fn ($record): bool => $change($type, $record, $target->id))->count();
        $partners->each(fn ($record) => $change($partnerType, $record, $partnerTarget?->id));

        if ($before['normal'] === [] && $before['personal'] === []) {
            return $this->result($eligible->isEmpty() ? 'No expenses changed.' : 'Nothing to change: they are already there.', $skipped);
        }

        $log = AuditService::log(
            module: $this->auditModule($type),
            recordId: $target->id,
            action: 'bulk_category',
            oldValues: $before,
            newValues: $after,
            reason: "Moved {$changed} expense(s) to '{$target->label}'",
        );

        $already = $eligible->count() - $changed;

        return $this->result(
            $this->expenses($changed).' changed'.($already > 0 ? " ({$already} already there)" : ''),
            $skipped,
            $log->id,
        );
    }

    private function targetCategory(string $type, int $userId, int $mainId, string $subcategory, ?string $newName): ExpenseCategory|PersonalExpenseCategory
    {
        $class = $this->categoryModel($type);
        $main = $class::query()->selectableFor($userId)->whereNull('merged_into_id')->whereNull('parent_id')->whereKey($mainId)->first();
        if ($main === null) {
            throw ValidationException::withMessages(['category_id' => 'Pick a category from the list.']);
        }

        $target = match (true) {
            $subcategory === 'new' => $this->formInput->subcategoryFor($type === 'personal' ? 'personal' : 'expense', $main->id, (string) $newName, $userId),
            $subcategory !== '' => $class::query()->selectableFor($userId)->whereNull('merged_into_id')->where('parent_id', $main->id)->whereKey((int) $subcategory)->first(),
            default => $main,
        };

        if ($target === null) {
            throw ValidationException::withMessages(['subcategory' => 'Pick a subcategory of '.$main->name.'.']);
        }

        // Voluntary categories decide what counts in totals, which a bulk change must not do
        if ($target instanceof ExpenseCategory && $target->is_voluntary) {
            throw ValidationException::withMessages(['category_id' => $target->name.' is a voluntary category, which changes the totals. Change those one by one with Edit.']);
        }

        return $target;
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     */
    private function pinStatements(string $type, Collection $records, int $targetId): void
    {
        if ($records->isEmpty()) {
            return;
        }

        $ids = $records->pluck('category_id')->push($targetId)->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $this->merges->keepItemsOfOlderStatements($type, $ids);
    }

    /**
     * @param  array<string, array<string, mixed>>  $before
     * @param  array<string, array<string, mixed>>  $after
     * @return array<int, int>
     */
    private function categoryIdsIn(array $before, array $after): array
    {
        return collect($before)->concat($after)->pluck('category_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @param  Collection<int, Expense|PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function delete(string $type, Collection $records, Collection $eligible, array $skipped, Request $request): array
    {
        $whole = $this->wholeGroups($type, $records);
        $ungrouped = 0;

        if ($whole->isNotEmpty()) {
            $mode = $request->validate(
                ['group_mode' => ['required', 'in:delete,ungroup']],
                ['group_mode.required' => 'Choose what happens to the whole group.'],
            )['group_mode'];

            if ($mode === 'ungroup') {
                $keep = $whole->flatMap(fn (array $group) => $group['records']->pluck('id'))->all();
                $eligible = $eligible->reject(fn ($record): bool => in_array($record->id, $keep, true))->values();
                $skipped = [];
                $records->reject(fn ($record): bool => in_array($record->id, $keep, true))->each(function ($record) use (&$skipped): void {
                    $reason = $this->skipReason('delete', $record);
                    if ($reason !== null) {
                        $skipped[] = $this->skippedLine($record, $reason);
                    }
                });
                $whole->each(fn (array $group) => $this->grouping->dissolve($group['group']));
                $ungrouped = $whole->count();
            }
        }

        $groups = collect();
        $permanent = 0;
        $moved = 0;
        foreach ($eligible as $record) {
            $gone = $this->deletion->isPermanent($record);
            $groups = $groups->concat($this->deletion->delete($record, null, $gone));
            $gone ? $permanent++ : $moved++;
        }
        $this->deletion->dissolveSmallGroups($groups);

        $this->log($type, 'delete', $eligible, ['permanent' => $permanent, 'archived' => $moved, 'ungrouped' => $ungrouped]);

        $message = collect([
            $moved > 0 ? $this->expenses($moved).' deleted (kept in Archived)' : null,
            $permanent > 0 ? $this->expenses($permanent).' permanently deleted' : null,
            $ungrouped > 0 ? $ungrouped.' '.($ungrouped === 1 ? 'group' : 'groups').' ungrouped' : null,
        ])->filter()->implode(', ');

        return $this->result($message !== '' ? $message : 'Nothing was deleted.', $skipped);
    }

    /**
     * Groups of which every expense in this tab is ticked.
     *
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @return Collection<int, array{group: mixed, records: Collection<int, Expense|PersonalExpense>}>
     */
    private function wholeGroups(string $type, Collection $records): Collection
    {
        $column = $type === 'personal' ? 'personal_expense_group_id' : 'expense_group_id';
        $relation = $type === 'personal' ? 'personalExpenseGroup' : 'expenseGroup';

        return $records
            // The Archived tab lists every row on its own
            ->reject(fn ($record): bool => $record->{$column} === null || $record->is_archived || $record->trashed())
            ->groupBy($column)
            ->filter(function (Collection $members) use ($type, $column): bool {
                $query = $this->model($type)::query()->where($column, $members->first()->{$column});
                $this->listQuery->inTab($query, 'active');

                return $members->count() > 1 && $members->count() === $query->count();
            })
            ->map(fn (Collection $members): array => ['group' => $members->first()->{$relation}, 'records' => $members])
            ->values();
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function group(string $type, int $userId, Collection $eligible, array $skipped, Request $request): array
    {
        $name = $request->validate(['name' => ['nullable', 'string', 'max:255']])['name'] ?? null;

        if ($eligible->count() < 2) {
            throw ValidationException::withMessages(['ids' => 'Tick at least two expenses that are not already in a group.']);
        }

        $this->grouping->create($type, $userId, $eligible->sortByDesc('date')->values(), $name);
        $this->log($type, 'group', $eligible);

        return $this->result($this->expenses($eligible->count()).' grouped', $skipped);
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function addToGroup(string $type, int $userId, Collection $eligible, array $skipped, Request $request): array
    {
        $groupId = $request->validate(['group_id' => ['required', 'integer']], ['group_id.required' => 'Pick a group.'])['group_id'];
        $model = $type === 'personal' ? PersonalExpenseGroup::class : ExpenseGroup::class;
        $group = $model::query()->where('user_id', $userId)->find($groupId);
        abort_if($group === null, 403, 'That group is not yours.');

        $this->grouping->add($group, $eligible);
        $this->log($type, 'add_to_group', $eligible, ['group_id' => $group->id]);

        return $this->result($this->expenses($eligible->count()).' added to "'.$group->name.'"', $skipped);
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function each(string $type, string $action, Collection $eligible, array $skipped, callable $change, string $done): array
    {
        $eligible->each(fn ($record) => $change($record));
        $this->log($type, $action, $eligible);

        return $this->result($this->expenses($eligible->count()).' '.$done, $skipped);
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function changeClassification(string $type, Collection $eligible, array $skipped, Request $request): array
    {
        $tags = app(ExpenseClassificationService::class);
        $userId = $request->user()->id;
        $classification = $tags->nameOf($request->validate(
            ['classification' => ['required', $tags->rule($userId)]],
            ['classification.required' => 'Pick a classification.'],
        )['classification'], $userId);

        $before = $eligible->mapWithKeys(fn ($record): array => [$record->id => $record->classification])->all();
        $eligible->each(fn ($record) => $record->update(['classification' => $classification]));
        $this->log($type, 'classification', $eligible, ['classification' => $classification], ['classification' => $before]);

        return $this->result($this->expenses($eligible->count()).' marked '.$classification, $skipped);
    }

    /**
     * @param  Collection<int, PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function changeDone(Collection $eligible, array $skipped, Request $request): array
    {
        $input = $request->validate([
            'done_by' => ['nullable', 'string', 'max:100'],
            'done_to' => ['nullable', 'string', 'max:100'],
        ]);

        $values = array_filter(['done_by' => $input['done_by'] ?? null, 'done_to' => $input['done_to'] ?? null], fn ($value): bool => filled($value));
        if ($values === []) {
            throw ValidationException::withMessages(['done_by' => 'Change Done by, Done to, or both.']);
        }
        if (($values['done_to'] ?? null) === '__none__') {
            $values['done_to'] = null;
        }

        $before = $eligible->mapWithKeys(fn ($record): array => [$record->id => $record->only(array_keys($values))])->all();
        $eligible->each(fn ($record) => $record->update($values));
        $this->log('personal', 'done', $eligible, $values, ['before' => $before]);

        return $this->result($this->expenses($eligible->count()).' changed', $skipped);
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $eligible
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function statement(string $type, int $userId, Collection $eligible, array $skipped, Request $request): array
    {
        $title = $request->validate(['title' => ['nullable', 'string', 'max:255']])['title'] ?? null;

        if ($eligible->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'None of these can go in a statement.']);
        }

        $ids = $eligible->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $statement = ExpenseStatement::create([
            'user_id' => $userId,
            'title' => filled($title) ? $title : ExpenseStatement::nextTitle($userId, $type),
            'type' => $type,
            'period_type' => 'all',
            'custom_expense_ids' => $ids,
            'total_amount' => ExpenseStatement::countedNetSum($this->model($type)::query()->whereKey($ids), $type),
        ]);
        $this->log($type, 'statement', $eligible, ['statement_id' => $statement->id]);

        $result = $this->result('Statement created with '.$this->expenses($eligible->count()), $skipped);
        $result['redirect'] = route('statements.show', $statement);

        return $result;
    }

    /**
     * Why the action leaves this record out, or null. Settle, group and statements are not edits,
     * so the edit window does not apply to them.
     */
    private function skipReason(string $action, Expense|PersonalExpense $record): ?string
    {
        if ($record->is_approximate) {
            return 'Approximate: change it in Approximation';
        }
        $locked = ! $this->financeService->canEdit('expense', $record);

        return match ($action) {
            'done' => match (true) {
                $locked => 'Locked',
                $record instanceof PersonalExpense && $record->payers->isNotEmpty() => 'Several people paid: edit it by itself',
                default => null,
            },
            'category', 'classification' => $locked ? 'Locked' : null,
            'archive' => $locked ? 'Locked' : null,
            'delete' => $this->deletion->blockReason($record)['short']
                ?? ($this->deletion->isLinked($record) ? 'Linked to a credit or debt: delete it by itself' : null),
            'settle' => $record->is_closed ? 'Already settled' : null,
            'reopen' => $record->is_closed ? null : 'Not settled',
            'group', 'add_to_group' => $record->{$record instanceof PersonalExpense ? 'personal_expense_group_id' : 'expense_group_id'} !== null ? 'Already in a group' : null,
            'statement' => match (true) {
                $record instanceof Expense && $record->parent_id !== null => 'Sub-items are not listed in statements',
                (bool) $record->is_voluntary => 'Voluntary expenses are not listed in statements',
                default => null,
            },
            'record_normal' => match (true) {
                $record instanceof PersonalExpense && $record->linkedExpense !== null => 'Already recorded as a normal expense',
                $record instanceof PersonalExpense && $record->payers->isNotEmpty() && $record->myPart() <= 0 => 'You paid nothing on this bill',
                default => null,
            },
            default => null,
        };
    }

    /**
     * @return array{label: string, reason: string}
     */
    private function skippedLine(Expense|PersonalExpense $record, string $reason): array
    {
        $name = $record->description ?: ($record->category?->name ?? 'Expense');

        return ['label' => $name.' · ₹'.number_format($record->totalAmount(), 2).' · '.$record->date->format('d M Y'), 'reason' => $reason];
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $old
     */
    private function log(string $type, string $action, Collection $records, array $new = [], array $old = []): void
    {
        if ($records->isEmpty()) {
            return;
        }

        $ids = $records->pluck('id')->values()->all();
        AuditService::log(
            module: $this->auditModule($type),
            recordId: (int) $ids[0],
            action: 'bulk_'.$action,
            oldValues: ['ids' => $ids, ...$old],
            newValues: $new === [] ? null : $new,
            reason: 'Bulk '.str_replace('_', ' ', $action).' of '.$this->expenses(count($ids)),
        );
    }

    /**
     * @param  array<int, array{label: string, reason: string}>  $skipped
     * @return array{message: string, skipped: array<int, array{label: string, reason: string}>, undo: ?int, redirect: ?string}
     */
    private function result(string $message, array $skipped, ?int $undo = null): array
    {
        return ['message' => $message, 'skipped' => $skipped, 'undo' => $undo, 'redirect' => null];
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     * @return Collection<int, Expense|PersonalExpense>
     */
    private function nonEmpty(Collection $records): Collection
    {
        if ($records->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'Nothing matches these filters any more.']);
        }

        return $records;
    }

    private function expenses(int $count): string
    {
        return $count.' '.($count === 1 ? 'expense' : 'expenses');
    }

    /**
     * @param  Collection<int, Expense|PersonalExpense>  $records
     */
    private function totalOf(Collection $records): float
    {
        return round((float) $records->sum(fn ($record): float => (float) $record->amount + (float) $record->gst_amount), 2);
    }

    public function auditModule(string $type): string
    {
        return $type === 'personal' ? 'personal_expense_bulk' : 'expense_bulk';
    }

    /**
     * @return class-string<Expense|PersonalExpense>
     */
    private function model(string $type): string
    {
        return $type === 'personal' ? PersonalExpense::class : Expense::class;
    }

    /**
     * @return class-string<ExpenseCategory|PersonalExpenseCategory>
     */
    private function categoryModel(string $type): string
    {
        return $this->tree->modelClass($type === 'personal' ? 'personal' : 'expense');
    }

    /**
     * @return array<int, string>
     */
    private function relations(string $type): array
    {
        return $type === 'personal'
            ? ['category.parent', 'personalExpenseGroup', 'linkedExpense', 'payers']
            : ['category.parent', 'expenseGroup'];
    }
}
