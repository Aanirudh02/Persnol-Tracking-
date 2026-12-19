<?php

namespace Tests\Feature;

use App\Http\Controllers\SearchController;
use App\Models\Expense;
use App\Models\Note;
use App\Models\User;
use App\Services\AccessService;
use App\Services\ExpenseListQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * The search at the top of every page.
 */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
    }

    public function test_small_and_capital_letters_find_the_same_own_entries(): void
    {
        $values = ['date' => today(), 'amount' => 40, 'payment_method' => 'Cash'];
        Expense::create([...$values, 'user_id' => $this->user->id, 'description' => 'Lunch at work']);
        Expense::create([...$values, 'user_id' => User::factory()->create()->id, 'description' => 'Lunch of another person']);
        Note::create(['user_id' => $this->user->id, 'title' => 'LUNCH ideas', 'content' => 'Rice', 'date' => today()]);

        foreach (['lunch', 'LUNCH', 'Lunch'] as $word) {
            $results = $this->get(route('search', ['q' => $word]))->assertOk()->viewData('results');

            $this->assertSame(['Lunch at work'], $results['expenses']->pluck('description')->all());
            $this->assertSame(['LUNCH ideas'], $results['notes']->pluck('title')->all());
        }
    }

    /**
     * The live site is Postgres, where a plain "like" keeps small and capital letters apart. The queries are only written, not run.
     */
    public function test_the_live_database_is_asked_without_regard_to_letters(): void
    {
        $access = app(AccessService::class);
        $usual = config('database.default');
        config(['database.default' => 'pgsql']);
        // No server is ever asked: the connection gets an empty database in memory
        DB::connection('pgsql')->setPdo(new PDO('sqlite::memory:'))->setReadPdo(null);
        try {
            $queries = DB::connection('pgsql')->pretend(function () use ($access): void {
                $request = Request::create('/search', 'GET', ['q' => 'lunch']);
                $request->setUserResolver(fn (): User => $this->user);
                app(SearchController::class)->search($request, $access);
                app(ExpenseListQuery::class)->personal($this->user->id, Request::create('/', 'GET', ['done_by' => 'mother', 'done_to' => 'father']))->get();
            });
        } finally {
            config(['database.default' => $usual]);
            DB::purge('pgsql');
        }
        $sql = collect($queries)->pluck('query');

        $this->assertGreaterThanOrEqual(10, $sql->filter(fn (string $query): bool => str_contains($query, ' ilike '))->count());
        $this->assertSame([], $sql->filter(fn (string $query): bool => str_contains($query, ' like '))->values()->all());
    }
}
