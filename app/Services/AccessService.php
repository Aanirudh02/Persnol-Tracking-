<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Who may open and change what. Each route belongs to a page (PAGES) and needs one of its ticks: view, create,
 * edit or delete, for the person's own records or for another person's. While another person's records are
 * open, that person is the signed-in user of the request and actor() is the one who is really signed in.
 */
class AccessService
{
    public const ABILITIES = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'];

    private const ALL = ['view', 'create', 'edit', 'delete'];

    private const VIEW = ['view'];

    /**
     * page => [name, group, its ticks, the page to open first, its routes]
     */
    public const PAGES = [
        'dashboard' => ['Dashboard', 'Home', self::VIEW, 'dashboard', ['dashboard', 'dashboard.*']],
        'calendar' => ['Calendar & Timeline', 'Home', self::VIEW, 'calendar', ['calendar', 'timeline']],
        'income' => ['Income', 'Money', self::ALL, 'income.index', ['income.*', 'money-back.income']],
        'expenses' => ['Expenses', 'Money', self::ALL, 'expenses.index', ['expenses.*', 'expense-groups.*', 'money-back.expense', 'money-back.expect-expense']],
        'personal-expenses' => ['Personal Expenses', 'Money', self::ALL, 'personal-expenses.index', ['personal-expenses.*', 'personal-expense-groups.*', 'money-back.personal', 'money-back.expect-personal']],
        'approximations' => ['Approximation', 'Money', self::ALL, 'approximations.index', ['approximations.*']],
        'recurring' => ['Recurring & Coming up', 'Money', self::ALL, 'coming-up.index', ['recurring.*', 'coming-up.*', 'planned.*']],
        'finance' => ['Finance Hub', 'Ledger', self::VIEW, 'finance.index', ['finance.index']],
        'register' => ['Daily Cash Register', 'Ledger', ['view', 'edit'], 'daily-balances.index', ['daily-balances.*']],
        'savings' => ['Savings & Funds', 'Ledger', self::ALL, 'savings.index', ['savings.*', 'savings-goals.*']],
        'statements' => ['Statements & GPay Auditor', 'Ledger', self::ALL, 'statements.index', ['statements.*', 'finance.gpay-auditor.*']],
        'friends' => ['Friends & Splits', 'People', self::ALL, 'friends.index', ['friends.*', 'friend-splits.*']],
        'credits' => ['Credits & Debts', 'People', self::ALL, 'credits.index', ['credits.*']],
        'family' => ['Family money & Members', 'People', self::ALL, 'family-money.index', ['family-money.*', 'family-moves.*', 'family-members.*']],
        'food' => ['Food & Snacks', 'Life', self::ALL, 'food.index', ['food.*']],
        'sleep' => ['Sleep & Wake', 'Life', ['view', 'create'], 'sleep.index', ['sleep.*']],
        'activities' => ['Activities', 'Life', ['view', 'create', 'delete'], 'activities.index', ['activities.*']],
        'mistakes' => ['Mistakes & Lessons', 'Life', self::ALL, 'mistakes.index', ['mistakes.*', 'lessons.*']],
        'notes' => ['Notes', 'Life', self::ALL, 'notes.index', ['notes.*', 'note-sections.*']],
        'todos' => ['To-do', 'Life', self::ALL, 'todos.index', ['todos.*']],
        'scooter' => ['Trips', 'Travel', self::ALL, 'scooter.index', ['scooter.*']],
        'vehicles' => ['Vehicles & Odometer', 'Travel', self::ALL, 'vehicles.index', ['vehicles.*', 'odometer.*']],
        'petrol' => ['Petrol / Fuel', 'Travel', self::ALL, 'petrol.index', ['petrol.*']],
        'analytics' => ['Analytics', 'Insights', self::VIEW, 'analytics.index', ['analytics.*']],
        'reports' => ['Reports & Export', 'Insights', self::VIEW, 'reports.index', ['reports.*']],
        'settings' => ['Settings', 'Insights', ['view', 'edit'], 'settings.index', ['settings.*', 'categories.*', 'options.*', 'old-entries.*']],
        // Its routes are in SPECIAL
        'shared-settings' => ['Settings for everybody', 'Insights', ['edit'], 'settings.index', []],
    ];

    /** Pages that are not about one person's records, or only ever their own */
    public const OWN_ONLY = ['settings', 'shared-settings'];

    /** Routes everyone signed in may use: their own account, and helpers that show no records of a page */
    private const OPEN = [
        'home', 'logout', 'search', 'media.upload', 'geo.*', 'daily.dismiss', 'access.*',
        'settings.profile', 'settings.password', 'settings.choices', 'settings.custom-answer', 'settings.users',
    ];

