<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Mistake;
use App\Models\Saving;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A typed-in address or a form with something missing or wrong never gives an error page.
 */
class BadInputTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->user);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function badAddresses(): array
    {
        return [
            'dashboard month' => ['dashboard', ['period' => 'month', 'month' => 'abc']],
            'dashboard day' => ['dashboard', ['date' => 'abc']],
            'dashboard own dates' => ['dashboard', ['period' => 'custom', 'start_date' => 'abc', 'end_date' => ['x']]],
            'dashboard chart month' => ['dashboard.chart-data', ['range' => 'month', 'month' => 'abc']],
            'dashboard chart week' => ['dashboard.chart-data', ['range' => 'week', 'date' => 'abc']],
            'dashboard chart own dates' => ['dashboard.chart-data', ['range' => 'custom', 'start_date' => 'abc', 'end_date' => 'def']],
            'dashboard chart year and range' => ['dashboard.chart-data', ['range' => ['a'], 'year' => '99999999999']],
            'cash register month' => ['daily-balances.index', ['month' => 'abc']],
            'cash register day' => ['daily-balances.index', ['date' => 'tomorrow']],
            'all expenses month' => ['all-expenses.index', ['month' => 'abc']],
            'all expenses dates' => ['all-expenses.index', ['period' => 'custom', 'from_date' => ['a'], 'to_date' => 'b']],
            'classification print' => ['classification.print', ['period' => 'custom', 'from_date' => 'abc', 'to_date' => 'def']],
            'analytics lists' => ['analytics.index', ['period' => 'month', 'month' => ['a']]],
            'analytics months' => ['analytics.index', ['period' => 'multi_month', 'from_month' => ['a'], 'to_month' => 'b']],
            'analytics dates' => ['analytics.index', ['period' => 'custom', 'from_date' => ['a'], 'to_date' => ['b']]],
            'analytics one bar' => ['analytics.drilldown', ['date' => 'abc']],
            'petrol statement' => ['petrol.statement', ['period' => 'custom', 'from_date' => 'abc', 'to_date' => ['b']]],
            'expense breakdown' => ['expenses.breakdown', ['period' => 'custom', 'from_date' => ['a'], 'to_date' => 'b']],
            'activities day' => ['activities.index', ['date' => ['a']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('badAddresses')]
    public function test_a_bad_date_or_month_in_the_address_still_opens_the_page(string $route, array $query): void
    {
        $this->get(route($route, $query))->assertOk();
    }

    public function test_a_bad_day_counts_as_today(): void
    {
        $this->assertSame('2026-12-15', $this->get(route('daily-balances.index', ['date' => 'tomorrow']))->viewData('selectedDateStr'));
        $this->assertSame('2026-12', $this->get(route('daily-balances.index', ['month' => '2026-13']))->viewData('month'));
    }

    public function test_all_savings_are_listed_when_all_statuses_are_asked_for(): void
    {
        Saving::create(['user_id' => $this->user->id, 'source' => 'Bonus', 'amount' => 500, 'saved_date' => '2026-12-01', 'status' => 'active']);

        $this->assertSame(1, $this->get(route('savings.index', ['status' => 'all']))->viewData('savings')->total());
        $this->assertSame(0, $this->get(route('savings.index', ['status' => 'withdrawn']))->viewData('savings')->total());
    }

    public function test_a_mistake_needs_no_category_and_two_can_be_on_one_day(): void
    {
        $mistake = ['date' => '2026-12-15', 'what_happened' => 'a', 'why_happened' => 'b', 'what_should_have_done' => 'c', 'prevention_plan' => 'd', 'severity' => 'Low', 'status' => 'Open'];

        $this->post(route('mistakes.store'), ['title' => 'First', ...$mistake])->assertRedirect(route('mistakes.index'));
        $this->post(route('mistakes.store'), ['title' => 'Second', ...$mistake])->assertRedirect(route('mistakes.index'));

        $this->assertSame([null, null], Mistake::orderBy('id')->pluck('category_id')->all());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function timedForms(): array
    {
        $mistake = ['title' => 'T', 'date' => '2026-12-15', 'what_happened' => 'a', 'why_happened' => 'b', 'what_should_have_done' => 'c', 'prevention_plan' => 'd', 'severity' => 'Low', 'status' => 'Open'];

        return [
            'income' => ['income.store', 'time', ['amount' => 10, 'date' => '2026-12-15', 'source' => 'Salary', 'payment_method' => 'Cash']],
            'mistake' => ['mistakes.store', 'time', $mistake],
            'personal expense' => ['personal-expenses.store', 'time', ['amount' => 10, 'date' => '2026-12-15', 'description' => 'x']],
            'food' => ['food.store', 'time', ['food_name' => 'Tea', 'date' => '2026-12-15']],
            'petrol' => ['petrol.store', 'time', ['date' => '2026-12-15', 'amount' => 100, 'litres' => 1, 'payment_method' => 'Cash']],
            'activity start' => ['activities.store', 'start_time', ['title' => 'Walk', 'date' => '2026-12-15', 'end_time' => '10:00']],
            'activity end' => ['activities.store', 'end_time', ['title' => 'Walk', 'date' => '2026-12-15', 'start_time' => '10:00']],
            'wake up' => ['daily.wakeup', 'wake_up_time', ['date' => '2026-12-15']],
            'sleep' => ['daily.sleep', 'sleep_time', ['date' => '2026-12-15']],
            'odometer' => ['odometer.store', 'reading_time', ['reading_type' => 'source', 'odometer_km' => 100, 'reading_date' => '2026-12-15']],
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    #[DataProvider('timedForms')]
    public function test_a_time_that_is_no_time_is_refused_on_its_field(string $route, string $field, array $fields): void
    {
        $this->post(route($route), [...$fields, $field => 'half past nine'])->assertSessionHasErrors($field);
    }

    public function test_a_time_with_or_without_seconds_is_taken(): void
    {
        foreach (['07:30', '07:30:15'] as $time) {
            $this->post(route('activities.store'), ['title' => $time, 'date' => '2026-12-15', 'start_time' => $time])->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Activity::count());
    }

    public function test_cloudinary_settings_come_only_from_the_config(): void
    {
        Http::fake();
        config(['services.cloudinary.url' => null, 'services.cloudinary.api_key' => null, 'services.cloudinary.api_secret' => null]);
        $_ENV['CLOUDINARY_URL'] = $_SERVER['CLOUDINARY_URL'] = 'cloudinary://key:secret@cloud';
        putenv('CLOUDINARY_URL=cloudinary://key:secret@cloud');

        try {
            $this->post(route('settings.test-cloudinary'))->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'credentials missing'));
        } finally {
            unset($_ENV['CLOUDINARY_URL'], $_SERVER['CLOUDINARY_URL']);
            putenv('CLOUDINARY_URL');
        }
    }
}
