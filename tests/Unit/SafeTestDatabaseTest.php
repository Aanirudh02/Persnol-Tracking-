<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\TestCase as AppTestCase;

class SafeTestDatabaseTest extends TestCase
{
    public function test_in_memory_sqlite_is_allowed(): void
    {
        AppTestCase::ensureSafeTestDatabase('sqlite', ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'url' => null]]);

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function unsafeConnections(): array
    {
        return [
            'local or production mysql' => ['mysql', ['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'my_tracker']],
            'postgres via url' => ['pgsql', ['driver' => 'pgsql', 'url' => 'postgresql://user:secret@db.example.com:5432/postgres']],
            'sqlite file' => ['sqlite', ['driver' => 'sqlite', 'database' => 'database/database.sqlite']],
            'sqlite with a url' => ['sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'url' => 'mysql://127.0.0.1/my_tracker']],
        ];
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    #[DataProvider('unsafeConnections')]
    public function test_any_other_database_stops_the_tests(string $name, array $connection): void
    {
        $this->expectException(RuntimeException::class);

        AppTestCase::ensureSafeTestDatabase($name, [$name => $connection]);
    }
}
