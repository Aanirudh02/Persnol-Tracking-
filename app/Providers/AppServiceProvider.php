<?php

namespace App\Providers;

use App\Models\ActivityCategory;
use App\Models\ExpenseCategory;
use App\Models\IncomeCategory;
use App\Services\AccessService;
use App\Services\DailyPromptService;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\OsmMapProvider;
use App\Services\OptionsService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AccessService::class);
        $this->app->bind(MapProviderInterface::class, OsmMapProvider::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('vendor.pagination.custom');

        $this->ignoreStaleViteHotFile();

        if ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Every form also carries whose records it was opened for
        Blade::directive('csrf', fn (): string => '<?php echo csrf_field().app(\\App\\Services\\AccessService::class)->formField(); ?>');

        View::composer(['components.app-layout', 'components.quick-add-modal'], function ($view): void {
            $prompts = [];
            $quickAddOptions = [
                'expenseCategories' => collect(),
                'incomeCategories' => collect(),
                'activityCategories' => collect(),
                'paymentMethods' => [],
                'incomeSources' => [],
            ];

            if (auth()->check()) {
                // Reminders are for the person themselves, not for who looks at their records
                $prompts = app(AccessService::class)->owner() === null ? app(DailyPromptService::class)->getActivePrompts(auth()->id()) : [];
                $options = app(OptionsService::class);
                $quickAddOptions = [
                    'expenseCategories' => ExpenseCategory::query()->whereNull('merged_into_id')->orderBy('name')->get(),
                    'incomeCategories' => IncomeCategory::query()->orderBy('name')->get(),
                    'activityCategories' => ActivityCategory::query()->orderBy('name')->get(),
                    'paymentMethods' => $options->names('payment_method'),
                    'incomeSources' => $options->names('income_source'),
                ];
            }

            $view->with([
                'globalPrompts' => $prompts,
                'quickAddOptions' => $quickAddOptions,
            ]);
        });
    }

    /**
     * A Vite dev server that was closed without cleaning up leaves public/hot behind, and every
     * page then asks that dead address for its CSS and JS and shows up unstyled. When nothing is
     * listening there, use the built assets in public/build instead. A running dev server is
     * used as usual.
     */
    private function ignoreStaleViteHotFile(): void
    {
        $hotFile = public_path('hot');

        if ($this->app->environment('production') || ! is_file($hotFile) || ! is_file(public_path('build/manifest.json'))) {
            return;
        }

        $devServer = parse_url(trim((string) file_get_contents($hotFile)));
        $host = $devServer['host'] ?? '127.0.0.1';
        $port = $devServer['port'] ?? 5173;

        $connection = @stream_socket_client("tcp://{$host}:{$port}", $errorCode, $errorMessage, 0.2);

        if (is_resource($connection)) {
            fclose($connection);

            return;
        }

        Vite::useHotFile(storage_path('framework/vite.hot.ignored'));
    }
}
