<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CreditDebt;
use App\Models\EntryPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseGroup;
use App\Models\ExpenseStatement;
use App\Models\Friend;
use App\Models\FriendSplit;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\PersonalExpenseGroup;
use App\Models\User;
use App\Services\DailyRegisterService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BulkExpenseActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function types(): array
    {
        return ['normal' => ['normal'], 'personal' => ['personal']];
    }

    #[DataProvider('types')]
    public function test_change_category_with_a_new_subcategory_and_classification_then_undo(string $type): void
    {
        $snacks = $this->category($type, 'Snacks');
        $personalCategory = $this->category($type, 'Personal');
        $bills = $this->category($type, 'Bills');
        $first = $this->expense($type, ['amount' => 119, 'category_id' => $snacks->id, 'description' => 'Spotify']);
        $second = $this->expense($type, ['amount' => 89, 'category_id' => $personalCategory->id, 'description' => 'Spotify']);

        $this->preview($type, 'category', ['ids' => [$first->id, $second->id]])
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('total', 208)
            ->assertJsonCount(2, 'categories');

        $this->bulk($type, 'category', [
            'ids' => [$first->id, $second->id],
            'category_id' => $bills->id,
            'subcategory' => 'new',
            'new_subcategory' => 'Music',
            'classification' => 'unwanted',
        ])->assertOk();

        $music = $bills->children()->where('name', 'Music')->firstOrFail();
        foreach ([$first, $second] as $expense) {
            $this->assertSame($music->id, $expense->fresh()->category_id);
            $this->assertSame('Unnecessary', $expense->fresh()->classification);
        }
        $this->assertSame(119.0, (float) $first->fresh()->amount);
        $result = session('bulk_result');
        $this->assertSame('2 expenses changed', $result['message']);

        // One of them is given another category afterwards: Undo leaves it alone
        $second->fresh()->update(['category_id' => $snacks->id]);
        $this->post(route($this->route($type, 'undo'), $result['undo']))->assertRedirect()->assertSessionHas('success');

        $this->assertSame($snacks->id, $first->fresh()->category_id);
        $this->assertNotSame('Unnecessary', $first->fresh()->classification);
        $this->assertSame($snacks->id, $second->fresh()->category_id);
        $this->assertSame('Unnecessary', $second->fresh()->classification);

        // A second Undo does nothing
        $this->post(route($this->route($type, 'undo'), $result['undo']))->assertSessionHasErrors('undo');
    }

    #[DataProvider('types')]
    public function test_change_category_skips_locked_expenses_and_checks_the_choice(string $type): void
    {
        $from = $this->category($type, 'Snacks');
        $to = $this->category($type, 'Bills');
        $free = $this->expense($type, ['category_id' => $from->id]);
        $old = $this->expense($type, ['category_id' => $from->id, 'description' => 'Old one']);
        $old->forceFill(['created_at' => now()->subDays(30)])->saveQuietly();

        $this->bulk($type, 'category', ['ids' => [$free->id, $old->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id' => 'Pick a category.']);
        $this->bulk($type, 'category', ['ids' => [$free->id], 'category_id' => $to->id, 'subcategory' => 'new'])
            ->assertUnprocessable()->assertJsonValidationErrors('new_subcategory');

        $this->bulk($type, 'category', ['ids' => [$free->id, $old->id], 'category_id' => $to->id])->assertOk();

        $this->assertSame($to->id, $free->fresh()->category_id);
        $this->assertSame($from->id, $old->fresh()->category_id);
        $this->assertSame('Locked', session('bulk_result')['skipped'][0]['reason']);
    }

    #[DataProvider('types')]
    public function test_select_all_results_applies_the_same_filters_again(string $type): void
    {
        $snacks = $this->category($type, 'Snacks');
        $bills = $this->category($type, 'Bills');
        $matching = collect(range(1, 25))->map(fn (int $n) => $this->expense($type, ['amount' => 10, 'category_id' => $snacks->id, 'description' => "Spotify {$n}"]));
        $otherText = $this->expense($type, ['category_id' => $snacks->id, 'description' => 'Netflix']);
        $otherCategory = $this->expense($type, ['category_id' => $bills->id, 'description' => 'Spotify again']);

        $selection = ['select_all' => true, 'filters' => ['search' => 'spotify', 'category_id' => $snacks->id]];
        $this->preview($type, 'category', $selection)->assertOk()->assertJsonPath('count', 25)->assertJsonPath('total', 250);

        $this->bulk($type, 'category', [...$selection, 'category_id' => $bills->id, 'expected_count' => 24])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertSame($snacks->id, $matching->first()->fresh()->category_id);

        $this->bulk($type, 'category', [...$selection, 'category_id' => $bills->id, 'expected_count' => 25])->assertOk();

        $matching->each(fn ($expense) => $this->assertSame($bills->id, $expense->fresh()->category_id));
        $this->assertSame($snacks->id, $otherText->fresh()->category_id);
        $this->assertSame($bills->id, $otherCategory->fresh()->category_id);
    }

    #[DataProvider('types')]
    public function test_the_list_shows_tick_boxes_and_the_total_of_all_results(string $type): void
    {
        $category = $this->category($type, 'Snacks');
        foreach (range(1, 22) as $n) {
            $this->expense($type, ['amount' => 5, 'category_id' => $category->id]);
        }

        $this->get(route($type === 'personal' ? 'personal-expenses.index' : 'expenses.index'))
            ->assertOk()
            ->assertSee('Tick rows to change, group or delete them.')
            ->assertSee('data-bulk-row', false)
            ->assertSee('"resultCount":22', false)
            ->assertSee('"resultTotal":110', false);
    }

    #[DataProvider('types')]
    public function test_another_users_expenses_are_refused(string $type): void
    {
        $category = $this->category($type, 'Snacks');
        $mine = $this->expense($type, ['category_id' => $category->id]);
        $other = User::factory()->create();
        $theirs = $this->expense($type, ['category_id' => $category->id, 'user_id' => $other->id]);

        foreach (['category', 'delete', 'settle', 'archive', 'statement'] as $action) {
            $this->bulk($type, $action, ['ids' => [$mine->id, $theirs->id], 'category_id' => $category->id])->assertForbidden();
            $this->preview($type, $action, ['ids' => [$theirs->id]])->assertForbidden();
        }

        // Select all only ever reaches my own
        $this->preview($type, 'delete', ['select_all' => true, 'filters' => []])->assertJsonPath('count', 1);

        $group = $type === 'personal'
            ? PersonalExpenseGroup::create(['user_id' => $other->id, 'name' => 'Theirs'])
            : ExpenseGroup::create(['user_id' => $other->id, 'name' => 'Theirs']);
        $this->bulk($type, 'add_to_group', ['ids' => [$mine->id], 'group_id' => $group->id])->assertForbidden();

        $log = AuditLog::logChange($type === 'personal' ? 'personal_expense_bulk' : 'expense_bulk', 1, 'bulk_category', [], [], null, $other->id);
        $this->post(route($this->route($type, 'undo'), $log))->assertForbidden();

        $this->assertNull($theirs->fresh()->deleted_at);
        $this->assertFalse((bool) $theirs->fresh()->is_closed);
    }

    public function test_category_change_leaves_the_register_friend_balances_and_statements_as_they_were(): void
    {
        $snacks = $this->category('normal', 'Snacks');
        $bills = $this->category('normal', 'Bills');
        $expense = $this->expense('normal', ['amount' => 100, 'category_id' => $snacks->id, 'payment_method' => 'UPI']);
        // A statement from before items were saved with it: listed by category
        $legacy = ExpenseStatement::create([
            'user_id' => $this->user->id, 'title' => 'Old', 'type' => 'normal', 'period_type' => 'all',
            'category_ids' => [$snacks->id], 'total_amount' => 100,
        ]);
        $register = fn (): array => $this->registerMoney();
        $before = $register();

        $this->bulk('normal', 'category', ['ids' => [$expense->id], 'category_id' => $bills->id])->assertOk();

        $this->assertEquals($before, $register());
        $this->assertSame([$expense->id], array_map('intval', $legacy->fresh()->custom_expense_ids));
        $this->assertSame(100.0, (float) $legacy->fresh()->total_amount);
    }

    #[DataProvider('types')]
    public function test_delete_asks_about_a_whole_group_and_can_only_ungroup_it(string $type): void
    {
        [$group, $first, $second] = $this->group($type, 2);
        $single = $this->expense($type);
        $ids = [$first->id, $second->id, $single->id];

        $this->preview($type, 'delete', ['ids' => $ids])
            ->assertJsonPath('whole_groups.groups', 1)
            ->assertJsonPath('whole_groups.expenses', 2);
        $this->bulk($type, 'delete', ['ids' => $ids])->assertUnprocessable()->assertJsonValidationErrors('group_mode');

        $this->bulk($type, 'delete', ['ids' => $ids, 'group_mode' => 'ungroup'])->assertOk();

        $this->assertNull($group->fresh());
        $this->assertNull($first->fresh()->deleted_at);
        $this->assertNull($second->fresh()->deleted_at);
        $this->assertSoftDeleted($single);
    }

    #[DataProvider('types')]
    public function test_delete_all_of_a_group_and_restore_from_archived(string $type): void
    {
        [$group, $first, $second] = $this->group($type, 2);

        $this->bulk($type, 'delete', ['ids' => [$first->id, $second->id], 'group_mode' => 'delete'])->assertOk();

        $this->assertSoftDeleted($first);
        $this->assertSoftDeleted($second);
        $this->assertNull($group->fresh());

        $index = route($type === 'personal' ? 'personal-expenses.index' : 'expenses.index', ['status' => 'archived']);
        $this->get($index)->assertOk()->assertSee('Deleted')->assertSee('value="'.$first->id.'"', false)->assertSee('value="'.$second->id.'"', false);

        $this->bulk($type, 'restore', ['status' => 'archived', 'ids' => [$first->id]])->assertOk();
        $this->assertNull($first->fresh()->deleted_at);

        // Delete permanently from Archived removes it for good
        $this->bulk($type, 'delete', ['status' => 'archived', 'ids' => [$second->id]])->assertOk();
        $this->assertNull($second::withTrashed()->find($second->id));
    }

    #[DataProvider('types')]
    public function test_a_partly_ticked_group_is_dissolved_when_one_is_left(string $type): void
    {
        [$group, $first, $second, $third] = $this->group($type, 3);

        $this->preview($type, 'delete', ['ids' => [$first->id]])->assertJsonPath('whole_groups.groups', 0);
        $this->bulk($type, 'delete', ['ids' => [$first->id]])->assertOk();
        $this->assertNotNull($group->fresh());

        $this->bulk($type, 'delete', ['ids' => [$second->id]])->assertOk();
        $this->assertNull($group->fresh());
        $column = $type === 'personal' ? 'personal_expense_group_id' : 'expense_group_id';
        $this->assertNull($third->fresh()->{$column});
    }

    #[DataProvider('types')]
    public function test_delete_skips_what_a_single_delete_would_not_remove_and_says_why(string $type): void
    {
        $plain = $this->expense($type, ['description' => 'Plain']);
        $locked = $this->expense($type, ['description' => 'Locked one']);
        $locked->forceFill(['created_at' => now()->subDays(30)])->saveQuietly();
        $friend = Friend::create(['user_id' => $this->user->id, 'name' => 'Ravi']);
        $credit = CreditDebt::create(['user_id' => $this->user->id, 'friend_id' => $friend->id, 'type' => 'credit', 'amount' => 50, 'paid_amount' => 0, 'date' => now()->toDateString()]);
        $linked = $this->expense($type, ['description' => 'Linked', 'credit_debt_id' => $credit->id]);
        $ids = [$plain->id, $locked->id, $linked->id];
        $expected = ['Locked one' => 'Locked', 'Linked' => 'Linked to a credit or debt: delete it by itself'];

        if ($type === 'normal') {
            $parent = $this->expense($type, ['description' => 'Parent']);
            $this->expense($type, ['description' => 'Child', 'parent_id' => $parent->id]);
            $shared = $this->expense($type, ['description' => 'Shared']);
            $split = FriendSplit::create(['user_id' => $this->user->id, 'friend_id' => $friend->id, 'expense_id' => $shared->id, 'description' => 'Shared', 'date' => now()->toDateString(), 'total_amount' => 100, 'my_share' => 50, 'friend_share' => 50, 'paid_by_me_amount' => 100, 'paid_by_friend_amount' => 0]);
            EntryPayment::create(['user_id' => $this->user->id, 'friend_split_id' => $split->id, 'direction' => EntryPayment::FRIEND_PAID, 'amount' => 20, 'paid_on' => now()->toDateString(), 'payment_method' => 'UPI']);
            array_push($ids, $parent->id, $shared->id);
            $expected += ['Parent' => 'Has sub-items or food entries', 'Shared' => 'Has split payments from Ravi'];
        }

        $this->preview($type, 'delete', ['ids' => $ids])->assertJsonPath('eligible_count', 1)->assertJsonCount(count($expected), 'skipped');
        $this->bulk($type, 'delete', ['ids' => $ids])->assertOk();

        $this->assertSoftDeleted($plain);
        foreach ($expected as $description => $reason) {
            $line = collect(session('bulk_result')['skipped'])->first(fn (array $line): bool => str_starts_with($line['label'], $description.' ·'));
            $this->assertSame($reason, $line['reason'] ?? null, $description);
        }
        $this->assertNull($locked->fresh()->deleted_at);
        $this->assertNull($linked->fresh()->deleted_at);
    }

    #[DataProvider('types')]
    public function test_more_menu_group_add_settle_reopen_archive_and_classification(string $type): void
    {
        $column = $type === 'personal' ? 'personal_expense_group_id' : 'expense_group_id';
        $first = $this->expense($type, ['description' => 'Tea']);
        $second = $this->expense($type);
        $third = $this->expense($type);

        $this->bulk($type, 'group', ['ids' => [$first->id]])->assertUnprocessable();
        $this->bulk($type, 'group', ['ids' => [$first->id, $second->id], 'name' => 'Trip'])->assertOk();
        $groupId = $first->fresh()->{$column};
        $this->assertNotNull($groupId);

        $this->bulk($type, 'add_to_group', ['ids' => [$second->id, $third->id], 'group_id' => $groupId])->assertOk();
        $this->assertSame($groupId, $third->fresh()->{$column});
        $this->assertSame('Already in a group', session('bulk_result')['skipped'][0]['reason']);

        $this->bulk($type, 'settle', ['ids' => [$first->id, $second->id]])->assertOk();
        $this->assertTrue($first->fresh()->is_closed);
        $this->bulk($type, 'settle', ['ids' => [$first->id, $third->id]])->assertOk();
        $this->assertSame('Already settled', session('bulk_result')['skipped'][0]['reason']);
        $this->bulk($type, 'reopen', ['ids' => [$first->id]])->assertOk();
        $this->assertFalse($first->fresh()->is_closed);

        $this->bulk($type, 'classification', ['ids' => [$first->id, $third->id], 'classification' => 'emergency'])->assertOk();
        $this->assertSame('Emergency', $third->fresh()->classification);

        $this->bulk($type, 'archive', ['ids' => [$first->id]])->assertOk();
        $this->assertTrue((bool) $first->fresh()->is_archived);
        $this->bulk($type, 'restore', ['status' => 'archived', 'ids' => [$first->id]])->assertOk();
        $this->assertFalse((bool) $first->fresh()->is_archived);

        $module = $type === 'personal' ? 'personal_expense_bulk' : 'expense_bulk';
        foreach (['group', 'add_to_group', 'settle', 'reopen', 'classification', 'archive', 'restore'] as $action) {
            $this->assertTrue(AuditLog::query()->where('module', $module)->where('action', 'bulk_'.$action)->exists(), $action);
        }
    }

    #[DataProvider('types')]
    public function test_create_a_statement_from_the_ticked_expenses(string $type): void
    {
        $first = $this->expense($type, ['amount' => 40]);
        $second = $this->expense($type, ['amount' => 60]);
        $voluntary = $this->expense($type, ['amount' => 500, 'is_voluntary' => true]);

        $this->bulk($type, 'statement', ['ids' => [$first->id, $second->id, $voluntary->id], 'title' => 'Picked'])
            ->assertOk()
            ->assertJsonPath('redirect', route('statements.show', ExpenseStatement::query()->firstOrFail()));

        $statement = ExpenseStatement::query()->firstOrFail();
        $this->assertSame($type, $statement->type);
        $this->assertSame('Picked', $statement->title);
        $this->assertSame([$first->id, $second->id], $statement->custom_expense_ids);
        $this->assertSame(100.0, (float) $statement->total_amount);
        $this->get(route('statements.show', $statement))->assertOk();
    }

    public function test_personal_only_actions_done_by_and_record_as_normal(): void
    {
        $first = $this->expense('personal', ['done_by' => 'Me']);
        $second = $this->expense('personal', ['done_by' => 'Me', 'done_to' => 'Amma']);

        $this->bulk('personal', 'done', ['ids' => [$first->id]])->assertUnprocessable()->assertJsonValidationErrors('done_by');
        $this->bulk('personal', 'done', ['ids' => [$first->id, $second->id], 'done_by' => 'Appa', 'done_to' => '__none__'])->assertOk();
        $this->assertSame('Appa', $second->fresh()->done_by);
        $this->assertNull($second->fresh()->done_to);

        $this->bulk('personal', 'record_normal', ['ids' => [$first->id]])->assertOk();
        $this->bulk('personal', 'record_normal', ['ids' => [$first->id, $second->id]])->assertOk();
        $this->assertSame(2, Expense::query()->count());
        $this->assertSame('Already recorded as a normal expense', session('bulk_result')['skipped'][0]['reason']);

        // These two are not offered on the normal list
        $normal = $this->expense('normal');
        $this->bulk('normal', 'done', ['ids' => [$normal->id], 'done_by' => 'Appa'])->assertUnprocessable();
    }

    public function test_the_copy_takes_my_own_category_with_the_same_names_and_follows_merges(): void
    {
        $entertainment = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Entertainment']);
        $spotify = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Spotify', 'parent_id' => $entertainment->id]);
        $personalMain = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'entertainment']);
        $personalSub = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Spotify', 'parent_id' => $personalMain->id]);
        $count = ExpenseCategory::count();

        $personal = $this->expense('personal', ['category_id' => $personalSub->id]);
        $this->assertSame($spotify->id, $personal->syncLinkedNormalExpense()->category_id);
        $this->assertSame($count, ExpenseCategory::count(), 'no extra category is made');

        // Merged away: the copy goes to what took its place
        $music = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Music', 'parent_id' => $entertainment->id]);
        $spotify->update(['is_archived' => true, 'merged_into_id' => $music->id]);
        $second = $this->expense('personal', ['category_id' => $personalSub->id]);
        $this->assertSame($music->id, $second->syncLinkedNormalExpense()->category_id);
    }

    public function test_the_copy_category_is_created_under_the_same_main_only_when_missing(): void
    {
        $food = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Food']);
        $personalMain = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Food']);
        $personalSub = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Juice', 'parent_id' => $personalMain->id]);

        $copy = $this->expense('personal', ['category_id' => $personalSub->id])->syncLinkedNormalExpense();

        $this->assertSame('Juice', $copy->category->name);
        $this->assertSame($food->id, $copy->category->parent_id);
        $this->assertSame(1, ExpenseCategory::query()->where('name', 'Food')->count());
    }

    public function test_editing_the_personal_expense_leaves_the_copys_category_unless_the_personal_one_changes(): void
    {
        $gifts = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Gifts']);
        $travel = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Travel']);
        $mine = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Something else']);
        $personal = $this->expense('personal', ['category_id' => $gifts->id, 'amount' => 70]);
        $copy = $personal->syncLinkedNormalExpense();
        $copy->update(['category_id' => $mine->id]);
        $edit = fn (array $fields) => $this->put(route('personal-expenses.update', $personal), [
            'category_id' => $gifts->id, 'amount' => 75, 'date' => now()->toDateString(), 'payment_method' => 'UPI', 'record_as_normal_expense' => 1, ...$fields,
        ])->assertSessionHasNoErrors();

        $edit([]);
        $this->assertSame($mine->id, $copy->fresh()->category_id);
        $this->assertSame(75.0, (float) $copy->fresh()->amount);

        $edit(['category_id' => $travel->id]);
        $this->assertSame('Travel', $copy->fresh()->category->name);
    }

    public function test_ticked_copies_in_normal_change_the_personal_category_too_and_undo_both(): void
    {
        $oldPersonal = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Personal']);
        $newPersonal = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Spotify']);
        $spotify = ExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Spotify']);
        $personal = $this->expense('personal', ['category_id' => $oldPersonal->id]);
        $copy = $personal->syncLinkedNormalExpense();
        $oldCopyCategory = $copy->category_id;

        $this->preview('normal', 'category', ['ids' => [$copy->id]])->assertJsonPath('copies', 1);
        $this->bulk('normal', 'category', ['ids' => [$copy->id], 'category_id' => $spotify->id, 'personal_category_id' => $newPersonal->id])->assertOk();

        $this->assertSame($spotify->id, $copy->fresh()->category_id);
        $this->assertSame($newPersonal->id, $personal->fresh()->category_id);
        $this->assertSame('1 expense changed', session('bulk_result')['message']);

        $this->post(route('expenses.bulk.undo', session('bulk_result')['undo']));
        $this->assertSame($oldCopyCategory, $copy->fresh()->category_id);
        $this->assertSame($oldPersonal->id, $personal->fresh()->category_id);
    }

    public function test_bulk_change_in_personal_updates_the_copy_without_touching_amounts(): void
    {
        $from = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Gifts']);
        $to = PersonalExpenseCategory::create(['user_id' => $this->user->id, 'name' => 'Travel']);
        $personal = $this->expense('personal', ['category_id' => $from->id, 'amount' => 55]);
        $copy = $personal->syncLinkedNormalExpense();
        $register = fn (): array => $this->registerMoney();
        $before = $register();

        $this->bulk('personal', 'category', ['ids' => [$personal->id], 'category_id' => $to->id])->assertOk();

        $this->assertSame('Travel', $copy->fresh()->category->name);
        $this->assertSame(55.0, (float) $copy->fresh()->amount);
        $this->assertEquals($before, $register());
    }

    public function test_a_deleted_personal_expense_and_its_copy_are_restored_together(): void
    {
        $personal = $this->expense('personal');
        $copy = $personal->syncLinkedNormalExpense();

        // The single delete behaves like a normal one: Archived first, then for good
        $this->delete(route('personal-expenses.destroy', $personal))->assertRedirect(route('personal-expenses.index'));
        $this->assertSoftDeleted($personal);
        $this->assertSoftDeleted($copy);

        $this->post(route('personal-expenses.restore', $personal->id))->assertRedirect();
        $this->assertNull($personal->fresh()->deleted_at);
        $this->assertNull($copy->fresh()->deleted_at);

        $this->bulk('personal', 'delete', ['ids' => [$personal->id]])->assertOk();
        $this->delete(route('personal-expenses.destroy', $personal->id))->assertRedirect();
        $this->assertNull(PersonalExpense::withTrashed()->find($personal->id));
        $this->assertNull(Expense::withTrashed()->find($copy->id));
    }

    /**
     * Today's Daily Cash Register without the category label each line shows.
     *
     * @return array<mixed>
     */
    private function registerMoney(): array
    {
        $strip = function (mixed $value) use (&$strip): mixed {
            if (! is_iterable($value)) {
                return $value;
            }

            return collect($value)->except('category')->map($strip)->all();
        };

        return $strip(app(DailyRegisterService::class)->getRegisterForDate($this->user, now()));
    }

    private function route(string $type, string $name): string
    {
        return ($type === 'personal' ? 'personal-expenses' : 'expenses').'.bulk.'.$name;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function preview(string $type, string $action, array $payload): TestResponse
    {
        return $this->postJson(route($this->route($type, 'preview')), ['action' => $action, ...$payload]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function bulk(string $type, string $action, array $payload): TestResponse
    {
        return $this->postJson(route($this->route($type, 'apply')), ['action' => $action, ...$payload]);
    }

    private function category(string $type, string $name): ExpenseCategory|PersonalExpenseCategory
    {
        $model = $type === 'personal' ? PersonalExpenseCategory::class : ExpenseCategory::class;

        return $model::create(['user_id' => $this->user->id, 'name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function expense(string $type, array $attributes = []): Expense|PersonalExpense
    {
        $model = $type === 'personal' ? PersonalExpense::class : Expense::class;

        return $model::create([
            'user_id' => $this->user->id,
            'amount' => 100,
            'date' => now()->toDateString(),
            'payment_method' => 'UPI',
            'classification' => 'necessary',
            'description' => 'Item',
            'gst_amount' => 0,
            'is_voluntary' => false,
            ...$attributes,
        ]);
    }

    /**
     * @return array{0: Model, 1: Expense|PersonalExpense, 2: Expense|PersonalExpense, 3?: Expense|PersonalExpense}
     */
    private function group(string $type, int $size): array
    {
        $group = $type === 'personal'
            ? PersonalExpenseGroup::create(['user_id' => $this->user->id, 'name' => 'Group'])
            : ExpenseGroup::create(['user_id' => $this->user->id, 'name' => 'Group']);
        $column = $type === 'personal' ? 'personal_expense_group_id' : 'expense_group_id';
        $expenses = array_map(fn () => $this->expense($type, [$column => $group->id]), range(1, $size));

        return [$group, ...$expenses];
    }
}
