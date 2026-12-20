<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads and saves everything on the Permissions page in one go: roles with their ticks, each person's role,
 * their own changes, and whose records they can open. A tick is "page.ability", or with "@others" behind it.
 */
class PermissionTableService
{
    public const ADMIN = 'Admin';

    /** Roles the app starts with; they can be changed but not deleted */
    private const READY = ['Admin', 'User', 'Viewer'];

    /**
     * @return array{pages: list<array<string, mixed>>, roles: list<array<string, mixed>>, people: list<array<string, mixed>>}
     */
    public function state(): array
    {
        $names = $this->permissionNames();
        $fromRoles = DB::table('permission_role')->get()->groupBy('role_id');
        $fromPeople = DB::table('permission_user')->get()->groupBy('user_id');
        $reach = DB::table('user_access')->get()->groupBy('user_id');
        $tickOf = fn (object $row): ?string => $names->has($row->permission_id) ? AccessService::tick($names[$row->permission_id], (bool) $row->others) : null;
        $known = AccessService::allTicks();

        return [
            'pages' => collect(AccessService::PAGES)->map(fn (array $page, string $key): array => [
                'key' => $key, 'name' => $page[0], 'group' => $page[1], 'abilities' => $page[2], 'others' => ! in_array($key, AccessService::OWN_ONLY, true),
            ])->values()->all(),
            'roles' => Role::query()->orderBy('id')->get()->map(fn (Role $role): array => [
                'key' => (string) $role->id,
                'name' => $role->display_name,
                'isAdmin' => $role->name === self::ADMIN,
                'isReady' => in_array($role->name, self::READY, true),
                'ticks' => $role->name === self::ADMIN ? $known : array_values(array_intersect($known, ($fromRoles[$role->id] ?? collect())->map($tickOf)->filter()->all())),
            ])->all(),
            'people' => User::query()->with('roles')->orderBy('name')->get()->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'isMe' => $user->is(auth()->user()),
                'role' => (string) ($user->roles->firstWhere('name', self::ADMIN) ?? $user->roles->first())?->id,
                'changes' => (object) ($fromPeople[$user->id] ?? collect())->filter(fn (object $row): bool => $tickOf($row) !== null)->mapWithKeys(fn (object $row): array => [$tickOf($row) => (bool) $row->allowed])->all(),
                'everyone' => (bool) $user->can_reach_everyone,
                'reach' => ($reach[$user->id] ?? collect())->pluck('person_id')->map(fn ($id): int => (int) $id)->values()->all(),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $state  roles and people as in state(); a new role has a key that is no id
     */
    public function save(array $state): void
    {
        $roles = collect((array) ($state['roles'] ?? []))->filter(fn ($role): bool => is_array($role) && isset($role['key'], $role['name']))->keyBy(fn (array $role): string => (string) $role['key']);
        $people = collect((array) ($state['people'] ?? []))->filter(fn ($person): bool => is_array($person) && isset($person['id'], $person['role']))->keyBy(fn (array $person): int => (int) $person['id']);
        $existing = Role::query()->get()->keyBy(fn (Role $role): string => (string) $role->id);
        $users = User::query()->with('roles')->get()->keyBy('id');
        $admin = (string) $existing->firstWhere('name', self::ADMIN)->id;

        $this->check($roles, $people, $existing, $users, $admin);

        DB::transaction(function () use ($roles, $people, $existing, $users, $admin): void {
            $permissionIds = $this->permissionNames()->flip();
            $before = $this->summary();
            $ids = $roles->map(function (array $role, string $key) use ($existing, $permissionIds, $admin): int {
                $name = trim((string) $role['name']);
                $model = $existing[$key] ?? Role::create(['name' => 'role-'.Str::lower((string) Str::ulid()), 'display_name' => $name]);
                if ($key !== $admin) {
                    $model->update(['display_name' => $name]);
                    $this->replace('permission_role', ['role_id' => $model->id], collect($this->clean((array) ($role['ticks'] ?? [])))->map(fn (string $tick): array => $this->row($tick, $permissionIds))->all());
                }

                return $model->id;
            });
            foreach ($people as $id => $person) {
                $roleKey = (string) $person['role'];
                $users[$id]->roles()->sync([$ids[$roleKey]]);
                $isAdmin = $roleKey === $admin;
                $roleTicks = array_fill_keys($this->clean((array) ($roles[$roleKey]['ticks'] ?? [])), true);
                $changes = $isAdmin ? [] : $this->changes($roleTicks, (array) ($person['changes'] ?? []));
                $this->replace('permission_user', ['user_id' => $id], collect($changes)->map(fn (bool $allowed, string $tick): array => [...$this->row($tick, $permissionIds), 'allowed' => $allowed])->values()->all());
                $isEveryone = (bool) ($person['everyone'] ?? false);
                $users[$id]->forceFill(['can_reach_everyone' => ! $isAdmin && $isEveryone])->save();
                $reach = $isAdmin || $isEveryone ? collect() : collect((array) ($person['reach'] ?? []))->map(fn ($other): int => (int) $other)->unique()->filter(fn (int $other): bool => $other !== $id && $users->has($other));
                $this->replace('user_access', ['user_id' => $id], $reach->map(fn (int $other): array => ['person_id' => $other])->values()->all());
            }
            $existing->reject(fn (Role $role, string $key): bool => $roles->has($key))->each->delete();
            AuditService::log('permissions', (int) auth()->id(), 'updated', $before, $this->summary(), 'Permissions page');
        });
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $roles
     * @param  Collection<int, array<string, mixed>>  $people
     * @param  Collection<string, Role>  $existing
     * @param  Collection<int, User>  $users
     */
    private function check(Collection $roles, Collection $people, Collection $existing, Collection $users, string $admin): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['state' => $message]);

        $names = $roles->map(fn (array $role): string => trim((string) $role['name']));
        if ($names->contains(fn (string $name): bool => $name === '' || mb_strlen($name) > 50)) {
            $fail('Give every role a name of up to 50 letters.');
        }
        if ($names->map(fn (string $name): string => mb_strtolower($name))->duplicates()->isNotEmpty()) {
            $fail('Two roles have the same name.');
        }
        if ($people->keys()->sort()->values()->all() !== $users->keys()->sort()->values()->all()) {
            $fail('Someone was added or removed since this page was opened. Open it again and repeat your changes.');
        }
        $gone = $existing->reject(fn (Role $role, string $key): bool => $roles->has($key));
        if ($gone->contains(fn (Role $role): bool => in_array($role->name, self::READY, true))) {
            $fail('Admin, Family member and Viewer cannot be deleted.');
        }
        if ($roles->keys()->contains(fn (string $key): bool => ctype_digit($key) && ! $existing->has($key)) || $people->contains(fn (array $person): bool => ! $roles->has((string) $person['role']))) {
            $fail('A role was changed since this page was opened. Open it again and repeat your changes.');
        }
        if (! $people->contains(fn (array $person, int $id): bool => (string) $person['role'] === $admin && $users[$id]->is_active !== false)) {
            $fail('Someone has to stay Admin.');
        }
    }

    /**
     * Only ticks that exist, and Create, Edit or Delete never without View.
     *
     * @param  array<int, mixed>  $ticks
     * @return list<string>
     */
    private function clean(array $ticks): array
    {
        $ticks = array_filter($ticks, 'is_string');
        foreach ($ticks as $tick) {
            $ticks[] = $this->viewOf($tick);
        }

        return array_values(array_intersect(AccessService::allTicks(), $ticks));
    }

    /**
     * What is different from the role for one person.
     *
     * @param  array<string, bool>  $roleTicks
     * @param  array<string, mixed>  $changes
     * @return array<string, bool>
     */
    private function changes(array $roleTicks, array $changes): array
    {
        $wanted = [];
        foreach (AccessService::allTicks() as $tick) {
            // View taken away takes the other three of the role with it
            $isHidden = ($changes[$this->viewOf($tick)] ?? null) === false;
            $wanted[$tick] = (bool) ($changes[$tick] ?? (! $isHidden && ($roleTicks[$tick] ?? false)));
        }
        foreach ($wanted as $tick => $isOn) {
            // Settings for everybody has no View
            if ($isOn && isset($wanted[$this->viewOf($tick)])) {
                $wanted[$this->viewOf($tick)] = true;
            }
        }

        return array_filter($wanted, fn (bool $isOn, string $tick): bool => $isOn !== ($roleTicks[$tick] ?? false), ARRAY_FILTER_USE_BOTH);
    }

    private function viewOf(string $tick): string
    {
        return AccessService::tick(Str::before($tick, '.').'.view', str_ends_with($tick, '@others'));
    }

    /**
     * @param  Collection<string, int>  $permissionIds
     * @return array{permission_id: int, others: bool}
     */
    private function row(string $tick, Collection $permissionIds): array
    {
        return ['permission_id' => $permissionIds[Str::before($tick, '@')], 'others' => str_ends_with($tick, '@others')];
    }

    /**
     * @param  array<string, int>  $owner
     * @param  list<array<string, mixed>>  $rows
     */
    private function replace(string $table, array $owner, array $rows): void
    {
        DB::table($table)->where($owner)->delete();
        DB::table($table)->insert(array_map(fn (array $row): array => [...$owner, ...$row, 'created_at' => now(), 'updated_at' => now()], $rows));
    }

    /**
     * @return Collection<int, string>
     */
    private function permissionNames(): Collection
    {
        return DB::table('permissions')->whereIn('name', collect(AccessService::allTicks())->reject(fn (string $tick): bool => str_contains($tick, '@')))->pluck('name', 'id');
    }

    /**
     * Short, for the audit log.
     *
     * @return array<string, mixed>
     */
    private function summary(): array
    {
        $state = $this->state();

        return [
            'roles' => collect($state['roles'])->mapWithKeys(fn (array $role): array => [$role['name'] => $role['isAdmin'] ? ['everything'] : $role['ticks']])->all(),
            'people' => collect($state['people'])->mapWithKeys(fn (array $person): array => [$person['id'] => collect($person)->only(['role', 'changes', 'everyone', 'reach'])->all()])->all(),
        ];
    }
}