    /** Routes that need something else than their name and method say. "|" is any of them, "&" is all of them */
    private const SPECIAL = [
        'all-expenses.index' => 'expenses.view&personal-expenses.view',
        'limits.index' => 'expenses.view|personal-expenses.view',
        'limits.store' => 'expenses.edit|personal-expenses.edit',
        'limits.seen' => 'expenses.edit|personal-expenses.edit',
        // Whoever may open a list of money may make its report; ReportService checks each one
        'reports.make' => 'income.view|expenses.view|personal-expenses.view',
        'reports.pdf' => 'income.view|expenses.view|personal-expenses.view',
        'reports.list' => 'income.view|expenses.view|personal-expenses.view',
        'reports.export' => 'reports.view|income.view|expenses.view|personal-expenses.view',
        'classification.index' => 'expenses.view&personal-expenses.view',
        'classification.print' => 'expenses.view&personal-expenses.view',
        'classification.save' => 'expenses.edit&personal-expenses.edit',
        'bulk-entry.create' => 'expenses.create&personal-expenses.create',
        'bulk-entry.store' => 'expenses.create&personal-expenses.create',
        'money-back.waiting' => 'expenses.view|personal-expenses.view|income.view',
        'money-back.destroy' => 'expenses.edit|personal-expenses.edit|income.edit',
        // These change the app for every person
        'settings.system' => 'shared-settings.edit',
        'settings.income-close-out' => 'shared-settings.edit',
        'settings.resync-friends' => 'shared-settings.edit',
        'daily-balances.categories' => 'shared-settings.edit',
        'wallets.update' => 'register.edit|settings.edit',
        'options.store' => 'expenses.create|personal-expenses.create|income.create|settings.edit',
        'categories.expense.store' => 'expenses.create|settings.edit',
        'categories.personal.store' => 'personal-expenses.create|settings.edit',
        'categories.food.store' => 'food.create|settings.edit',
        'categories.activity.store' => 'activities.create|settings.edit',
        'scooter.plan' => 'scooter.create',
        'scooter.start' => 'scooter.create',
        'finance.gpay-auditor.audit' => 'statements.view',
        'finance.gpay-auditor.action' => 'statements.create',
        'daily.wakeup' => 'sleep.create',
        'daily.sleep' => 'sleep.create',
        'friend-splits.payments.store' => 'friends.edit',
        'recurring.undo-skip' => 'recurring.edit',
        'recurring.entries.take-out' => 'recurring.edit',
        'expense-groups.destroy' => 'expenses.edit',
        'expense-groups.expenses.detach' => 'expenses.edit',
        'personal-expense-groups.destroy' => 'personal-expenses.edit',
        'personal-expense-groups.expenses.detach' => 'personal-expenses.edit',
        'income.untally' => 'income.edit',
    ];

    private ?User $actor = null;

    private ?User $owner = null;

    /** @var array<int, array<string, bool>> */
    private array $ticks = [];

    /** @var array<int, Collection<int, User>> */
    private array $reach = [];

    /**
     * Each request starts clean.
     */
    public function begin(User $actor): void
    {
        $this->actor = $actor;
        $this->owner = null;
        $this->ticks = [];
        $this->reach = [];
    }

    /**
     * From here on the request works with this person's records.
     */
    public function open(User $owner): void
    {
        $this->owner = $owner;
        auth()->setUser($owner);
    }

    /**
     * The person whose records are open, when that is not the signed-in person.
     */
    public function owner(): ?User
    {
        return $this->owner;
    }

    /**
     * The person who is really signed in.
     */
    public function actor(): ?User
    {
        return $this->owner !== null ? $this->actor : auth()->user();
    }

    public static function tick(string $permission, bool $others = false): string
    {
        return $permission.($others ? '@others' : '');
    }

    /**
     * Every tick there is, in the order of the table.
     *
     * @return list<string>
     */
    public static function allTicks(): array
    {
        $ticks = [];
        foreach (self::PAGES as $page => [, , $abilities]) {
            foreach ($abilities as $ability) {
                $ticks[] = self::tick("{$page}.{$ability}");
                if (! in_array($page, self::OWN_ONLY, true)) {
                    $ticks[] = self::tick("{$page}.{$ability}", true);
                }
            }
        }

        return $ticks;
    }

    /**
     * What a route needs: '' for nothing, null when no page knows it (nobody gets in).
     */
    public static function needs(string $route, string $method, ?Request $request = null): ?string
    {
        if (Str::is(self::OPEN, $route)) {
            return '';
        }
        if (isset(self::SPECIAL[$route])) {
            return self::SPECIAL[$route];
        }
        foreach (self::PAGES as $page => [, , $abilities, , $patterns]) {
            if (Str::is($patterns, $route)) {
                $ability = match (true) {
                    str_ends_with($route, '.bulk.apply') && $request?->input('action') === 'delete' => 'delete',
                    str_ends_with($route, '.store'), str_ends_with($route, '.create') => 'create',
                    str_ends_with($route, '.edit') => 'edit',
                    $method === 'GET' => 'view',
                    $method === 'DELETE' => 'delete',
                    default => 'edit',
                };

                // A page without this tick (settings, the register) counts it as a change
                return $page.'.'.(in_array($ability, $abilities, true) ? $ability : 'edit');
            }
        }

        return null;
    }

    public static function isOwnOnly(?string $needs): bool
    {
        return blank($needs) || in_array(strtok($needs, '.'), self::OWN_ONLY, true);
    }

