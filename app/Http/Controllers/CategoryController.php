<?php

namespace App\Http\Controllers;

use App\Models\ActivityCategory;
use App\Models\AuditLog;
use App\Models\ExpenseCategory;
use App\Models\FoodCategory;
use App\Models\PersonalExpenseCategory;
use App\Services\CategoryMergeService;
use App\Services\CategoryTreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    /** A colour is always a #rrggbb hex value. */
    private const COLOR_RULES = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

    /**
     * Store a new expense category
     */
    public function storeExpense(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('expense_categories', 'name')
                    ->where(fn ($query) => $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->id))),
            ],
            'color' => self::COLOR_RULES,
            'color_link' => ['nullable', Rule::in(['shade', 'same'])],
            'add_another' => ['nullable', 'boolean'],
            'icon' => 'nullable|string|max:20',
            'parent_id' => ['nullable', 'integer'],
        ], $this->takenNameMessage($request));

        $parent = $this->resolveNewParent($request, 'expense', $validated['parent_id'] ?? null);

        ExpenseCategory::create([
            'user_id' => $request->user()->id,
            'parent_id' => $parent?->id,
            'name' => $validated['name'],
            ...$this->resolveColor($validated, $parent, '#6366f1'),
            'icon' => $validated['icon'] ?? '💸',
        ]);

        return $this->backAfterStore($request, 'expense', $parent, $parent ? "Subcategory '{$parent->name} → {$validated['name']}' added!" : "Category '{$validated['name']}' added!");
    }

    public function updateExpense(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $this->authorizeExpenseCategory($request, $category);

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:80',
                Rule::unique('expense_categories', 'name')
                    ->ignore($category->id)
                    ->where(fn ($query) => $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->id))),
            ],
            'color' => self::COLOR_RULES,
            'color_link' => ['nullable', Rule::in(['shade', 'same'])],
            'icon' => ['nullable', 'string', 'max:20'],
        ], $this->takenNameMessage($request));

        $category->update([
            'name' => $validated['name'],
            ...$this->resolveColor($validated, $category->parent, $category->color ?? '#6366f1', $category),
            'icon' => $validated['icon'] ?? $category->icon,
        ]);

        app(CategoryTreeService::class)->syncLinkedColors($category->refresh());

        return back()->with('success', "Category '{$category->name}' updated!");
    }

    public function destroyExpense(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $this->authorizeExpenseCategory($request, $category);

        if ($category->expenses()->withTrashed()->exists()) {
            return back()->with('error', "Category '{$category->name}' has expenses and cannot be deleted. Archive it instead.");
        }

        if ($category->newQuery()->where('merged_into_id', $category->id)->exists()) {
            return back()->with('error', "Other categories are merged into '{$category->name}'. Bring them back first, or archive it instead.");
        }

        if ($category->children()->exists()) {
            return back()->with('error', "Category '{$category->name}' has subcategories. Move them or make them main categories first.");
        }

        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    /**
     * Own categories can be managed by their owner; shared (system) categories only by an Admin.
     */
    private function authorizeExpenseCategory(Request $request, ExpenseCategory $category): void
    {
        $ownsCategory = $category->user_id !== null && (int) $category->user_id === (int) $request->user()->id;

        abort_unless($ownsCategory || ($category->user_id === null && $request->user()->isAdmin()), 403);
    }

    /**
     * Store a new food category
     */
    public function storeFood(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'color' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:20',
        ]);

        FoodCategory::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'color' => $validated['color'] ?? '#f59e0b',
            'icon' => $validated['icon'] ?? '🍽️',
        ]);

        return back()->with('success', "Food category '{$validated['name']}' added!");
    }

    public function destroyFood(Request $request, FoodCategory $category)
    {
        if ($category->user_id !== $request->user()->id) {
            abort(403);
        }
        $category->delete();

        return back()->with('success', 'Food category deleted.');
    }

    /**
     * Store a new activity category
     */
    public function storeActivity(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'color' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:20',
        ]);

        ActivityCategory::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'color' => $validated['color'] ?? '#8b5cf6',
            'icon' => $validated['icon'] ?? '🎯',
        ]);

        return back()->with('success', "Activity category '{$validated['name']}' added!");
    }

    public function destroyActivity(Request $request, ActivityCategory $category)
    {
        if ($category->user_id !== $request->user()->id) {
            abort(403);
        }
        $category->delete();

        return back()->with('success', 'Activity category deleted.');
    }

    /**
     * Store a new personal expense category
     */
    public function storePersonal(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'color' => self::COLOR_RULES,
            'color_link' => ['nullable', Rule::in(['shade', 'same'])],
            'add_another' => ['nullable', 'boolean'],
            'icon' => 'nullable|string|max:20',
            'parent_id' => ['nullable', 'integer'],
        ]);

        $parent = $this->resolveNewParent($request, 'personal', $validated['parent_id'] ?? null);

        PersonalExpenseCategory::create([
            'user_id' => $request->user()->id,
            'parent_id' => $parent?->id,
            'name' => $validated['name'],
            ...$this->resolveColor($validated, $parent, '#ec4899'),
            'icon' => $validated['icon'] ?? '🛍️',
        ]);

        return $this->backAfterStore($request, 'personal', $parent, $parent ? "Personal subcategory '{$parent->name} → {$validated['name']}' added!" : "Personal expense category '{$validated['name']}' added!");
    }

    public function updatePersonal(Request $request, PersonalExpenseCategory $category)
    {
        if ($category->user_id && (int) $category->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'color' => self::COLOR_RULES,
            'color_link' => ['nullable', Rule::in(['shade', 'same'])],
            'icon' => 'nullable|string|max:20',
        ]);

        $category->update([
            'name' => $validated['name'],
            ...$this->resolveColor($validated, $category->parent, $category->color ?? '#ec4899', $category),
            'icon' => $validated['icon'] ?? $category->icon,
        ]);

        app(CategoryTreeService::class)->syncLinkedColors($category->refresh());

        return back()->with('success', "Personal expense category '{$category->name}' updated!");
    }

    public function destroyPersonal(Request $request, PersonalExpenseCategory $category): RedirectResponse
    {
        if ($category->user_id && (int) $category->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if ($category->personalExpenses()->withTrashed()->exists()) {
            return back()->with('error', "Category '{$category->name}' has personal expenses and cannot be deleted.");
        }

        if ($category->newQuery()->where('merged_into_id', $category->id)->exists()) {
            return back()->with('error', "Other categories are merged into '{$category->name}'. Bring them back first, or archive it instead.");
        }

        if ($category->children()->exists()) {
            return back()->with('error', "Category '{$category->name}' has subcategories. Move them or make them main categories first.");
        }

        $category->delete();

        return back()->with('success', 'Personal expense category deleted.');
    }

    /**
     * What moving a category would affect, shown in the warning before confirming.
     */
    public function movePreview(Request $request, CategoryTreeService $tree, string $type, int $id): JsonResponse
    {
        $category = $this->findManageableCategory($request, $tree, $type, $id);
        $validated = $request->validate(['parent_id' => ['nullable', 'integer']]);
        $newParent = filled($validated['parent_id'] ?? null) ? $tree->modelClass($type)::query()->find($validated['parent_id']) : null;

        if (filled($validated['parent_id'] ?? null) && $newParent === null) {
            return response()->json(['error' => 'That category is not available.'], 422);
        }

        $error = $tree->moveError($category, $newParent, $request->user()->id);
        if ($error !== null) {
            return response()->json(['error' => $error], 422);
        }

        return response()->json($tree->preview($category, $newParent, $request->user()->id));
    }

    /**
     * Moves a category under another main category, or makes a subcategory a main category again.
     */
    public function move(Request $request, CategoryTreeService $tree, string $type, int $id): RedirectResponse
    {
        $category = $this->findManageableCategory($request, $tree, $type, $id);
        $validated = $request->validate(['parent_id' => ['nullable', 'integer']]);
        $newParent = filled($validated['parent_id'] ?? null) ? $tree->modelClass($type)::query()->find($validated['parent_id']) : null;

        if (filled($validated['parent_id'] ?? null) && $newParent === null) {
            return back()->with('error', 'That category is not available.');
        }

        $error = $tree->moveError($category, $newParent, $request->user()->id);
        if ($error !== null) {
            return back()->with('error', $error);
        }

        $log = $tree->move($type, $category, $newParent);
        if ($newParent !== null) {
            $tree->syncLinkedColors($newParent);
        }

        return back()
            ->with('success', ($log->reason ?? 'Category moved').'. Totals, filters and statements now follow the new place.')
            ->with('category_move_undo', ['type' => $type, 'log' => $log->id]);
    }

    /**
     * Puts the categories of a move back where they were.
     */
    public function undoMove(Request $request, CategoryTreeService $tree, string $type, AuditLog $auditLog): RedirectResponse
    {
        abort_unless(in_array($type, CategoryTreeService::TYPES, true), 404);
        abort_unless((int) $auditLog->user_id === (int) $request->user()->id, 403);

        $error = $tree->undo($type, $auditLog);

        return $error !== null
            ? back()->with('error', $error)
            : back()->with('success', 'Move undone. The categories are back where they were.');
    }

    /**
     * What merging a category into another would affect, shown before confirming.
     */
    public function mergePreview(Request $request, CategoryTreeService $tree, CategoryMergeService $merger, string $type, int $id): JsonResponse
    {
        $category = $this->findManageableCategory($request, $tree, $type, $id);
        $target = $this->mergeTargetFrom($request, $tree, $type);
        $error = $target === null ? 'That category is not available.' : $merger->mergeError($category, $target, $request->user()->id);

        return $error !== null
            ? response()->json(['error' => $error], 422)
            : response()->json($merger->preview($category, $target, $request->user()->id));
    }

    /**
     * Moves every expense of a category to another one and puts the category away.
     */
    public function merge(Request $request, CategoryTreeService $tree, CategoryMergeService $merger, string $type, int $id): RedirectResponse
    {
        $category = $this->findManageableCategory($request, $tree, $type, $id);
        $target = $this->mergeTargetFrom($request, $tree, $type);
        $error = $target === null ? 'That category is not available.' : $merger->mergeError($category, $target, $request->user()->id);
        if ($error !== null) {
            return back()->with('error', $error);
        }

        $name = $this->mergedName($request, $type, $category, $target);
        $log = $merger->merge($type, $category, $target, $name);

        return back()
            ->with('success', $log->reason.'. You can bring it back any time from the Merged list.')
            ->with('category_merge_undo', ['type' => $type, 'id' => $category->id]);
    }

    /**
     * Brings a merged category back out with the expenses that came from it.
     */
    public function bringBack(Request $request, CategoryTreeService $tree, CategoryMergeService $merger, string $type, int $id): RedirectResponse
    {
        $category = $this->findManageableCategory($request, $tree, $type, $id);
        $error = $merger->bringBack($type, $category);

        return $error !== null
            ? back()->with('error', $error)
            : back()->with('success', "'{$category->name}' is back with the expenses that came from it.");
    }

    /**
     * The name chosen for the merged category: free to reuse either of the two names, not a third one.
     */
    private function mergedName(Request $request, string $type, ExpenseCategory|PersonalExpenseCategory $source, ExpenseCategory|PersonalExpenseCategory $target): string
    {
        $validated = $request->validate(['name' => ['nullable', 'string', 'max:80']]);
        $name = trim($validated['name'] ?? '');
        if ($name === '' || $name === $target->name) {
            return $name;
        }

        $targetIsOwn = $target->user_id !== null || $request->user()->isAdmin();
        if (! $targetIsOwn) {
            throw ValidationException::withMessages(['name' => "'{$target->name}' is a shared category, so only an Admin can rename it."]);
        }

        $taken = $type === 'expense' && $target->newQuery()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->whereKeyNot([$source->id, $target->id])
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => "Another category is already called '{$name}'."]);
        }

        return $name;
    }

    private function mergeTargetFrom(Request $request, CategoryTreeService $tree, string $type): ExpenseCategory|PersonalExpenseCategory|null
    {
        $validated = $request->validate(['target_id' => ['required', 'integer']]);

        return $tree->modelClass($type)::query()->find($validated['target_id']);
    }

    /**
     * The name of a merged category is still taken; say where to find it, as it is not in the lists.
     *
     * @return array<string, string>
     */
    private function takenNameMessage(Request $request): array
    {
        $merged = ExpenseCategory::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->where('name', (string) $request->string('name'))
            ->whereNotNull('merged_into_id')
            ->first();

        return $merged === null ? [] : ['name.unique' => "'{$merged->name}' was merged into '{$merged->mergeTarget()->name}'. Bring it back from the Merged list."];
    }

    /**
     * Own categories can be moved by their owner; shared (system) categories only by an Admin.
     */
    private function findManageableCategory(Request $request, CategoryTreeService $tree, string $type, int $id): ExpenseCategory|PersonalExpenseCategory
    {
        abort_unless(in_array($type, CategoryTreeService::TYPES, true), 404);
        $category = $tree->modelClass($type)::query()->findOrFail($id);
        $ownsCategory = $category->user_id !== null && (int) $category->user_id === (int) $request->user()->id;
        abort_unless($ownsCategory || ($category->user_id === null && $request->user()->isAdmin()), 403);

        return $category;
    }

    /**
     * The main category a new category is added under, or null for a new main category.
     */
    private function resolveNewParent(Request $request, string $type, int|string|null $parentId): ExpenseCategory|PersonalExpenseCategory|null
    {
        if (blank($parentId)) {
            return null;
        }

        $tree = app(CategoryTreeService::class);
        $parent = $tree->modelClass($type)::query()
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->find($parentId);

        if ($parent === null || $parent->parent_id !== null || $parent->is_archived || $tree->isProtected($parent)) {
            throw ValidationException::withMessages([
                'parent_id' => 'Choose an active main category to add the subcategory under.',
            ]);
        }

        return $parent;
    }

    /**
     * The colour and colour link to save. A subcategory follows its main category ("shade" is the default for a new one,
     * "same" is the exact colour); choosing a colour, or having no main category, gives it its own colour.
     *
     * @param  array<string, mixed>  $validated
     * @return array{color: string, color_link: ?string}
     */
    private function resolveColor(array $validated, ExpenseCategory|PersonalExpenseCategory|null $parent, string $fallback, ExpenseCategory|PersonalExpenseCategory|null $existing = null): array
    {
        $link = $validated['color_link'] ?? null;

        if ($parent === null) {
            return ['color' => $validated['color'] ?? $fallback, 'color_link' => null];
        }

        if ($link === null && ($validated['color'] ?? null) === null) {
            // New subcategory with no choice: shade of the main. Existing one with only a rename: unchanged.
            $link = $existing === null ? 'shade' : $existing->color_link;
        } elseif ($link === null) {
            return ['color' => $validated['color'], 'color_link' => null];
        }

        if ($link === null) {
            return ['color' => $fallback, 'color_link' => null];
        }

        $index = $existing === null
            ? $parent->children()->count()
            : $parent->children()->where('id', '<', $existing->id)->count();
        $color = $link === 'same' ? ($parent->color ?? $fallback) : app(CategoryTreeService::class)->shade($parent->color ?? $fallback, $index);

        return ['color' => $color, 'color_link' => $link];
    }

    /**
     * Back to Settings after adding a category. "Save & add another" asks the page to reopen the dialog on the same parent.
     */
    private function backAfterStore(Request $request, string $type, ExpenseCategory|PersonalExpenseCategory|null $parent, string $message): RedirectResponse
    {
        $response = back()->with('success', $message);

        if ($request->boolean('add_another')) {
            $response->with('category_add_another', ['type' => $type, 'parent_id' => $parent?->id]);
        }

        return $response;
    }
}
