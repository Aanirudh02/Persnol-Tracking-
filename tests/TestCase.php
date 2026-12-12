<?php

namespace Tests;

use App\Models\ExpenseCategory;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Boot the app and stop before any test (or RefreshDatabase) touches a real database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        static::ensureSafeTestDatabase($app['config']->get('database.default'), $app['config']->get('database.connections'));

        return $app;
    }

    /**
     * Every expense needs a category: a shared one for tests that are not about categories.
     */
    protected function anyExpenseCategoryId(): int
    {
        return ExpenseCategory::query()->firstOrCreate(['user_id' => null, 'name' => 'General'])->id;
    }

    /**
     * Tests may only run against in-memory SQLite. A cached config or a DB_URL / DB_CONNECTION
     * left in the shell would otherwise point RefreshDatabase at local MySQL or production.
     *
     * @param  array<string, array<string, mixed>>  $connections
     */
    public static function ensureSafeTestDatabase(?string $default, array $connections): void
    {
        $connection = $connections[$default] ?? [];
        $isInMemorySqlite = ($connection['driver'] ?? null) === 'sqlite'
            && ($connection['database'] ?? null) === ':memory:'
            && empty($connection['url']);

        if (! $isInMemorySqlite) {
            throw new RuntimeException("Tests refused to run: database connection [{$default}] is not in-memory SQLite. Run `php artisan config:clear` and unset DB_URL / DB_CONNECTION in the shell.");
        }
    }
}
