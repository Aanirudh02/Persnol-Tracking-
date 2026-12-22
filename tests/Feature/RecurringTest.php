<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\RecurringMark;
use App\Models\Role;
use App\Models\User;
use App\Services\ComingUpService;
use App\Services\RecurringEntries;
use App\Services\RecurringTiming;
use App\Services\RecurringTracker;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Recurring (normal, family, income) and Coming up: the app suggests, the user decides, and everything
 * else is worked out from the entries.
 */
class RecurringTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->user = $this->newUser();
        $this->category = ExpenseCategory::create(['name' => 'Bills', 'user_id' => $this->user->id]);
        $this->actingAs($this->user);
    }

    private function newUser(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function expense(string $date, string $description = 'Broadband bill', float $amount = 500, array $extra = []): Expense
    {
        return Expense::create([
            'user_id' => $this->user->id, 'category_id' => $this->category->id, 'amount' => $amount, 'gst_amount' => 0,
            'date' => $date, 'time' => '10:00', 'description' => $description, 'payment_method' => 'UPI', ...$extra,
        ]);
    }

    /**
     * @param  array<int, string>  $dates
     */
    private function expenses(array $dates, string $description = 'Broadband bill', float $amount = 500): void
    {
        foreach ($dates as $date) {
            $this->expense($date, $description, $amount);
        }
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function found(string $book = 'normal'): Collection
    {
        return $this->get(route('recurring.index', $book))->assertOk()->viewData('found');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function track(string $name = 'Broadband bill', string $timing = '1 month', array $data = [], string $book = 'normal'): RecurringMark
    {
        $this->post(route('recurring.store', $book), ['name' => $name, 'timing' => $timing, ...$data])->assertSessionHasNoErrors()->assertRedirect(route('recurring.index', $book));

        return RecurringMark::query()->latest('id')->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(RecurringMark $mark): array
    {
        $groups = $this->get(route('recurring.index', $mark->book))->assertOk()->viewData('groups');

        return $groups->flatten(1)->first(fn (array $row): bool => $row['mark']->id === $mark->id);
    }

    private function comingUp(): TestResponse
    {
        return $this->get(route('coming-up.index'))->assertOk();
    }

    private function nextDate(RecurringMark $mark): ?string
    {
        return app(ComingUpService::class)->nextDate($mark->fresh(), app(RecurringTracker::class)->entriesOf($mark->fresh()))?->toDateString();
    }

    /**
     * @param  array<int, string>  $dates
     */
    #[DataProvider('repeatingDates')]
    public function test_the_usual_gap_gives_the_timing(array $dates, ?string $timing): void
    {
        $this->expenses($dates);

        $this->assertSame($timing, $this->found()->first()['guess']['timing'] ?? null ? $this->found()->first()['guess']['timing']->value() : null);
    }

    /**
     * @return array<string, array{array<int, string>, ?string}>
     */
    public static function repeatingDates(): array
    {
        return [
            'daily needs six, until then no fixed time' => [['2026-12-08', '2026-12-09', '2026-12-11', '2026-12-13', '2026-12-15'], 'any'],
            'daily' => [['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-11', '2026-12-13', '2026-12-15'], '1 day'],
            'weekly needs three' => [['2026-12-07', '2026-12-14'], null],
            'weekly' => [['2026-11-30', '2026-12-07', '2026-12-14'], '1 week'],
            'every two weeks' => [['2026-11-11', '2026-11-25', '2026-12-09'], '2 week'],
            'monthly' => [['2026-11-05', '2026-12-05'], '1 month'],
            'every two months' => [['2026-08-05', '2026-10-05', '2026-12-05'], '2 month'],
            'yearly' => [['2025-12-10', '2026-12-10'], '1 year'],
            'own gap' => [['2026-10-27', '2026-11-16', '2026-12-06'], '20 day'],
            'monthly with a month left out' => [['2026-09-12', '2026-10-15', '2026-12-16'], '1 month'],
            'short gaps with a long break' => [['2026-09-10', '2026-09-11', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20'], 'any'],
            'often, at no fixed time' => [['2026-10-01', '2026-10-08', '2026-11-20', '2026-12-10'], 'any'],
            'gaps that jump around' => [['2026-06-01', '2026-06-06', '2026-08-20', '2026-09-01', '2026-12-10'], null],
            'several on one day count once' => [['2026-12-05', '2026-12-05', '2026-12-05'], null],
            'over long ago' => [['2026-03-05', '2026-04-05', '2026-05-05'], null],
        ];
    }

    public function test_capital_letters_month_names_and_years_do_not_matter(): void
    {
        $this->expense('2026-11-05', 'Broadband bill, November 2026');
        $this->expense('2026-12-05', 'BROADBAND BILL - December');

        $item = $this->found()->sole();
        $this->assertSame('broadband bill', $item['key']);
        $this->get(route('recurring.index'))->assertSee('2 times, about every 30 days')->assertSee('BROADBAND BILL');
    }

    public function test_the_same_words_with_another_number_are_found_together(): void
    {
        $this->expense('2026-10-05', 'Airtel recharge 279');
        $this->expense('2026-11-05', 'Airtel recharge 299');
        $this->expense('2026-12-05', 'Airtel recharge 349');

        $item = $this->found()->sole();
        $this->assertCount(3, $item['keys']);

        $mark = $this->track('Airtel recharge', data: ['keys' => $item['keys'], 'category_id' => $this->category->id]);
        $this->assertSame(3, $this->row($mark)['times']);
    }

    public function test_archived_deleted_voluntary_and_sub_items_are_left_out(): void
    {
        $this->expense('2026-10-05');
        $this->expense('2026-11-05', extra: ['is_archived' => true]);
        $this->expense('2026-12-05', extra: ['is_voluntary' => true]);
        $this->expense('2026-12-06')->delete();
        $parent = $this->expense('2026-12-07', 'Shop');
        $this->expense('2026-12-07', extra: ['parent_id' => $parent->id]);

        $this->assertTrue($this->found()->isEmpty());
    }

    public function test_normal_copies_of_family_expenses_are_suggested_only_in_the_family_book(): void
    {
        $category = PersonalExpenseCategory::create(['name' => 'Home', 'user_id' => $this->user->id]);
        foreach (['2026-11-05', '2026-12-05'] as $date) {
            $copy = $this->expense($date, 'Milk card');
            PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $category->id, 'amount' => 500, 'gst_amount' => 0, 'date' => $date, 'description' => 'Milk card', 'payment_method' => 'UPI', 'done_by' => 'Me', 'expense_id' => $copy->id]);
        }

        $this->assertTrue($this->found()->isEmpty());
        $this->assertCount(1, $this->found('personal'));

        $family = PersonalExpense::query()->latest('id')->first();
        $this->get(route('expenses.index'))->assertOk()->assertSee(e(route('recurring.create', ['book' => 'personal', 'entry' => $family->id])), false);
    }

    public function test_a_tracked_item_counts_the_normal_copies_of_personal_expenses(): void
    {
        $personal = PersonalExpenseCategory::create(['name' => 'Personal', 'user_id' => $this->user->id]);
        $copy = $this->expense('2026-09-12', '[Personal] Spotify Recharge', 139);
        $original = PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $personal->id, 'amount' => 139, 'gst_amount' => 0, 'date' => '2026-09-12', 'description' => 'Spotify Recharge', 'payment_method' => 'UPI', 'done_by' => 'Me', 'expense_id' => $copy->id]);
        $this->expense('2026-10-15', 'Spotify Recharge', 69);
        $this->expense('2026-12-16', 'Sptofiy Recharge', 69);

        // All three are suggested as one, spelling mistake included
        $item = $this->found()->sole();
        $this->assertSame('Spotify Recharge', $item['name']);
        $this->assertSame(3, $item['guess']['times']);
        $this->assertSame('1 month', $item['guess']['timing']->value());

        $category = $this->track('', '1 month', ['match' => 'category', 'category_id' => $this->category->id]);
        $this->assertSame(3, $this->row($category)['times']);
        $this->get(route('recurring.index'))->assertSee('3 times since 12 Sep 2026')->assertSee('₹277 in all');
        $this->get(route('recurring.show', $category))->assertOk()->assertSee('12 Sep 2026')->assertSee('₹139');

        // Tracked under Family as well: it counts there only
        $this->track('Spotify Recharge', '1 month', [], 'personal');
        $this->assertNotNull($original->fresh()->recurring_mark_id);
        $this->assertSame(2, $this->row($category)['times']);
    }

    public function test_one_thing_written_in_many_ways_is_one_suggestion(): void
    {
        foreach (['2026-12-01' => 'Coffe Meet Break-1', '2026-12-02' => 'Cofee Break -1', '2026-12-04' => 'Coffee Meet Break 2', '2026-12-07' => 'Coffee Break -1 , Surya Bakery', '2026-12-09' => 'Surya Bakery Coffee Break', '2026-12-11' => 'Coffe meet  Break -2', '2026-12-14' => 'Coffe Meet Break-1'] as $date => $name) {
            $this->expense($date, $name, 50);
        }
        $this->expense('2026-12-03', 'Auto to office');

        $item = $this->found()->sole();
        $this->assertSame(7, $item['guess']['times']);
        $this->assertSame('1 day', $item['guess']['timing']->value());

        $mark = $this->track($item['name'], '1 day', ['keys' => $item['keys']]);
        $this->assertSame(7, $this->row($mark)['times']);
    }

    public function test_bills_with_different_numbers_or_names_stay_apart(): void
    {
        foreach (['2026-11-05', '2026-12-05'] as $date) {
            $this->expense($date, 'LIC 1234', 500);
            $this->expense($date, 'LIC 5678', 900);
            $this->expense($date, 'House rent', 8000);
            $this->expense($date, 'Shop rent', 5000);
        }

        $this->assertSame(['House rent', 'LIC 1234', 'LIC 5678', 'Shop rent'], $this->found()->pluck('name')->sort()->values()->all());
    }

    public function test_a_category_with_different_descriptions_is_suggested_and_can_be_refused(): void
    {
        $skylink = PersonalExpenseCategory::create(['name' => 'SkyLink Recharge', 'user_id' => $this->user->id]);
        $add = fn (string $date, string $name, float $amount): PersonalExpense => PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $skylink->id, 'amount' => $amount, 'gst_amount' => 0, 'date' => $date, 'description' => $name, 'payment_method' => 'Cash', 'done_by' => 'Father']);
        $add('2026-10-04', 'TV pack', 700);
        $add('2026-11-04', 'For the dish', 707);

        $item = $this->found('personal')->sole();
        $this->assertSame([$skylink->id, 'SkyLink Recharge', '1 month'], [$item['category_id'], $item['name'], $item['guess']['timing']->value()]);
        $this->get(route('recurring.index', 'personal'))->assertSee('Everything in this category');
        $this->get(route('recurring.create', ['book' => 'personal', 'category' => $skylink->id]))->assertOk()->assertViewHas('values', fn (array $values): bool => $values['match'] === 'category' && $values['category_id'] === $skylink->id);

        $refuse = ['match' => 'category', 'category_id' => $skylink->id, 'name' => 'SkyLink Recharge'];
        $this->post(route('recurring.refuse', 'personal'), $refuse)->assertSessionHas('success');
        $this->assertTrue($this->found('personal')->isEmpty());

        // Still possible by hand, and "Stop tracking" does not bring the suggestion back
        $mark = $this->track('', '1 month', ['match' => 'category', 'category_id' => $skylink->id], 'personal');
        $this->assertSame(1, RecurringMark::query()->count());
        $this->delete(route('recurring.destroy', $mark));
        $this->assertTrue($this->found('personal')->isEmpty());

        $this->actingAs($this->newUser());
        $this->post(route('recurring.refuse', 'personal'), $refuse)->assertNotFound();
    }

    public function test_a_few_entries_with_other_amounts_or_a_broad_category_are_not_suggested(): void
    {
        $xerox = ExpenseCategory::create(['name' => 'Xerox', 'user_id' => $this->user->id]);
        $this->expense('2026-11-05', 'Annexure', 180, ['category_id' => $xerox->id]);
        $this->expense('2026-12-05', 'Night print', 25, ['category_id' => $xerox->id]);
        foreach (['2026-11-06' => 'Pen', '2026-12-06' => 'Lamp'] as $date => $name) {
            $this->expense($date, $name, 50);
        }

        $this->assertTrue($this->found()->isEmpty());
    }

    public function test_one_bill_paid_with_two_methods_is_one_entry(): void
    {
        foreach (['2026-11-05', '2026-12-05'] as $date) {
            $this->post(route('expenses.store'), [
                'amount' => 900, 'date' => $date, 'description' => 'Electricity', 'payment_method' => 'Split', 'category_id' => $this->category->id,
                'add_group_expense' => 1, 'group_expenses' => [['amount' => 500, 'payment_method' => 'UPI'], ['amount' => 400, 'payment_method' => 'Cash']],
            ])->assertSessionHasNoErrors();
        }

        $row = $this->row($this->track('Electricity'));
        $this->assertSame(2, $row['times']);
        $this->assertSame(900.0, $row['last']['amount']);
    }

    public function test_track_links_the_entries_and_new_ones_join_by_themselves(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();

        $this->assertTrue($this->found()->isEmpty());
        $this->assertSame(2, Expense::query()->where('recurring_mark_id', $mark->id)->count());

        $new = $this->expense('2026-12-16', 'Broadband bill, December', 600);
        $row = $this->row($mark);
        $this->assertSame(600.0, $row['last']['amount']);
        $this->assertSame(500.0, $row['previous']['amount']);
        $this->get(route('recurring.index'))->assertSee('+₹100 (20%)');

        // A linked entry stays when its description is changed
        $new->update(['description' => 'Fibre internet']);
        $this->assertSame(3, $this->row($mark)['times']);
        $this->get(route('recurring.show', $mark))->assertOk()->assertSee('Fibre internet')->assertSee('Take out of this item');

        $this->delete(route('recurring.entries.take-out', [$mark, $new->id]))->assertRedirect();
        $this->assertSame(2, $this->row($mark)['times']);
    }

    public function test_the_list_filters_by_period_and_search(): void
    {
        $this->expenses(['2026-10-05', '2026-11-05']);
        $this->track();
        $this->expenses(['2026-11-10', '2026-12-10'], 'Netflix plan', 649);
        $this->track('Netflix plan');

        $names = fn (array $query): array => $this->get(route('recurring.index', ['normal', ...$query]))->assertOk()
            ->viewData('groups')->flatten(1)->map(fn (array $row): string => $row['mark']->name)->sort()->values()->all();

        $this->assertSame(['Broadband bill', 'Netflix plan'], $names([]));
        $this->assertSame(['Netflix plan'], $names(['period' => 'month']));
        $this->assertSame(['Broadband bill', 'Netflix plan'], $names(['period' => 'last_month']));
        $this->assertSame(['Broadband bill'], $names(['search' => 'broad']));

        $this->get(route('recurring.index', ['normal', 'period' => 'last_month']))
            ->assertViewHas('inPeriod', 1149.0)->assertSee('Paid: Last month');
        $this->get(route('recurring.index', ['normal', 'search' => 'nothing like this']))->assertSee('Nothing tracked matches these filters');
    }

    public function test_an_edited_or_deleted_entry_corrects_the_next_date(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();
        $this->assertSame('2027-01-05', $this->nextDate($mark));

        $last = Expense::query()->latest('date')->first();
        $last->update(['date' => '2026-12-09']);
        $this->assertSame('2027-01-09', $this->nextDate($mark));

        $last->delete();
        $this->assertSame('2026-12-05', $this->nextDate($mark));
        $this->get(route('recurring.index'))->assertSee('Late by 11 days');
    }

    public function test_month_ends_are_safe(): void
    {
        $this->expenses(['2026-10-31', '2026-11-30'], 'Rent');
        $mark = $this->track('Rent');
        $this->assertSame('2026-12-31', $this->nextDate($mark));

        $timing = RecurringTiming::parse('1 month');
        $this->assertSame('2027-02-28', $timing->after(Carbon::parse('2027-01-31'))->toDateString());
        $this->assertSame('2027-03-31', $timing->after(Carbon::parse('2027-01-31'), 2)->toDateString());
        $this->assertSame('2027-02-28', RecurringTiming::parse('1 year')->after(Carbon::parse('2026-02-28'))->toDateString());
    }

    public function test_a_next_date_set_by_hand_holds_until_the_next_entry(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track(data: ['next_date' => '2027-01-20']);
        $this->assertSame('2027-01-20', $this->nextDate($mark));

        $this->expense('2026-12-15');
        $this->assertSame('2027-01-15', $this->nextDate($mark));
    }

    public function test_a_refused_item_is_not_suggested_again_but_can_be_added(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $item = $this->found()->sole();

        $this->post(route('recurring.refuse', 'normal'), ['name' => 'Broadband bill', 'keys' => $item['keys']])->assertRedirect();
        $this->expense('2026-12-16');
        $this->assertTrue($this->found()->isEmpty());

        $this->track();
        $this->assertSame(1, RecurringMark::query()->count());
    }

    public function test_the_timing_can_be_changed_from_the_list(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();

        $this->post(route('recurring.timing', $mark), ['timing' => '2 week'])->assertSessionHas('success', 'Broadband bill moved to Other gaps.');
        $this->assertSame('Every 2 weeks', $mark->fresh()->timing()->label());
        $this->assertSame('2026-12-19', $this->nextDate($mark));
        $this->post(route('recurring.timing', $mark), ['timing' => 'any'])->assertSessionHasNoErrors();
        $this->assertFalse($mark->fresh()->timing()->isFixed());

        foreach (['own', '0 week', '2 moons', ''] as $wrong) {
            $this->post(route('recurring.timing', $mark), ['timing' => $wrong])->assertSessionHasErrors('timing');
        }
    }

    public function test_a_changed_timing_is_asked_and_the_answer_is_kept(): void
    {
        $this->expenses(['2026-05-05', '2026-06-05']);
        $mark = $this->track();
        $this->expenses(['2026-08-05', '2026-10-05', '2026-12-05']);

        $this->get(route('recurring.index'))->assertSee('Broadband bill now comes about every 61 days. Change it?');
        $this->post(route('recurring.timing', $mark), ['timing' => '2 month', 'keep' => 1])->assertRedirect();
        $this->get(route('recurring.index'))->assertDontSee('Change it?');
        $this->assertSame('1 month', $mark->fresh()->timing()->value());

        // Another real change later is a new question
        $this->travelTo('2027-01-06');
        $this->expenses(['2026-12-12', '2026-12-19', '2026-12-26', '2027-01-02']);
        $this->get(route('recurring.index'))->assertSee('now comes about every 7 days');
        $this->post(route('recurring.timing', $mark), ['timing' => '1 week']);
        $this->assertSame('1 week', $mark->fresh()->timing()->value());
        $this->get(route('recurring.index'))->assertDontSee('Change it?');
    }

    public function test_a_description_written_differently_is_asked_once(): void
    {
        $this->expenses(['2026-10-05', '2026-11-05'], 'Airtel recharge');
        $mark = $this->track('Airtel recharge');
        $this->expense('2026-12-05', 'Airtel recharge 349', 349);
        $this->expense('2026-12-06', 'Airtel recharge plan', 99);

        $this->get(route('recurring.index'))->assertSee('Airtel recharge 349” the same as')->assertSee('Airtel recharge plan” the same as');
        $this->post(route('recurring.same', $mark), ['key' => 'airtel recharge 349', 'same' => 1]);
        $this->post(route('recurring.same', $mark), ['key' => 'airtel recharge plan', 'same' => 0]);

        $this->assertSame(3, $this->row($mark)['times']);
        $this->expense('2026-12-16', 'Airtel recharge plan', 99);
        $this->get(route('recurring.index'))->assertDontSee('the same as');
    }

    public function test_daily_items_are_counted_for_the_same_days_of_both_months(): void
    {
        $this->expenses(['2026-11-03', '2026-11-04', '2026-11-28'], 'Tea', 10);
        $this->expenses(['2026-12-10', '2026-12-11', '2026-12-14', '2026-12-15'], 'Tea', 12);
        $mark = $this->track('Tea', '1 day');

        $row = $this->row($mark);
        $this->assertSame([4, 48.0, 2, 20.0], [$row['month_times'], $row['month_total'], $row['last_month_times'], $row['last_month_total']]);
        $this->assertNull($row['next']);
        $this->comingUp()->assertDontSee('>Tea<', false);
        $this->get(route('recurring.show', $mark))->assertOk()->assertSee('Total each month');
    }

    public function test_stop_start_again_and_entered_again(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();

        $this->post(route('recurring.stop', $mark), ['stopped_on' => '2026-12-10', 'stop_reason' => 'Moved house'])->assertRedirect();
        $page = $this->get(route('recurring.index'))->assertSee('Moved house')->assertDontSee('Entered again on');
        $this->assertTrue($page->viewData('groups')->isEmpty());
        $this->comingUp()->assertDontSee('Broadband bill');
        $this->assertSame(2, Expense::query()->count());

        $this->expense('2026-12-16');
        $this->get(route('recurring.index'))->assertSee('Entered again on 16 Dec 2026');
        $this->assertTrue($this->found()->isEmpty());

        $this->post(route('recurring.start-again', $mark), [])->assertSessionHasErrors('next_date');
        $this->post(route('recurring.start-again', $mark), ['next_date' => '2026-12-30'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-30', $this->nextDate($mark));
        $this->assertNull($mark->fresh()->stop_reason);
    }

    public function test_the_app_asks_if_it_is_still_running_and_never_stops_it_itself(): void
    {
        $this->expenses(['2026-09-05', '2026-10-05']);
        $mark = $this->track();

        $this->get(route('recurring.index'))->assertSee('Is Broadband bill still running?');
        $this->assertSame(RecurringMark::TRACKED, $mark->fresh()->status);
        $this->comingUp()->assertSee('May have stopped');

        $this->post(route('recurring.running', $mark))->assertRedirect();
        $this->get(route('recurring.index'))->assertDontSee('still running?');
        $this->assertSame('2027-01-05', $this->nextDate($mark));

        $this->travelTo('2027-02-06');
        $this->get(route('recurring.index'))->assertSee('still running?');
    }

    public function test_delete_keeps_the_entries_and_is_not_suggested_again(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();

        $this->delete(route('recurring.destroy', $mark))->assertRedirect(route('recurring.index', 'normal'));
        $this->assertSame(2, Expense::query()->whereNull('recurring_mark_id')->count());
        $this->assertTrue($this->found()->isEmpty());
        $this->get(route('recurring.show', $mark))->assertNotFound();

        $this->track();
        $this->assertSame(1, RecurringMark::query()->count());
    }

    public function test_added_by_hand_before_the_first_entry(): void
    {
        $mark = $this->track('Car insurance', '1 year', ['usual_amount' => 8000, 'next_date' => '2027-01-10', 'category_id' => $this->category->id]);
        $this->comingUp()->assertSee('Car insurance')->assertSee('₹8,000');
        $this->get(route('recurring.show', $mark))->assertOk()->assertSee('No entries yet');

        $this->expense('2026-12-16', 'car insurance', 8200);
        $this->assertSame('2027-12-16', $this->nextDate($mark));

        $this->track('Gym');
        $this->comingUp()->assertSee('Not enough entries yet:')->assertSee('Gym');
    }

    public function test_the_same_item_cannot_be_tracked_twice(): void
    {
        $this->track();
        $this->post(route('recurring.store', 'normal'), ['name' => 'BROADBAND bill', 'timing' => '1 month'])->assertSessionHasErrors('name');
        $this->post(route('recurring.store', 'normal'), ['name' => '', 'timing' => '1 month'])->assertSessionHasErrors('name');
        $this->post(route('recurring.store', 'normal'), ['name' => '...', 'timing' => '1 month'])->assertSessionHasErrors('name');
        $this->post(route('recurring.store', 'normal'), ['name' => 'Gym', 'timing' => '1 month', 'usual_amount' => -5])->assertSessionHasErrors('usual_amount');
        $this->assertSame(1, RecurringMark::query()->count());
    }

    public function test_edit_keeps_the_old_description_with_the_item(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();
        $this->get(route('recurring.edit', $mark))->assertOk()->assertSee('value="2027-01-05"', false);

        $this->put(route('recurring.update', $mark), ['match' => 'item', 'name' => 'Internet', 'timing' => '1 month', 'category_id' => $this->category->id])->assertSessionHasNoErrors();
        $this->expense('2026-12-15');
        $row = $this->row($mark->fresh());
        $this->assertSame(3, $row['times']);
        $this->assertSame('Bills', $row['category']);
    }

    public function test_a_category_mark_covers_its_subcategories_and_an_item_wins(): void
    {
        $sub = ExpenseCategory::create(['name' => 'Electricity', 'user_id' => $this->user->id, 'parent_id' => $this->category->id]);
        $this->expenses(['2026-11-05', '2026-12-05']);
        $this->expense('2026-12-08', 'EB', 900, ['category_id' => $sub->id]);

        $category = $this->track('', 'any', ['match' => 'category', 'category_id' => $this->category->id]);
        $this->assertSame('Bills', $category->name);
        $this->assertSame(3, $this->row($category)['times']);

        $item = $this->track();
        $this->assertSame(1, $this->row($category)['times']);
        $this->assertSame(2, $this->row($item)['times']);

        $this->post(route('recurring.store', 'normal'), ['match' => 'category', 'category_id' => $this->category->id, 'timing' => '1 month'])->assertSessionHasErrors('category_id');
    }

    public function test_each_subcategory_gets_its_own_timing_and_amount(): void
    {
        $ids = collect(['Mobile', 'TV', 'Internet'])->mapWithKeys(fn (string $name): array => [$name => ExpenseCategory::create(['name' => $name, 'user_id' => $this->user->id, 'parent_id' => $this->category->id])->id]);
        $base = ['match' => 'category', 'category_id' => $this->category->id, 'by_subcategory' => 1];

        $this->post(route('recurring.store', 'normal'), [...$base, 'subs' => [$ids['TV'] => ['timing' => '1 month']]])->assertSessionHasErrors('subs');
        $this->post(route('recurring.store', 'normal'), [...$base, 'subs' => [
            $ids['Mobile'] => ['on' => 1, 'timing' => '28 day', 'usual_amount' => 299, 'next_date' => '2026-12-20'],
            $ids['TV'] => ['timing' => '1 month'],
            $ids['Internet'] => ['on' => 1, 'timing' => '1 month', 'usual_amount' => '', 'next_date' => ''],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success', 'Mobile, Internet are now tracked.');

        $this->assertSame(['Internet' => '1 month', 'Mobile' => '28 day'], RecurringMark::query()->orderBy('name')->get()->mapWithKeys(fn (RecurringMark $mark): array => [$mark->name => $mark->timing()->value()])->all());
        $this->comingUp()->assertSee('Mobile')->assertSee('₹299');
    }

    public function test_a_merged_category_keeps_its_mark(): void
    {
        $mark = $this->track('', '1 month', ['match' => 'category', 'category_id' => $this->category->id]);
        $target = ExpenseCategory::create(['name' => 'Household', 'user_id' => $this->user->id]);
        $this->category->update(['merged_into_id' => $target->id]);
        $this->expense('2026-12-05', 'Gas', 1100, ['category_id' => $target->id]);

        $this->assertSame(1, $this->row($mark)['times']);
    }

    public function test_coming_up_lists_expenses_family_and_income_by_date(): void
    {
        $family = PersonalExpenseCategory::create(['name' => 'Home', 'user_id' => $this->user->id]);
        $this->expenses(['2026-11-20', '2026-12-04'], 'Gardener', 300);
        foreach (['2026-10-25', '2026-11-25'] as $date) {
            PersonalExpense::create(['user_id' => $this->user->id, 'category_id' => $family->id, 'amount' => 700, 'gst_amount' => 0, 'date' => $date, 'description' => 'Medicines', 'payment_method' => 'Cash', 'done_by' => 'Me']);
            Income::create(['user_id' => $this->user->id, 'amount' => 5000, 'source' => 'Salary', 'date' => Carbon::parse($date)->addDays(5), 'payment_method' => 'UPI', 'tally_mode' => 'separate']);
        }
        $this->track('Gardener', '2 week');
        $this->track('Medicines', book: 'personal');
        $this->track('Salary', book: 'income');

        $page = $this->comingUp();
        $rows = $page->viewData('rows')->map(fn (array $row): string => $row['date']->format('d M').' '.$row['name'])->all();
        $this->assertSame(['18 Dec Gardener', '25 Dec Medicines', '30 Dec Salary', '01 Jan Gardener', '15 Jan Gardener'], $rows);
        $this->assertSame([1600.0, 5000.0], [$page->viewData('to_pay'), $page->viewData('to_receive')]);

        foreach (['normal', 'personal', 'income'] as $book) {
            $this->get(route('recurring.index', $book))->assertOk();
        }
    }

    public function test_the_expected_amount_is_about_when_it_goes_up_and_down(): void
    {
        foreach ([800, 1200, 950, 1400, 1000] as $index => $amount) {
            $this->expense(Carbon::parse('2026-08-05')->addMonths($index)->toDateString(), 'Electricity', $amount);
        }
        foreach ([500, 500, 500, 650, 650] as $index => $amount) {
            $this->expense(Carbon::parse('2026-08-06')->addMonths($index)->toDateString(), 'Rent', $amount);
        }
        $this->track('Electricity');
        $this->track('Rent');

        $rows = $this->comingUp()->viewData('rows')->keyBy('name');
        $this->assertSame([1000.0, true], [$rows['Electricity']['amount'], $rows['Electricity']['about']]);
        $this->assertSame([650.0, false], [$rows['Rent']['amount'], $rows['Rent']['about']]);
    }

    public function test_the_add_form_hint(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $hint = fn (array $query, string $book = 'normal') => $this->getJson(route('recurring.hint', ['book' => $book, 'date' => '2026-12-16', ...$query]))->assertOk();

        $hint(['description' => 'broadband BILL'])->assertJson(['name' => null]);
        $mark = $this->track();
        $hint(['description' => 'broadband BILL'])->assertJson(['name' => 'Broadband bill', 'counted' => false, 'last' => ['amount' => 500, 'date' => '05 Dec 2026']]);
        $hint(['description' => 'Broadband bill', 'except' => Expense::query()->latest('date')->value('id')])->assertJson(['last' => ['date' => '05 Nov 2026']]);
        $hint(['description' => 'Something else'])->assertJson(['name' => null]);

        $mark->update(['every_count' => 1, 'every_unit' => 'day']);
        $hint(['description' => 'Broadband bill'])->assertJson(['counted' => true, 'times' => 1, 'total' => 500, 'month' => 'December']);
    }

    public function test_the_reason_for_a_change_is_saved_and_kept_on_edit(): void
    {
        $data = ['amount' => 600, 'date' => '2026-12-16', 'description' => 'Broadband bill', 'payment_method' => 'UPI', 'category_id' => $this->category->id];
        $this->post(route('expenses.store'), [...$data, 'amount_change_note' => 'New plan'])->assertSessionHasNoErrors();
        $expense = Expense::sole();
        $this->assertSame('New plan', $expense->amount_change_note);

        $this->put(route('expenses.update', $expense), $data)->assertSessionHasNoErrors();
        $this->assertSame('New plan', $expense->fresh()->amount_change_note);

        $mark = $this->track();
        $this->put(route('recurring.entries.reason', [$mark, $expense->id]), ['amount_change_note' => 'Faster plan'])->assertRedirect();
        $this->get(route('recurring.show', $mark))->assertSee('Faster plan');
    }

    public function test_a_new_category_and_a_new_item_need_no_code(): void
    {
        $new = ExpenseCategory::create(['name' => 'Drone parts', 'user_id' => $this->user->id]);
        $this->expense('2026-11-05', 'Propellers', 200, ['category_id' => $new->id]);
        $this->expense('2026-12-05', 'Propellers', 200, ['category_id' => $new->id]);

        $this->assertSame('Propellers', $this->found()->sole()['last']['description']);
        $this->get(route('recurring.create', 'normal'))->assertOk()->assertSee('Drone parts');
        $this->get(route('expenses.index'))->assertOk()->assertSee('Drone parts');
    }

    public function test_the_actions_menu_leads_to_the_item_or_to_tracking_it(): void
    {
        $expense = $this->expense('2026-12-05');
        $url = route('recurring.create', ['book' => 'normal', 'entry' => $expense->id]);
        $this->get(route('expenses.index'))->assertSee(e($url), false)->assertSee(route('expenses.create', ['from' => $expense->id]), false);
        $this->get($url)->assertOk()->assertSee('value="Broadband bill"', false);
        $this->get($url.'&timing=3+month')->assertOk()->assertSee('<option value="3 month" selected', false);
        $this->get($url.'&timing[]=x&keys[0][]=x')->assertOk();

        $mark = $this->track();
        $this->get(route('expenses.index'))->assertSee('Recurring history');
        $this->get($url)->assertRedirect(route('recurring.show', $mark));
    }

    public function test_other_people_s_items_cannot_be_opened_or_changed(): void
    {
        $this->expenses(['2026-11-05', '2026-12-05']);
        $mark = $this->track();
        $expense = Expense::query()->first();

        $this->actingAs($this->newUser());
        $this->get(route('recurring.show', $mark))->assertForbidden();
        $this->get(route('recurring.edit', $mark))->assertForbidden();
        $this->put(route('recurring.update', $mark), ['name' => 'X', 'timing' => '1 month'])->assertForbidden();
        $this->post(route('recurring.timing', $mark), ['timing' => '1 week'])->assertForbidden();
        $this->post(route('recurring.stop', $mark), ['stopped_on' => '2026-12-16'])->assertForbidden();
        $this->delete(route('recurring.destroy', $mark))->assertForbidden();
        $this->get(route('recurring.create', ['book' => 'normal', 'entry' => $expense->id]))->assertNotFound();
        $this->get(route('expenses.create', ['from' => $expense->id]))->assertNotFound();
        $this->get(route('expenses.create', ['recurring' => $mark->id]))->assertNotFound();
        $this->get(route('recurring.index'))->assertOk()->assertDontSee('Broadband bill');
        $this->comingUp()->assertDontSee('Broadband bill');
    }

    public function test_names_without_their_month(): void
    {
        $this->assertSame('Broadband bill', RecurringEntries::itemName('Broadband bill, November 2026'));
        $this->assertSame('Rent', RecurringEntries::itemName('Rent (Dec)'));
        $this->assertSame('May', RecurringEntries::itemName('May'));
        $this->assertSame('Rent, December 2026', RecurringEntries::withMonthOf('Rent, November 2026', Carbon::parse('2026-11-05'), Carbon::parse('2026-12-05')));
        $this->assertSame('Rent', RecurringEntries::withMonthOf('Rent', Carbon::parse('2026-11-05'), Carbon::parse('2026-12-05')));
    }

    public function test_a_suggestion_has_a_history_page_with_a_graph_and_a_category_check(): void
    {
        $this->expenses(['2026-09-12', '2026-10-12'], 'Spotify', 100);
        $last = $this->expense('2026-11-12', 'Spotify', 77);
        $url = route('recurring.history', ['book' => 'normal', 'entry' => $last->id]);
        $this->get(route('recurring.index', 'normal'))->assertOk()->assertSee('href="'.$url.'"', false)->assertSee('₹277 in all')->assertSee('In Bills');

        $this->get($url)->assertOk()->assertSee('data-rec-chart', false)->assertSee('All 3 are in Bills')->assertSee('Nothing else untracked is in this category.')
            ->assertSeeInOrder(['12 Nov 2026', '₹77', '31 days', '12 Oct 2026', '₹100', '30 days', '12 Sep 2026', 'First'])
            ->assertSee('href="'.route('expenses.show', $last).'"', false);

        // Another entry of the category, and one of these moved to a category of its own
        $music = ExpenseCategory::create(['name' => 'Music', 'user_id' => $this->user->id]);
        $last->update(['category_id' => $music->id]);
        $this->expense('2026-12-01', 'Gaana pack', 99);
        $this->get($url)->assertOk()->assertSee('2 of 3 are in Bills')->assertSee('The others: Music')->assertSee('1 more in this category is not part of it: Gaana pack');

        // Tracked: the same link leads to the item. Refused: back to the list with its message
        $mark = $this->track('Spotify');
        $this->get($url)->assertRedirect(route('recurring.show', $mark));
        $this->delete(route('recurring.destroy', $mark));
        $this->from($url)->followingRedirects()->post(route('recurring.refuse', 'normal'), ['name' => 'Spotify', 'keys' => ['spotify']])->assertOk()->assertSee('will not suggest Spotify again');
        $this->actingAs($this->newUser())->get($url)->assertRedirect(route('recurring.index', 'normal'));
    }

    public function test_a_suggested_category_has_a_history_page_too(): void
    {
        $skylink = ExpenseCategory::create(['name' => 'SkyLink Recharge', 'user_id' => $this->user->id]);
        $this->expense('2026-10-04', 'TV pack', 700, ['category_id' => $skylink->id]);
        $this->expense('2026-11-04', 'For the dish', 707, ['category_id' => $skylink->id]);

        $this->get(route('recurring.history', ['book' => 'normal', 'category' => $skylink->id]))->assertOk()
            ->assertSee('All 2 are in SkyLink Recharge')->assertSee('TV pack')->assertSee('For the dish')->assertDontSee('Track the whole category');
    }

    public function test_a_history_can_be_sorted_by_date_and_amount_both_ways(): void
    {
        $this->expense('2026-09-12', 'Spotify', 139);
        $this->expense('2026-10-12', 'Spotify', 69);
        $id = $this->expense('2026-11-12', 'Spotify', 79)->id;
        $amounts = fn (string $url): array => $this->get($url)->assertOk()->viewData('rows')->getCollection()->pluck('entry.amount')->all();
        $check = function (callable $url) use ($amounts): void {
            $this->assertSame([79.0, 69.0, 139.0], $amounts($url([])));
            $this->assertSame([139.0, 69.0, 79.0], $amounts($url(['sort' => 'date', 'dir' => 'asc'])));
            $this->assertSame([139.0, 79.0, 69.0], $amounts($url(['sort' => 'amount', 'dir' => 'desc'])));
            $this->assertSame([69.0, 79.0, 139.0], $amounts($url(['sort' => 'amount', 'dir' => 'asc'])));
        };

        $check(fn (array $query): string => route('recurring.history', ['book' => 'normal', 'entry' => $id, ...$query]));
        $mark = $this->track('Spotify');
        $check(fn (array $query): string => route('recurring.show', [$mark, ...$query]));
    }
}
