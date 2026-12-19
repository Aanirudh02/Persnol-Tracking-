<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The days and the list in the address of the Reports page and its CSV.
 */
class ReportDatesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-31 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string, 3: string}>
     */
    public static function days(): array
    {
        return [
            'nothing chosen' => [[], 'this_month', '2026-12-01', '2026-12-31'],
            'this year' => [['preset' => 'this_year'], 'this_year', '2026-01-01', '2026-12-31'],
            'last month on the 31st' => [['preset' => 'last_month'], 'last_month', '2026-11-01', '2026-11-30'],
            'own dates' => [['preset' => 'custom', 'from_date' => '2026-02-01', 'to_date' => '2026-02-28'], 'custom', '2026-02-01', '2026-02-28'],
            'own dates the wrong way round' => [['preset' => 'custom', 'from_date' => '2026-02-28', 'to_date' => '2026-02-01'], 'custom', '2026-02-01', '2026-02-28'],
            'dates that do not exist' => [['preset' => 'custom', 'from_date' => '2026-02-30', 'to_date' => "x\"\r\nSet-Cookie: a=b"], 'custom', '2026-12-31', '2026-12-31'],
            'lists in place of words' => [['preset' => ['a'], 'from_date' => ['b']], 'this_month', '2026-12-01', '2026-12-31'],
            'an unknown choice' => [['preset' => 'next_century'], 'this_month', '2026-12-01', '2026-12-31'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('days')]
    public function test_the_page_and_the_csv_use_the_same_checked_days(array $query, string $choice, string $from, string $to): void
    {
        $page = $this->get(route('reports.index', $query))->assertOk();
        $this->assertSame([$choice, $from, $to], [$page->viewData('filter'), $page->viewData('startDate'), $page->viewData('endDate')]);

        $this->get(route('reports.export', $query))->assertOk()->assertHeader('Content-Disposition', "attachment; filename=\"expenses_report_{$from}_to_{$to}.csv\"");
    }

    public function test_this_year_has_the_whole_year(): void
    {
        Expense::create(['user_id' => $this->user->id, 'date' => '2026-03-05', 'amount' => 120, 'description' => 'In March', 'payment_method' => 'Cash']);

        $this->assertSame(120.0, $this->get(route('reports.index', ['preset' => 'this_year']))->viewData('totalExpenses'));
        $this->assertStringContainsString('In March', $this->get(route('reports.export', ['preset' => 'this_year']))->streamedContent());
    }

    public function test_only_known_lists_are_exported(): void
    {
        foreach (['expenses', 'personal_expenses', 'income', 'petrol'] as $module) {
            $this->get(route('reports.export', ['module' => $module]))->assertOk()->assertHeader('Content-Disposition', "attachment; filename=\"{$module}_report_2026-12-01_to_2026-12-31.csv\"");
        }
        $this->get(route('reports.export', ['module' => 'users"; x="']))->assertNotFound();
        $this->get(route('reports.export').'?module[]=expenses')->assertNotFound();
    }
}