    /**
     * Whether someone may do what is needed, with their own records or another person's.
     */
    public function meets(User $user, ?string $needs, bool $others = false): bool
    {
        if (blank($needs)) {
            return $needs === '';
        }
        $has = fn (string $permission): bool => $this->allows($user, $permission, $others);

        return str_contains($needs, '&')
            ? collect(explode('&', $needs))->every($has)
            : collect(explode('|', $needs))->contains($has);
    }

    public function allows(User $user, string $permission, bool $others = false): bool
    {
        return $this->isAdmin($user) || ($this->ticksOf($user)[self::tick($permission, $others)] ?? false);
    }

    /**
     * Whether the signed-in person may do this with the records that are open now, their own or another person's.
     */
    public function allowsHere(string $permission): bool
    {
        $actor = $this->actor();

        return $actor !== null && $this->allows($actor, $permission, $this->owner !== null && ! self::isOwnOnly($permission));
    }

    /**
     * Whether the signed-in person may open a page, with their own or someone else's records. For menus.
     */
    public function canOpen(string $route): bool
    {
        $actor = $this->actor();
        if ($actor === null) {
            return false;
        }
        $needs = self::needs($route, 'GET');

        return $this->meets($actor, $needs) || (! self::isOwnOnly($needs) && $this->meets($actor, $needs, true) && $this->people($actor)->isNotEmpty());
    }

    /**
     * The other people whose records someone can open.
     *
     * @return Collection<int, User>
     */
    public function people(User $user): Collection
    {
        return $this->reach[$user->id] ??= User::query()
            ->whereKeyNot($user->id)
            ->when(! $this->isAdmin($user) && ! $user->can_reach_everyone, fn ($query) => $query->whereIn('id', DB::table('user_access')->where('user_id', $user->id)->select('person_id')))
            ->orderBy('name')
            ->get()
            ->toBase();
    }

    /**
     * The first page someone can open, for when the dashboard is not one of them.
     */
    public function firstPage(User $user): ?string
    {
        foreach (self::PAGES as $page => [, , , $route]) {
            if ($page !== 'dashboard' && $this->allows($user, "{$page}.view")) {
                return route($route);
            }
        }

        return null;
    }

    /**
     * Hidden in every form (the csrf directive adds it), so a form saves for the person it was opened for,
     * whatever other tabs show.
     */
    public function formField(): string
    {
        $actor = $this->actor();

        return $actor === null || $this->people($actor)->isEmpty() ? '' : '<input type="hidden" name="_person" value="'.($this->owner ?? $actor)->id.'">';
    }

    /**
     * For resources/js/access.js, which hides links and forms the person may not use. Null when nothing is hidden.
     *
     * @return list<array{0: string, 1: string, 2: int}>|null method, address pattern, allowed
     */
    public function linkRules(): ?array
    {
        $actor = $this->actor();
        if ($actor === null || $this->isAdmin($actor)) {
            return null;
        }
        $rules = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name === null || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $pattern = preg_replace_callback('#/?\{(\w+)(\??)\}#', function (array $part) use ($route): string {
                $where = '('.($route->wheres[$part[1]] ?? '[^/]+').')';

                return $part[2] === '?' ? "(/{$where})?" : "/{$where}";
            }, '/'.ltrim($route->uri(), '/'));
            foreach (array_diff($route->methods(), ['HEAD', 'PATCH']) as $method) {
                $needs = self::needs($name, $method);
                $isOthers = $this->owner !== null && ! self::isOwnOnly($needs);
                // A page they cannot open for this person opens with their own records
                $isAllowed = $this->meets($actor, $needs, $isOthers)
                    || ($isOthers && $method === 'GET' && str_ends_with($needs, '.view') && $this->meets($actor, $needs));
                $rules[] = [$method, "^{$pattern}$", (int) $isAllowed];
            }
        }

        return $rules;
    }

    private function isAdmin(User $user): bool
    {
        return $this->ticksOf($user)['admin'] ?? false;
    }

    /**
     * The ticks of the person's role, with the changes made for this person only.
     *
     * @return array<string, bool>
     */
    private function ticksOf(User $user): array
    {
        if (isset($this->ticks[$user->id])) {
            return $this->ticks[$user->id];
        }
        $ticks = $user->roles()->where('name', 'Admin')->exists() ? ['admin' => true] : [];
        $fromRole = DB::table('permission_role')
            ->join('role_user', 'role_user.role_id', '=', 'permission_role.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('role_user.user_id', $user->id)
            ->get(['permissions.name', 'permission_role.others']);
        foreach ($fromRole as $row) {
            $ticks[self::tick($row->name, (bool) $row->others)] = true;
        }
        $ownChanges = DB::table('permission_user')
            ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $user->id)
            ->get(['permissions.name', 'permission_user.others', 'permission_user.allowed']);
        foreach ($ownChanges as $row) {
            $ticks[self::tick($row->name, (bool) $row->others)] = (bool) $row->allowed;
        }

        return $this->ticks[$user->id] = $ticks;
    }
}
