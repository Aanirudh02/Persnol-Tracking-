<?php

namespace App\Http\Controllers;

use App\Models\ActivityCategory;
use App\Models\AuditLog;
use App\Models\CustomAnswer;
use App\Models\CustomQuestion;
use App\Models\ExpenseCategory;
use App\Models\FoodCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\PersonalExpenseCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\CloudinaryService;
use App\Services\IncomeCloseOutService;
use App\Services\OptionsService;
use App\Services\SpendingLimitService;
use App\Services\WalletService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingController extends Controller
{
    /**
     * Download the authenticated user's application data as a portable JSON backup.
     */
    public function exportJson(Request $request): StreamedResponse
    {
        $user = $request->user();
        $excludedTables = [
            'cache',
            'cache_locks',
            'failed_jobs',
            'job_batches',
            'jobs',
            'password_reset_tokens',
            'sessions',
        ];
        $tables = [];

        foreach (Schema::getTables() as $tableInfo) {
            $table = $tableInfo['name'] ?? $tableInfo['tablename'] ?? null;
            if (! $table || in_array($table, $excludedTables, true)) {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            if (in_array('user_id', $columns, true)) {
                $tables[$table] = DB::table($table)
                    ->where('user_id', $user->id)
                    ->get()
                    ->map(fn ($row): array => (array) $row)
                    ->all();
            }
        }

        $payload = [
            'format' => 'lifetracker-json-backup',
            'version' => 1,
            'exported_at' => Carbon::now()->toIso8601String(),
            'database_driver' => DB::connection()->getDriverName(),
            'user' => collect($user->toArray())->except([
                'password',
                'remember_token',
            ])->all(),
            'tables' => $tables,
        ];

        return response()->streamDownload(function () use ($payload): void {
            echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }, 'lifetracker-backup-'.now()->format('Y-m-d-His').'.json', [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    /**
     * Download a spreadsheet-friendly CSV for a selected personal data module.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'in:expenses,income,petrol,friends,notes,trips'],
        ]);

        $table = match ($validated['module']) {
            'expenses' => 'expenses',
            'income' => 'incomes',
            'petrol' => 'fuel_entries',
            'friends' => 'friends',
            'notes' => 'notes',
            'trips' => 'scooter_trips',
        };
        $rows = DB::table($table)->where('user_id', $request->user()->id)->get()->map(fn ($row): array => (array) $row);

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            if ($rows->isNotEmpty()) {
                fputcsv($handle, array_keys($rows->first()));
                foreach ($rows as $row) {
                    fputcsv($handle, array_map(static fn ($value): string => is_scalar($value) || $value === null ? (string) $value : json_encode($value), $row));
                }
            }
            fclose($handle);
        }, 'lifetracker-'.$validated['module'].'-'.now()->format('Y-m-d-His').'.csv', [
            'Content-Type' => 'text/csv; charset=utf-8',
        ]);
    }

    public function index(Request $request, WalletService $walletService, OptionsService $options)
    {
        $user = $request->user();
        $settings = Setting::all()->groupBy('group');

        $customQuestions = CustomQuestion::where('is_active', true)->with(['answers' => function ($q) use ($user) {
            $q->where('user_id', $user->id);
        }])->get();

        $auditLogs = AuditLog::with('user')
            ->unless($user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->orderByDesc('created_at')
            ->take(20)
            ->get();

        $users = $user->isAdmin() ? User::with('roles')->get() : [];
        $roles = $user->isAdmin() ? Role::query()->orderBy('id')->get() : [];

        $expenseCategories = ExpenseCategory::where(function ($q) use ($user) {
            $q->whereNull('user_id')->orWhere('user_id', $user->id);
        })->with('mergedInto.parent')->withCount(['expenses' => fn ($q) => $q->withTrashed(), 'children' => fn ($q) => $q->whereNull('merged_into_id')])->orderBy('name')->get();
        $expenseCategories = ExpenseCategory::inTreeOrder($expenseCategories);
        $personalExpenseCategories = PersonalExpenseCategory::where(function ($q) use ($user) {
            $q->whereNull('user_id')->orWhere('user_id', $user->id);
        })->with('mergedInto.parent')->withCount(['personalExpenses' => fn ($q) => $q->withTrashed(), 'children' => fn ($q) => $q->whereNull('merged_into_id')])->orderBy('name')->get();
        $personalExpenseCategories = PersonalExpenseCategory::inTreeOrder($personalExpenseCategories);
        // Income has only a source now; an archived category still keeps its income out of the totals
        $archivedIncomeCategories = IncomeCategory::query()->where('is_archived', true)
            ->whereHas('incomes', fn ($query) => $query->where('user_id', $user->id))->orderBy('name')->get();
        $foodCategories = FoodCategory::where('user_id', $user->id)->orderBy('name')->get();
        $activityCategories = ActivityCategory::where('user_id', $user->id)->orderBy('name')->get();

        $wallets = $walletService->walletsWithPlaceholders($user->id)->sortBy('payment_method')->values();
        $friendRoles = $options->names('friend_role');
        $paymentMethods = $options->for('payment_method', $user->id);
        $expenseClassifications = $options->for('expense_classification', $user->id);
        $financeDashboardSections = array_merge([
            'show_wallet_balances' => true,
            'show_total_expense' => true,
            'show_current_balance' => true,
            'show_expense_by_payment_type' => true,
            'show_expense_by_category' => true,
            'show_friend_overview' => true,
        ], Setting::getVal('finance_dashboard_sections', []));
        $foodDefaultExpenseCategoryId = $this->currentCategoryId(Setting::getVal('food_default_expense_category_id'));
        $snackDefaultExpenseCategoryId = $this->currentCategoryId(Setting::getVal('snack_default_expense_category_id'));
        $friendsResyncedAt = Setting::getVal('friends_resynced_at');
        $showPersonalInDashboard = (bool) Setting::getVal('show_personal_expenses_in_dashboard', false);
        $allowStatementDeletion = (bool) Setting::getVal('allow_statement_deletion', true);
        $incomeCloseAfterDays = app(IncomeCloseOutService::class)->periodDays();
        $incomeSources = $this->incomeSources($user->id, $options);
        $myPart = UserSetting::getFor($user->id, UserSetting::MY_PART, 'ask');
        $myLimits = collect(SpendingLimitService::BOOKS)->map(fn (string $model, string $book): array => app(SpendingLimitService::class)->limits($user->id, $book));
        $categoryLimits = collect(SpendingLimitService::BOOKS)->map(fn (string $model, string $book): array => [
            'limits' => app(SpendingLimitService::class)->categoryLimits($user->id, $book),
            // Voluntary spending is in no total, so a limit would never count anything
            'categories' => $model::query()->selectableFor($user->id)->with('parent')->get()->reject(fn ($category): bool => (bool) $category->is_voluntary)->values(),
        ]);

        return view('settings.index', compact(
            'user', 'settings', 'customQuestions', 'auditLogs', 'users', 'roles',
            'expenseCategories', 'personalExpenseCategories', 'archivedIncomeCategories', 'foodCategories', 'activityCategories', 'wallets', 'friendRoles',
            'paymentMethods', 'expenseClassifications', 'financeDashboardSections', 'foodDefaultExpenseCategoryId', 'snackDefaultExpenseCategoryId',
            'friendsResyncedAt', 'showPersonalInDashboard', 'allowStatementDeletion', 'incomeCloseAfterDays', 'myPart', 'myLimits', 'categoryLimits', 'incomeSources'
        ));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:20|unique:users,phone,'.$user->id,
            'timezone' => 'required|string',
            'currency' => 'required|string',
            'profile_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'use_photo_as_logo' => 'nullable|boolean',
            'app_logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($request->hasFile('profile_photo')) {
            $validated['profile_photo'] = app(CloudinaryService::class)->upload($request->file('profile_photo'), 'profiles');
        } else {
            unset($validated['profile_photo']);
        }

        $preferences = array_merge($user->preferences ?? [], [
            'use_photo_as_logo' => $request->boolean('use_photo_as_logo'),
        ]);
        if ($request->hasFile('app_logo')) {
            $preferences['app_logo'] = app(CloudinaryService::class)->upload($request->file('app_logo'), 'logos');
        }
        $validated['preferences'] = $preferences;
        unset($validated['use_photo_as_logo'], $validated['app_logo']);

        $user->update($validated);

        return back()->with('success', 'Profile updated successfully!');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|min:8|confirmed',
        ]);

        $request->user()->update([
            'password' => Hash::make($request->password),
        ]);

        return back()->with('success', 'Password updated successfully!');
    }

    public function updateSettings(Request $request)
    {
        $data = $request->except(['_token', '_method']);

        $allowedForAll = [
            'morning_prompt_start',
            'morning_prompt_end',
            'night_prompt_start',
            'night_prompt_end',
            'debit_wallet_for_voluntary',
            'weekly_petrol_reminder_enabled',
            'weekly_petrol_reminder_day',
            'weekly_petrol_reminder_time',
            'app_timezone',
            'app_currency',
            'currency_symbol',
            'food_default_expense_category_id',
            'snack_default_expense_category_id',
            'finance_dashboard_sections',
            'show_personal_expenses_in_dashboard',
            'allow_statement_deletion',
        ];

        foreach ($data as $key => $val) {
            $setting = Setting::where('key', $key)->first();
            if (! auth()->user()->isAdmin() && ! in_array($key, $allowedForAll, true)) {
                continue;
            }

            $storedValue = is_array($val) ? json_encode($val) : (string) $val;
            $type = match (true) {
                is_array($val) => 'json',
                in_array($key, [
                    'morning_prompt_start',
                    'morning_prompt_end',
                    'night_prompt_start',
                    'night_prompt_end',
                    'weekly_petrol_reminder_day',
                    'weekly_petrol_reminder_time',
                    'app_timezone',
                    'app_currency',
                    'currency_symbol',
                ], true) => 'string',
                in_array($key, [
                    'food_default_expense_category_id',
                    'snack_default_expense_category_id',
                ], true) => 'integer',
                default => 'boolean',
            };

            if ($setting) {
                $setting->update([
                    'value' => $storedValue,
                    'type' => $type,
                ]);
            } elseif (in_array($key, $allowedForAll, true)) {
                Setting::create([
                    'key' => $key,
                    'value' => $storedValue,
                    'type' => $type,
                    'group' => 'system',
                    'description' => $key,
                ]);
            }
        }

        return back()->with('success', 'Settings updated successfully!');
    }

    /**
     * Settings → Income: "Close income after" Off / 30 / 60 / 90 days.
     */
    /**
     * Settings of this person only, for everybody who can log in.
     */
    public function updateChoices(Request $request, SpendingLimitService $limits): RedirectResponse
    {
        $validated = $request->validate([
            'my_part' => ['required', 'in:'.implode(',', array_keys(UserSetting::MY_PART_CHOICES))],
            'has_limits' => ['sometimes', 'boolean'],
            'limits' => ['sometimes', 'array:'.implode(',', array_keys(SpendingLimitService::BOOKS))],
            ...$this->limitRules(),
            'has_category_limits' => ['sometimes', 'boolean'],
            ...$this->categoryLimitRules($request->user()->id),
        ], [
            'limits.*.*.period.required_with' => 'Pick a month, a week or a day.',
            'limits.*.*.period.distinct' => 'You already have this one above.',
            'limits.*.*.amount.required_with' => 'Enter the limit, or remove this row.',
            'limits.*.*.amount.min' => 'Enter 1 or more.',
            'category_limits.*.*.category_id.required_with' => 'Pick a category.',
            'category_limits.*.*.category_id.distinct' => 'This category already has a limit above.',
            'category_limits.*.*.category_id.in' => 'Pick a category from the list.',
            'category_limits.*.*.amount.required_with' => 'Enter the limit, or remove this row.',
            'category_limits.*.*.amount.min' => 'Enter 1 or more.',
        ]);
        if ($request->boolean('has_limits')) {
            foreach (array_keys(SpendingLimitService::BOOKS) as $book) {
                $limits->save($request->user()->id, $book, collect($validated['limits'][$book] ?? [])->whereNotNull('period')->pluck('amount', 'period')->all());
            }
        }
        if ($request->boolean('has_category_limits')) {
            $limits->saveCategoryLimits($request->user()->id, collect($validated['category_limits'] ?? [])
                ->map(fn (array $rows): array => collect($rows)->whereNotNull('category_id')->pluck('amount', 'category_id')->all())
                ->all());
        }
        UserSetting::setFor($request->user()->id, UserSetting::MY_PART, $validated['my_part']);

        return redirect()->to(route('settings.index').'#choices')->with('success', 'Your choices are saved.');
    }

    /**
     * Every source in the list to pick from and every one used in an income, the most money first.
     *
     * @return Collection<int, array{key: string, name: string, count: int, total: float, last: ?CarbonInterface, option_id: ?int}> option_id: own and not used, so it can be removed
     */
    private function incomeSources(int $userId, OptionsService $options): Collection
    {
        $key = fn (?string $name): string => mb_strtolower(trim((string) $name));
        $used = Income::query()->where('user_id', $userId)->with('moneyBacks')->orderBy('date')->get()->toBase()->groupBy(fn (Income $income): string => $key($income->source));
        $saved = $options->for('income_source', $userId)->keyBy(fn (array $option): string => $key($option['name']));

        return $saved->keys()->concat($used->keys())->map(strval(...))->filter()->unique()
            ->map(fn (string $source): array => [
                'key' => $source,
                'name' => $saved[$source]['name'] ?? trim($used[$source]->last()->source),
                'count' => $used->get($source)?->count() ?? 0,
                'total' => round((float) $used->get($source)?->sum(fn (Income $income): float => $income->netAmount()), 2),
                'last' => $used->get($source)?->last()->date,
                'option_id' => ! $used->has($source) && (int) $saved[$source]['user_id'] === $userId && ! $saved[$source]['is_system'] ? $saved[$source]['id'] : null,
            ])
            ->sortBy([['total', 'desc'], ['name', 'asc']])
            ->values();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function limitRules(): array
    {
        $rules = [];
        foreach (array_keys(SpendingLimitService::BOOKS) as $book) {
            $rules["limits.{$book}"] = ['sometimes', 'array', 'max:'.count(SpendingLimitService::PERIODS)];
            $rules["limits.{$book}.*.period"] = ['nullable', "required_with:limits.{$book}.*.amount", 'distinct', Rule::in(array_keys(SpendingLimitService::PERIODS))];
            $rules["limits.{$book}.*.amount"] = ['nullable', "required_with:limits.{$book}.*.period", 'numeric', 'min:1', 'max:9999999999'];
        }

        return $rules;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function categoryLimitRules(int $userId): array
    {
        $rules = ['category_limits' => ['sometimes', 'array:'.implode(',', array_keys(SpendingLimitService::BOOKS))]];
        foreach (SpendingLimitService::BOOKS as $book => $model) {
            $rules["category_limits.{$book}"] = ['sometimes', 'array', 'max:200'];
            $rules["category_limits.{$book}.*.category_id"] = ['nullable', "required_with:category_limits.{$book}.*.amount", 'integer', 'distinct', Rule::in($model::query()->selectableFor($userId)->pluck('id'))];
            $rules["category_limits.{$book}.*.amount"] = ['nullable', "required_with:category_limits.{$book}.*.category_id", 'numeric', 'min:1', 'max:9999999999'];
        }

        return $rules;
    }

    public function updateIncomeCloseOut(Request $request, IncomeCloseOutService $closeOut): RedirectResponse
    {
        $validated = $request->validate([
            'income_close_after_days' => ['required', 'integer', 'in:'.implode(',', IncomeCloseOutService::PERIOD_CHOICES)],
        ]);

        $closeOut->savePeriodDays((int) $validated['income_close_after_days']);

        return redirect()->to(route('settings.index').'#income')->with('success', 'Income close-out saved.');
    }

    public function archiveCategory(Request $request, string $type, int $id)
    {
        $model = match ($type) {
            'expense' => ExpenseCategory::findOrFail($id),
            'personal' => PersonalExpenseCategory::findOrFail($id),
            'income' => IncomeCategory::findOrFail($id),
            default => abort(404),
        };

        // Own categories only; shared (system) categories are Admin-managed
        $ownsCategory = $model->user_id !== null && (int) $model->user_id === (int) $request->user()->id;
        abort_unless($ownsCategory || $request->user()->isAdmin(), 403);

        if ($type !== 'income' && $model->merged_into_id !== null) {
            return back()->with('error', "'{$model->name}' is merged into another category. Use Bring back instead.");
        }

        if ($model->is_archived && $type !== 'income' && $model->parent_id !== null && $model->parent?->is_archived) {
            return back()->with('error', "Unarchive '{$model->parent->name}' first: a subcategory cannot be active under an archived category.");
        }

        $model->update(['is_archived' => ! $model->is_archived]);

        // Archiving a main category archives its subcategories too.
        if ($model->is_archived && $type !== 'income' && $model->parent_id === null) {
            $model->children()->update(['is_archived' => true]);
        }

        return back()->with('success', ($model->is_archived ? 'Archived' : 'Unarchived').': '.$model->name);
    }

    /**
     * A chosen default category, or the one it was merged into.
     */
    private function currentCategoryId(mixed $categoryId): mixed
    {
        return filled($categoryId) ? (ExpenseCategory::query()->find($categoryId)?->mergeTarget()->id ?? $categoryId) : $categoryId;
    }

    public function saveCustomAnswer(Request $request, CustomQuestion $question)
    {
        $request->validate(['answer' => 'required|string']);

        $user = $request->user();

        $answerRecord = CustomAnswer::firstOrNew([
            'user_id' => $user->id,
            'custom_question_id' => $question->id,
        ]);

        $answerRecord->answer_encrypted = Crypt::encryptString($request->answer);
        $answerRecord->save();

        return back()->with('success', "Answer saved securely for: {$question->question}");
    }

    public function storeUser(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:20|unique:users,phone',
            'password' => 'required|min:8',
            'role' => 'required|exists:roles,name',
        ]);

        $newUser = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'is_active' => true,
        ]);

        $role = Role::where('name', $validated['role'])->first();
        if ($role) {
            $newUser->roles()->sync([$role->id]);
        }

        return back()->with('success', "User {$newUser->name} created successfully!");
    }

    public function resyncFriends(Request $request)
    {
        $alreadyResynced = Setting::getVal('friends_resynced_at');
        if ($alreadyResynced && ! $request->boolean('force')) {
            return back()->with('info', 'Friend transactions have already been resynced on '.$alreadyResynced.'.');
        }

        Artisan::call('finance:resync-friends');
        $output = Artisan::output();

        Setting::updateOrCreate(
            ['key' => 'friends_resynced_at'],
            [
                'value' => now()->toDateTimeString(),
                'type' => 'string',
                'group' => 'system',
                'description' => 'Timestamp of last successful friend data resync execution',
            ]
        );

        return back()->with('success', 'Friend balances and split records successfully resynced!')->with('resync_output', $output);
    }

    public function testCloudinary(Request $request)
    {
        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        $cloudinaryUrl = config('services.cloudinary.url') ?: env('CLOUDINARY_URL');
        if ($cloudinaryUrl) {
            $parsed = parse_url($cloudinaryUrl);
            if (! empty($parsed['host'])) {
                $cloudName = $parsed['host'];
            }
            if (! empty($parsed['user'])) {
                $apiKey = $parsed['user'];
            }
            if (! empty($parsed['pass'])) {
                $apiSecret = $parsed['pass'];
            }
        }

        if (empty($cloudName) || empty($apiKey) || empty($apiSecret)) {
            return back()->with('error', 'Cloudinary credentials missing in .env (CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, CLOUDINARY_API_SECRET, or CLOUDINARY_URL).');
        }

        try {
            $timestamp = time();
            $paramsToSign = "folder=test_connection&timestamp={$timestamp}";
            $signature = sha1($paramsToSign.$apiSecret);

            $testPixelBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

            $response = Http::timeout(15)->post("https://api.cloudinary.com/v1_1/{$cloudName}/image/upload", [
                'file' => $testPixelBase64,
                'api_key' => $apiKey,
                'timestamp' => $timestamp,
                'folder' => 'test_connection',
                'signature' => $signature,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $url = $data['secure_url'] ?? $data['url'] ?? 'Success';

                return back()->with('success', "✅ Cloudinary connection successful! Cloud: {$cloudName}. Test image URL: {$url}");
            }

            $errMsg = $response->json('error.message') ?? $response->body();

            return back()->with('error', "❌ Cloudinary test failed: {$errMsg}");
        } catch (\Throwable $e) {
            return back()->with('error', "❌ Cloudinary exception: {$e->getMessage()}");
        }
    }
}
