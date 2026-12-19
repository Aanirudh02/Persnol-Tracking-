<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spending_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('book', 10); // normal, personal
            $table->unsignedBigInteger('category_id')->default(0); // of that book, 0 is all expenses
            $table->string('period', 5); // month, week, day
            $table->boolean('is_single'); // only the one that starts on starts_on, else every one from then
            $table->date('starts_on');
            $table->decimal('amount', 12, 2)->nullable(); // empty is no limit
            $table->timestamps();

            $table->unique(['user_id', 'book', 'category_id', 'period', 'is_single', 'starts_on'], 'spending_limits_one_each');
        });

        $this->copySavedLimits();
    }

    public function down(): void
    {
        Schema::dropIfExists('spending_limits');
    }

    /**
     * Limits were in user_settings without a date, so they count from the running day, week and month.
     * The old settings stay as they are.
     */
    private function copySavedLimits(): void
    {
        $today = CarbonImmutable::now('Asia/Kolkata');
        $starts = ['month' => $today->startOfMonth()->toDateString(), 'week' => $today->startOfWeek()->toDateString(), 'day' => $today->toDateString()];
        $add = function (int $userId, string $book, int $categoryId, string $period, mixed $amount) use ($starts): void {
            if (isset($starts[$period]) && (float) $amount > 0) {
                DB::table('spending_limits')->insert([
                    'user_id' => $userId, 'book' => $book, 'category_id' => $categoryId, 'period' => $period, 'is_single' => false,
                    'starts_on' => $starts[$period], 'amount' => round((float) $amount, 2), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        };

        foreach (DB::table('user_settings')->whereIn('key', ['normal_limits', 'personal_limits', 'category_limits'])->orderBy('id')->get() as $setting) {
            $saved = (array) json_decode((string) $setting->value, true);
            if ($setting->key !== 'category_limits') {
                foreach ($saved as $period => $amount) {
                    $add($setting->user_id, $setting->key === 'normal_limits' ? 'normal' : 'personal', 0, (string) $period, $amount);
                }

                continue;
            }
            foreach (['normal', 'personal'] as $book) {
                foreach ((array) ($saved[$book] ?? []) as $categoryId => $amount) {
                    $add($setting->user_id, $book, (int) $categoryId, 'month', $amount);
                }
            }
        }
    }
};
