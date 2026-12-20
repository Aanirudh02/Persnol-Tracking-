<?php

namespace App\Providers;

use App\Services\AccessService;
use App\Services\DailyPromptService;
use App\Services\Maps\MapProviderInterface;
use App\Services\Maps\OsmMapProvider;
use App\Services\QuickRecordService;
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
        // The scripts change the page (lists, tabs, hidden links), so it is shown after they ran, not before
        Vite::useScriptTagAttributes(['blocking' => 'render']);

        if ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Every form also carries whose records it was opened for
        Blade::directive('csrf', fn (): string => '<?php echo csrf_field().app(\\App\\Services\\AccessService::class)->formField(); ?>');

        View::composer('components.app-layout', function ($view): void {
            // Reminders are for the person themselves, not for who looks at their records
            $isOwn = auth()->check() && app(AccessService::class)->owner() === null;
            $view->with('globalPrompts', $isOwn ? app(DailyPromptService::class)->getActivePrompts(auth()->id()) : []);
        });
        View::composer('components.quick-add-modal', fn ($view) => $view->with('shortcuts', app(QuickRecordService::class)->items()));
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
