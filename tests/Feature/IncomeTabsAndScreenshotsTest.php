<?php

namespace Tests\Feature;

use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\LookupOption;
use App\Models\MoneyBack;
use App\Models\Role;
use App\Models\User;
use App\Services\CloudinaryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * The Income list by payment method or source, and screenshots saved with an income.
 */
class IncomeTabsAndScreenshotsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->roles()->attach(Role::firstOrCreate(['name' => 'Admin'], ['display_name' => 'Administrator']));
        $this->actingAs($this->user);
    }

    private function income(float $amount, string $method, string $source, string $date = '2026-12-10'): Income
    {
        return Income::create(['user_id' => $this->user->id, 'amount' => $amount, 'source' => $source, 'date' => $date, 'payment_method' => $method, 'tally_mode' => 'separate']);
    }

    /**
     * @param  array<string, string>  $query
     * @return Collection<int, string> like "Cash 150 (2)"
     */
    private function tabs(array $query = []): Collection
    {
        return $this->get(route('income.index', $query))->assertOk()->viewData('tabs')
            ->map(fn (array $tab): string => $tab['label'].' '.$tab['total'].' ('.$tab['count'].')');
    }

    public function test_all_comes_first_then_cash_upi_and_the_others(): void
    {
        $this->income(100, 'Cash', 'Pocket Money');
        $this->income(50, 'cash ', 'Change');
        $this->income(10000, 'Bank Transfer', 'Salary');
        $this->income(500, 'UPI', 'Pocket Money');

        $this->assertSame(['All 10650 (4)', 'Cash 150 (2)', 'UPI 500 (1)', 'Bank Transfer 10000 (1)'], $this->tabs()->all());
        $this->get(route('income.index'))->assertViewHas('tab', null)->assertViewHas('incomes', fn ($incomes): bool => $incomes->total() === 4);
        $this->get(route('income.index', ['tab' => 'cash']))->assertViewHas('incomes', fn ($incomes): bool => $incomes->total() === 2)->assertViewHas('totalAmount', 150.0);
    }

    public function test_the_tabs_can_be_by_source(): void
    {
        $this->income(100, 'Cash', 'Pocket Money');
        $this->income(500, 'UPI', 'Pocket Money');
        $this->income(10000, 'UPI', 'Salary');

        $this->assertSame(['All 10600 (3)', 'Salary 10000 (1)', 'Pocket Money 600 (2)'], $this->tabs(['by' => 'source'])->all());
        $this->get(route('income.index', ['by' => 'source', 'tab' => 'pocket money']))->assertViewHas('incomes', fn ($incomes): bool => $incomes->total() === 2)
            // Switching back starts at All
            ->assertSee('href="'.route('income.index').'"', false);
    }

    public function test_the_tabs_follow_the_month_the_status_and_money_given_back(): void
    {
        $cash = $this->income(100, 'Cash', 'Pocket Money');
        $this->income(300, 'UPI', 'Pocket Money', '2026-11-05');
        MoneyBack::create(['user_id' => $this->user->id, 'income_id' => $cash->id, 'kind' => MoneyBack::KIND_GIVEN_BACK, 'amount' => 40, 'date' => '2026-12-11', 'payment_method' => 'Cash']);

        $this->assertSame(['All 60 (1)', 'Cash 60 (1)'], $this->tabs(['month' => '2026-12'])->all());
        // The open tab stays in a month without any, and the month picker keeps it
        $this->assertSame(['All 60 (1)', 'Cash 60 (1)', 'Upi 0 (0)'], $this->tabs(['month' => '2026-12', 'tab' => 'upi'])->all());
        $this->get(route('income.index', ['month' => '2026-12', 'tab' => 'upi']))->assertSee('No income records found')->assertSee('name="tab" value="upi"', false);

        $cash->update(['closed_at' => now(), 'close_outcome' => 'kept']);
        $response = $this->get(route('income.index', ['status' => 'closed', 'tab' => 'cash']))->assertOk();
        $this->assertSame(1, $response->viewData('statusCounts')['closed']);
        $this->assertSame(['All', 'Cash'], $response->viewData('tabs')->pluck('label')->all());
        $this->get(route('income.index', ['tab' => ['x'], 'by' => ['y']]))->assertOk();
    }

    public function test_screenshots_can_be_added_seen_and_removed(): void
    {
        $this->mock(CloudinaryService::class)->shouldReceive('upload')->times(3)->andReturn('https://res.cloudinary.com/x/one.jpg', 'https://res.cloudinary.com/x/two.jpg', 'https://res.cloudinary.com/x/three.jpg');
        $fields = ['amount' => 500, 'source' => 'Pocket Money', 'date' => '2026-12-18', 'payment_method' => 'UPI'];
        $image = fn (string $name): UploadedFile => UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $this->post(route('income.store'), [...$fields, 'images' => [$image('a.png'), $image('b.png')]])->assertSessionHasNoErrors();
        $income = Income::sole();
        $this->assertCount(2, $income->imageUrls());
        $this->get(route('income.index'))->assertOk()->assertSee('one.jpg')->assertSee('two.jpg');
        $this->get(route('income.show', $income))->assertOk()->assertSee('one.jpg');
        $this->get(route('income.edit', $income))->assertOk()->assertSee('multipart/form-data')->assertSee('remove_attachment_ids[]', false);

        $first = $income->attachments()->first();
        $this->put(route('income.update', $income), [...$fields, 'remove_attachment_ids' => [$first->id], 'images' => [$image('c.png')]])->assertSessionHasNoErrors();
        $this->assertSame(['https://res.cloudinary.com/x/two.jpg', 'https://res.cloudinary.com/x/three.jpg'], $income->fresh()->imageUrls());

        // Only pictures; and a duplicate starts without them
        $this->post(route('income.store'), [...$fields, 'images' => [UploadedFile::fake()->create('list.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('images.0');
        $this->get(route('income.create', ['from' => $income->id]))->assertOk()->assertDontSee('two.jpg');
    }

    public function test_a_new_source_is_a_tab_by_itself_and_income_has_no_category_to_fill_in(): void
    {
        $category = IncomeCategory::create(['name' => 'Old category', 'user_id' => $this->user->id]);
        $this->get(route('income.create'))->assertOk()->assertDontSee('data-if="category"', false)->assertDontSee('Old category');
        $this->post(route('income.store'), $fields = ['amount' => 500, 'source' => 'Cashback', 'date' => '2026-12-18', 'payment_method' => 'UPI'])->assertSessionHasNoErrors();
        $this->assertSame(['All 500 (1)', 'Cashback 500 (1)'], $this->tabs(['by' => 'source'])->all());

        // An edit keeps the category an old income has
        $income = Income::sole();
        $income->update(['category_id' => $category->id]);
        $this->get(route('income.edit', $income))->assertOk()->assertDontSee('data-if="category"', false);
        $this->put(route('income.update', $income), [...$fields, 'amount' => 600])->assertSessionHasNoErrors();
        $this->assertSame([$category->id, 600.0], [$income->fresh()->category_id, (float) $income->fresh()->amount]);

        // Settings shows an income category only while it is archived and leaves my income out
        IncomeCategory::create(['name' => 'Archived and empty', 'user_id' => $this->user->id, 'is_archived' => true]);
        $this->get(route('settings.index'))->assertOk()->assertDontSee('Old income categories');
        $category->update(['is_archived' => true]);
        $this->get(route('settings.index'))->assertOk()->assertSee('Old income categories')->assertSee('Unarchive');
    }

    public function test_settings_lists_the_sources_from_the_income_itself(): void
    {
        Income::create(['user_id' => $this->user->id, 'amount' => 700, 'source' => 'Pocket Money', 'date' => '2026-12-01', 'payment_method' => 'UPI']);
        Income::create(['user_id' => $this->user->id, 'amount' => 300, 'source' => 'pocket money ', 'date' => '2026-12-05', 'payment_method' => 'Cash']);
        Income::create(['user_id' => User::factory()->create()->id, 'amount' => 9000, 'source' => 'Not mine', 'date' => '2026-12-05', 'payment_method' => 'Cash']);
        $sources = fn (): Collection => $this->get(route('settings.index'))->assertOk()->viewData('incomeSources')->keyBy('key');

        $pocket = $sources()['pocket money'];
        $this->assertSame([2, 1000.0, '2026-12-05', null], [$pocket['count'], $pocket['total'], $pocket['last']->toDateString(), $pocket['option_id']]);
        $this->assertFalse($sources()->has('not mine'));

        // Added once, also when it is typed again; removed only while it is not used
        $this->post(route('options.store'), ['type' => 'income_source', 'name' => 'Cashback'])->assertSessionHas('success', 'Option added.');
        $this->post(route('options.store'), ['type' => 'income_source', 'name' => ' cashback'])->assertSessionHas('success', 'Cashback is already in the list.');
        $option = LookupOption::where('name', 'Cashback')->sole();
        $this->assertSame($option->id, $sources()['cashback']['option_id']);
        $this->delete(route('options.destroy', $option))->assertRedirect();
        $this->assertFalse($sources()->has('cashback'));
    }
}
