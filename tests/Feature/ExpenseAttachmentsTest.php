<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Expense;
use App\Models\PersonalExpense;
use App\Models\PersonalExpenseCategory;
use App\Models\User;
use App\Services\CloudinaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ExpenseAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_keeps_several_photos_after_the_older_receipt(): void
    {
        $user = User::factory()->create();
        $uploadedPaths = ['receipts/main.jpg', 'receipts/extra-1.jpg', 'receipts/extra-2.jpg'];
        $this->mock(CloudinaryService::class)
            ->shouldReceive('upload')
            ->times(3)
            ->andReturnUsing(function () use (&$uploadedPaths): string {
                return array_shift($uploadedPaths);
            });

        $this->actingAs($user)->post(route('expenses.store'), [
            'category_id' => $this->anyExpenseCategoryId(),
            'amount' => 250,
            'date' => '2026-12-06',
            'description' => 'Groceries',
            'payment_method' => 'Cash',
            'receipt_image' => UploadedFile::fake()->image('main.jpg'),
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertSessionHasNoErrors();

        $expense = Expense::query()->where('description', 'Groceries')->firstOrFail();
        $this->assertSame('receipts/main.jpg', $expense->receipt_image);
        $this->assertCount(2, $expense->attachments);
        $this->assertSame([
            asset('storage/receipts/main.jpg'),
            asset('storage/receipts/extra-1.jpg'),
            asset('storage/receipts/extra-2.jpg'),
        ], $expense->imageUrls());

        $this->actingAs($user)->get(route('expenses.index', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('3 photos');
    }

    public function test_personal_expense_photos_can_be_added_and_removed_on_edit(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Shopping', 'color' => '#ec4899']);
        $expense = PersonalExpense::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 400,
            'date' => '2026-12-06',
            'description' => 'Shoes',
            'payment_method' => 'UPI',
        ]);
        $oldPhoto = $expense->attachments()->create(['user_id' => $user->id, 'path' => 'receipts/old.jpg']);
        $this->mock(CloudinaryService::class)->shouldReceive('upload')->once()->andReturn('receipts/new.jpg');

        $this->actingAs($user)->put(route('personal-expenses.update', $expense), [
            'category_id' => $category->id,
            'amount' => 400,
            'date' => '2026-12-06',
            'description' => 'Shoes',
            'payment_method' => 'UPI',
            'images' => [UploadedFile::fake()->image('new.jpg')],
            'remove_attachment_ids' => [$oldPhoto->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['receipts/new.jpg'], $expense->fresh()->attachments->pluck('path')->all());
    }

    public function test_receipt_buttons_open_the_gallery_on_every_expense_list(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Shopping', 'color' => '#ec4899']);
        PersonalExpense::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'amount' => 1000,
            'date' => now()->toDateString(),
            'description' => 'New scooty advance',
            'receipt_image' => 'https://res.cloudinary.com/demo/receipts/advance.jpg',
        ]);
        Expense::create([
            'user_id' => $user->id,
            'amount' => 80,
            'date' => now()->toDateString(),
            'description' => 'Bus ticket',
            'payment_method' => 'Cash',
            'receipt_image' => 'https://res.cloudinary.com/demo/receipts/bus.jpg',
        ]);

        foreach ([route('personal-expenses.index'), route('expenses.index'), route('all-expenses.index')] as $page) {
            $this->actingAs($user)->get($page)
                ->assertOk()
                ->assertSee('data-lightbox-gallery', false)
                ->assertSee('window.openImageGallery = function', false);
        }

        $this->actingAs($user)->get(route('personal-expenses.index'))->assertSee('advance.jpg', false);
        $this->actingAs($user)->get(route('expenses.index'))->assertSee('bus.jpg', false);
    }

    public function test_photos_of_another_record_cannot_be_removed(): void
    {
        $user = User::factory()->create();
        $category = PersonalExpenseCategory::create(['user_id' => $user->id, 'name' => 'Shopping', 'color' => '#ec4899']);
        $edited = PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 10, 'date' => '2026-12-06', 'description' => 'A']);
        $other = PersonalExpense::create(['user_id' => $user->id, 'category_id' => $category->id, 'amount' => 20, 'date' => '2026-12-06', 'description' => 'B']);
        $otherPhoto = $other->attachments()->create(['user_id' => $user->id, 'path' => 'receipts/b.jpg']);

        $this->actingAs($user)->put(route('personal-expenses.update', $edited), [
            'category_id' => $category->id,
            'amount' => 10,
            'date' => '2026-12-06',
            'description' => 'A',
            'remove_attachment_ids' => [$otherPhoto->id],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Attachment::query()->whereKey($otherPhoto->id)->exists());
    }
}
