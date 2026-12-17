<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ALL = ['view', 'create', 'edit', 'delete'];

    private const PAGES = [
        'dashboard' => ['Dashboard', ['view']],
        'calendar' => ['Calendar & Timeline', ['view']],
        'income' => ['Income', self::ALL],
        'expenses' => ['Expenses', self::ALL],
        'personal-expenses' => ['Personal Expenses', self::ALL],
        'approximations' => ['Approximation', self::ALL],
        'recurring' => ['Recurring & Coming up', self::ALL],
        'finance' => ['Finance Hub', ['view']],
        'register' => ['Daily Cash Register', ['view', 'edit']],
        'savings' => ['Savings & Funds', self::ALL],
        'statements' => ['Statements & GPay Auditor', self::ALL],
        'friends' => ['Friends & Splits', self::ALL],
        'credits' => ['Credits & Debts', self::ALL],
        'family' => ['Family money & Members', self::ALL],
        'food' => ['Food & Snacks', self::ALL],
        'sleep' => ['Sleep & Wake', ['view', 'create']],
        'activities' => ['Activities', ['view', 'create', 'delete']],
        'mistakes' => ['Mistakes & Lessons', self::ALL],
        'notes' => ['Notes', self::ALL],
        'scooter' => ['Trips', self::ALL],
        'vehicles' => ['Vehicles & Odometer', self::ALL],
        'petrol' => ['Petrol / Fuel', self::ALL],
        'analytics' => ['Analytics', ['view']],
        'reports' => ['Reports & Export', ['view']],
        'settings' => ['Settings', ['view', 'edit']],
    ];

    /** Pages whose ticks were checked before this; an existing role keeps its ticks there */
    private const CHECKED_BEFORE = ['dashboard', 'calendar', 'finance', 'food', 'activities', 'scooter', 'analytics'];

    public function up(): void
    {
        Schema::table('permission_role', function (Blueprint $table): void {
            $table->boolean('others')->default(false);
        });
        // The new index first: MySQL needs one on role_id at all times
        Schema::table('permission_role', function (Blueprint $table): void {
            $table->unique(['role_id', 'permission_id', 'others'], 'permission_role_others_unique');
        });
        Schema::table('permission_role', function (Blueprint $table): void {
            $table->dropUnique(['role_id', 'permission_id']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('can_reach_everyone')->default(false);
        });
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('acted_by_id')->nullable();
        });
        Schema::create('permission_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->boolean('others')->default(false);
            $table->boolean('allowed');
            $table->timestamps();
            $table->unique(['user_id', 'permission_id', 'others']);
        });
        Schema::create('user_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'person_id']);
        });

        $this->fillRoles();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_access');
        Schema::dropIfExists('permission_user');
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropColumn('acted_by_id');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('can_reach_everyone');
        });
        DB::table('permission_role')->where('others', true)->delete();
        Schema::table('permission_role', function (Blueprint $table): void {
            $table->unique(['role_id', 'permission_id']);
        });
        Schema::table('permission_role', function (Blueprint $table): void {
            $table->dropUnique('permission_role_others_unique');
        });
        Schema::table('permission_role', function (Blueprint $table): void {
            $table->dropColumn('others');
        });
    }

    /**
     * Until now most pages checked nothing, so every role could use them. Roles keep that, except Viewer,
     * which is for viewing only. People without a role become family members.
     */
    private function fillRoles(): void
    {
        $now = now();
        $isNew = [];
        foreach (['Admin' => ['Admin', 'Everything'], 'User' => ['Family member', 'Own records'], 'Viewer' => ['Viewer', 'View only']] as $name => [$label, $description]) {
            $isNew[$name] = DB::table('roles')->where('name', $name)->doesntExist();
            DB::table('roles')->updateOrInsert(['name' => $name], ['display_name' => $label, 'description' => $description, 'updated_at' => $now]);
        }
        $roles = DB::table('roles')->where('name', '!=', 'Admin')->get(['id', 'name']);

        foreach (self::PAGES as $page => [$label, $abilities]) {
            foreach ($abilities as $ability) {
                $name = "{$page}.{$ability}";
                $permissionId = DB::table('permissions')->where('name', $name)->value('id')
                    ?? DB::table('permissions')->insertGetId(['name' => $name, 'display_name' => ucfirst($ability).' '.$label, 'module' => $label, 'created_at' => $now, 'updated_at' => $now]);
                foreach ($roles as $role) {
                    if (in_array($page, self::CHECKED_BEFORE, true) && ! ($isNew[$role->name] ?? false)) {
                        continue;
                    }
                    if ($role->name !== 'Viewer' || $ability === 'view') {
                        DB::table('permission_role')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $permissionId, 'others' => false, 'created_at' => $now, 'updated_at' => $now]);
                    } else {
                        DB::table('permission_role')->where(['role_id' => $role->id, 'permission_id' => $permissionId])->delete();
                    }
                }
            }
        }

        $familyMemberId = $roles->firstWhere('name', 'User')->id;
        foreach (DB::table('users')->whereNotIn('id', DB::table('role_user')->select('user_id'))->pluck('id') as $userId) {
            DB::table('role_user')->insert(['user_id' => $userId, 'role_id' => $familyMemberId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
};
