<?php

namespace App\Http\Middleware;

use App\Models\ActivityCategory;
use App\Models\Concerns\HasSubcategories;
use App\Models\ExpenseCategory;
use App\Models\FamilyMember;
use App\Models\IncomeCategory;
use App\Models\MistakeCategory;
use App\Models\PersonalExpenseCategory;
use App\Services\OptionsService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * When "Other" is picked in a dropdown, the form also sends what was typed in the
 * box under it as `_other[n][field|value|save]`. This swaps "Other" for that text
 * before the controller runs, so every form keeps its normal validation:
 * - a category dropdown gets the id of the category with that name (created if missing);
 * - any other dropdown gets the typed text, and "Add to list" also saves it as a choice.
 * An empty box leaves "Other" as it was.
 */
class ResolveOtherChoices
{
    /** @var array<string, class-string<Model>> */
    private const CATEGORY_MODELS_BY_ROUTE = [
        'expenses.' => ExpenseCategory::class,
        'credits.' => ExpenseCategory::class,
        'classification.' => ExpenseCategory::class,
        'income.' => IncomeCategory::class,
        'personal-expenses.' => PersonalExpenseCategory::class,
        'activities.' => ActivityCategory::class,
        'mistakes.' => MistakeCategory::class,
        'lessons.' => MistakeCategory::class,
    ];

    /** @var array<string, class-string<Model>> */
    private const CATEGORY_MODELS_BY_BULK_ROW_TYPE = [
        'expense' => ExpenseCategory::class,
        'personal' => PersonalExpenseCategory::class,
        'income' => IncomeCategory::class,
    ];

    public function __construct(private readonly OptionsService $options) {}

    public function handle(Request $request, Closure $next): Response
    {
        $choices = $request->input('_other');

        if ($request->user() && is_array($choices)) {
            foreach ($choices as $choice) {
                if (is_array($choice)) {
                    $this->applyChoice($request, $choice);
                }
            }
        }

        $request->request->remove('_other');
        if ($request->isJson()) {
            $request->json()->remove('_other');
        }

        return $next($request);
    }

    /**
     * @param  array{field?: mixed, value?: mixed, save?: mixed}  $choice
     */
    private function applyChoice(Request $request, array $choice): void
    {
        $typedText = Str::of((string) ($choice['value'] ?? ''))->squish()->limit(100, '')->toString();
        $fieldPath = $this->toDotPath((string) ($choice['field'] ?? ''));

        if ($typedText === '' || $fieldPath === '' || $fieldPath === '_other' || str_starts_with($fieldPath, '_other.')) {
            return;
        }

        $currentValue = $request->input($fieldPath);
        if (! is_scalar($currentValue)) {
            return;
        }

        $fieldName = Str::afterLast($fieldPath, '.');
        $shouldSave = filter_var($choice['save'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($fieldName === 'category_id') {
            $categoryModel = $this->categoryModelFor($request, $fieldPath);
            $otherCategory = $categoryModel === null ? null : $this->otherCategory($categoryModel, $currentValue, $request->user()->id);
            if ($otherCategory === null) {
                return;
            }

            $this->setInput($request, $fieldPath, $this->findOrCreateCategory($categoryModel, $typedText, $request->user()->id, $otherCategory->parent_id ?? null)->getKey());

            return;
        }

        if (strcasecmp(trim((string) $currentValue), 'Other') !== 0) {
            return;
        }

        $this->setInput($request, $fieldPath, $typedText);

        if ($shouldSave) {
            // The people who paid a personal expense are family members, like Done by
            $this->saveAsChoice($fieldName === 'change_added_by' || (str_starts_with($fieldPath, 'people.') && $fieldName === 'name') ? 'done_by' : $fieldName, $typedText, $request->user()->id);
        }
    }

    /**
     * `rows[0][payment_method]` becomes `rows.0.payment_method`.
     */
    private function toDotPath(string $fieldName): string
    {
        return trim(str_replace(['[]', '[', ']'], ['', '.', ''], $fieldName), '.');
    }

    /**
     * @return class-string<Model>|null
     */
    private function categoryModelFor(Request $request, string $fieldPath): ?string
    {
        $routeName = (string) $request->route()?->getName();

        if ($routeName === 'bulk-entry.store') {
            $rowType = (string) $request->input(Str::beforeLast($fieldPath, '.').'.type', 'expense');

            return self::CATEGORY_MODELS_BY_BULK_ROW_TYPE[$rowType] ?? null;
        }

        foreach (self::CATEGORY_MODELS_BY_ROUTE as $routePrefix => $model) {
            if (str_starts_with($routeName, $routePrefix)) {
                return $model;
            }
        }

        return null;
    }

    /**
     * @param  class-string<Model>  $categoryModel
     */
    private function otherCategory(string $categoryModel, mixed $categoryId, int $userId): ?Model
    {
        if (! is_numeric($categoryId)) {
            return null;
        }

        $category = $categoryModel::query()
            ->whereKey((int) $categoryId)
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $userId))
            ->first();

        return $category !== null && strcasecmp(trim((string) $category->name), 'Other') === 0 ? $category : null;
    }

    /**
     * @param  class-string<Model>  $categoryModel
     */
    private function findOrCreateCategory(string $categoryModel, string $name, int $userId, ?int $parentId = null): Model
    {
        $existing = $categoryModel::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $userId))
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->orderByRaw('user_id IS NULL')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        // "Other" picked as a subcategory: the typed name becomes a subcategory of the same main category.
        $supportsSubcategories = in_array(HasSubcategories::class, class_uses_recursive($categoryModel), true);

        return $categoryModel::create([
            'user_id' => $userId,
            'name' => $name,
            ...($supportsSubcategories && $parentId !== null ? ['parent_id' => $parentId] : []),
        ]);
    }

    private function saveAsChoice(string $fieldName, string $text, int $userId): void
    {
        if (in_array($fieldName, ['done_by', 'done_to'], true)) {
            $alreadySaved = FamilyMember::query()
                ->where('user_id', $userId)
                ->whereRaw('LOWER(name) = ?', [Str::lower($text)])
                ->exists();

            if (! $alreadySaved && strcasecmp($text, 'Me') !== 0) {
                FamilyMember::create(['user_id' => $userId, 'name' => $text]);
            }

            return;
        }

        $optionType = match (true) {
            str_ends_with($fieldName, 'payment_method') => 'payment_method',
            $fieldName === 'source' => 'income_source',
            $fieldName === 'priority' => 'todo_priority',
            default => null,
        };

        if ($optionType === null) {
            return;
        }

        $alreadySaved = collect($this->options->names($optionType, $userId))
            ->contains(fn (string $name) => strcasecmp($name, $text) === 0);

        if (! $alreadySaved) {
            $this->options->create($optionType, $text, $userId);
        }
    }

    private function setInput(Request $request, string $fieldPath, mixed $value): void
    {
        $topLevelKey = Str::before($fieldPath, '.');

        if ($topLevelKey === $fieldPath) {
            $request->merge([$fieldPath => $value]);

            return;
        }

        $topLevelValue = $request->input($topLevelKey);
        if (! is_array($topLevelValue)) {
            return;
        }

        Arr::set($topLevelValue, Str::after($fieldPath, '.'), $value);
        $request->merge([$topLevelKey => $topLevelValue]);
    }
}
