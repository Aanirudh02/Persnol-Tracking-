<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Expense;
use App\Models\FoodEntry;
use App\Models\Note;
use App\Models\PersonalExpense;
use App\Models\Role;
use App\Models\ScooterTrip;
use App\Models\TodoTask;
use App\Models\User;
use App\Services\AccessService;
use App\Services\CalendarService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->user = $this->person();
        $this->actingAs($this->user);
    }

    private function person(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([Role::where('name', 'User')->sole()->id]);

        return $user;
    }

    /**
     * One of every kind on 18 December; the electricity bill is in both lists of expenses.
     */
    private function fillDay(User $user): void
    {
        $same = ['user_id' => $user->id, 'date' => '2026-12-18'];
        Expense::create([...$same, 'amount' => 40, 'gst_amount' => 2, 'description' => 'Lunch', 'payment_method' => 'Cash']);
        Expense::create([...$same, 'amount' => 500, 'description' => 'A gift', 'payment_method' => 'Cash', 'is_voluntary' => true]);
        $copy = Expense::create([...$same, 'amount' => 1150, 'description' => 'Electricity bill', 'payment_method' => 'UPI']);
        PersonalExpense::create([...$same, 'amount' => 1150, 'description' => 'Electricity bill', 'payment_method' => 'UPI', 'done_by' => 'Me', 'expense_id' => $copy->id]);
        Note::create([...$same, 'title' => 'Ration shop', 'content' => 'Closed on Monday']);
        TodoTask::factory()->for($user)->create(['title' => 'Pay the fees', 'due_on' => '2026-12-18']);
        ScooterTrip::create([...$same, 'title' => 'To the college', 'distance_km' => 12.34, 'status' => 'completed']);
        Activity::create([...$same, 'title' => 'Gym']);
        FoodEntry::create([...$same, 'item_name' => 'Puff', 'amount' => 20, 'is_snack' => true]);
    }

    /**
     * @return array<string, list<string>>
     */
    private function dayByKind(): array
    {
        return app(CalendarService::class)->days($this->user->id, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))->get('2026-12-18', collect())
            ->groupBy('kind')->map(fn ($events): array => $events->pluck('name')->all())->all();
    }

    private function hide(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('permission_user')->insert(['user_id' => $this->user->id, 'permission_id' => DB::table('permissions')->where('name', $permission)->value('id'), 'others' => false, 'allowed' => false]);
        }
        app(AccessService::class)->begin($this->user);
    }

    public function test_a_day_lists_everything_and_an_expense_in_both_lists_once(): void
    {
        $this->fillDay($this->user);
        $this->fillDay($this->person());

        $this->assertSame([
            'expense' => ['Lunch'], 'personal' => ['Electricity bill'], 'note' => ['Ration shop'], 'todo' => ['Pay the fees'], 'other' => ['To the college', 'Gym', 'Puff'],
        ], $this->dayByKind());

        $this->get(route('calendar', ['date' => '2026-12-18']))->assertOk()
            ->assertSeeInOrder(['December 2026', 'Friday, 18 December', 'Expenses', '₹42', 'Lunch', 'Personal expenses', '₹1,150', 'Electricity bill', 'Ration shop', 'Pay the fees', 'To the college', 'Trip, 12.3 km', 'Puff'])
            ->assertSee(route('notes.show', Note::where('user_id', $this->user->id)->sole()))
            ->assertDontSee('A gift');
        $this->get(route('calendar', ['date' => '2026-12-17']))->assertOk()->assertSee('Nothing on this day.')->assertDontSee('Ration shop');
    }

    #[DataProvider('addresses')]
    public function test_the_month_and_the_day_that_open(array $query, string $month, string $day): void
    {
        $page = $this->get(route('calendar', $query))->assertOk();
        $this->assertSame([$month, $day], [$page->viewData('month')->format('Y-m'), $page->viewData('day')->toDateString()]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function addresses(): array
    {
        return [
            'nothing' => [[], '2026-12', '2026-12-19'],
            'a month' => [['month' => '2027-02'], '2027-02', '2027-02-01'],
            'a day of another month' => [['date' => '2026-11-30'], '2026-11', '2026-11-30'],
            'an older link' => [['year' => 2026, 'month' => 3], '2026-03', '2026-03-01'],
            'not a date' => [['date' => '2026-02-31', 'month' => 'x'], '2026-12', '2026-12-19'],
            'lists' => [['date' => ['x'], 'month' => ['y']], '2026-12', '2026-12-19'],
        ];
    }

    public function test_the_week_starts_on_monday(): void
    {
        // 1 December 2026 is a Tuesday, 1 February 2027 a Monday
        $blanks = fn (string $month): int => substr_count($this->get(route('calendar', ['month' => $month]))->assertOk()->getContent(), 'cal-day is-blank');
        $this->assertSame([1, 0], [$blanks('2026-12'), $blanks('2027-02')]);
        $this->get(route('calendar'))->assertSeeInOrder(['>Mon<', '>Sun<'], false);
    }

    public function test_only_what_the_person_may_see(): void
    {
        $this->fillDay($this->user);
        $this->hide('personal-expenses.view', 'notes.view', 'food.view');

        // Without the personal list the bill is a normal expense
        $this->assertEqualsCanonicalizing(['Lunch', 'Electricity bill'], $this->dayByKind()['expense']);
        $this->assertSame(['To the college', 'Gym'], $this->dayByKind()['other']);
        $this->get(route('calendar', ['date' => '2026-12-18']))->assertOk()->assertDontSee('Ration shop')->assertDontSee('data-cal-kind="note"', false)->assertDontSee('data-cal-kind="personal"', false);
        $this->get(route('timeline', ['date' => '2026-12-18']))->assertOk()->assertSee('To the college')->assertDontSee('Puff');
        $this->get(route('timeline', ['date' => 'x']))->assertOk();
    }
}
