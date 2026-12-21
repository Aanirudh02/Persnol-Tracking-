<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Pages render fine on the server even when the browser gets no CSS or JS, so page tests
 * alone cannot see a broken asset setup. These checks look at what the browser will be sent.
 */
class FrontendAssetsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private const ENTRIES = ['resources/css/app.css', 'resources/js/app.js'];

    public function test_build_manifest_lists_every_entry_and_its_files_exist(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'No build found. Run `npm run build`.');

        /** @var array<string, array{file: string}> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        foreach (self::ENTRIES as $entry) {
            $this->assertArrayHasKey($entry, $manifest, "{$entry} is missing from the build. Run `npm run build`.");
            $this->assertFileExists(public_path('build/'.$manifest[$entry]['file']), "The built file for {$entry} is missing. Run `npm run build`.");
        }
    }

    public function test_login_and_app_pages_link_a_stylesheet_the_browser_can_load(): void
    {
        $this->assertStylesheetLoads($this->get(route('login'))->assertOk()->getContent());

        $this->actingAs(User::factory()->create());
        $this->assertStylesheetLoads($this->get(route('search', ['q' => 'expense']))->assertOk()->getContent());
    }

    /**
     * A dev server closed without cleaning up leaves public/hot behind. Pages must then use the
     * build instead of asking the dead address for CSS and JS (the "giant icon, no styles" page).
     */
    public function test_a_hot_file_left_by_a_stopped_dev_server_is_ignored(): void
    {
        $hotFile = public_path('hot');
        $realHotFile = is_file($hotFile) ? file_get_contents($hotFile) : null;

        try {
            file_put_contents($hotFile, 'http://127.0.0.1:'.$this->closedPort());
            $this->refreshApplication();

            $this->assertFalse(Vite::isRunningHot());
            $this->assertStylesheetLoads($this->get(route('login'))->assertOk()->getContent());
        } finally {
            $realHotFile === null ? @unlink($hotFile) : file_put_contents($hotFile, $realHotFile);
        }
    }

    /**
     * Alpine.js is not loaded, so its attributes do nothing: a button that has only them is dead.
     */
    public function test_no_page_uses_alpine(): void
    {
        $uses = collect(File::allFiles(resource_path('views')))
            ->filter(fn (SplFileInfo $view): bool => preg_match('/\sx-(data|show|on|bind|model|if|for|text|cloak)\b|\s@(click|change|input|submit)(\.[a-z]+)*=/', $view->getContents()) === 1)
            ->map(fn (SplFileInfo $view): string => $view->getRelativePathname())
            ->values()->all();

        $this->assertSame([], $uses);
    }

    private function assertStylesheetLoads(string $html): void
    {
        $this->assertSame(1, preg_match('/<link[^>]+rel="stylesheet"[^>]+href="([^"]+)"/', $html, $match), 'The page has no stylesheet.');
        $href = $match[1];

        if (Vite::isRunningHot()) {
            $this->assertStringStartsWith(trim((string) file_get_contents(Vite::hotFile())), $href);

            return;
        }

        $this->assertStringContainsString('/build/assets/', $href, "The page links {$href} instead of the built CSS.");
        $this->assertFileExists(public_path(ltrim((string) parse_url($href, PHP_URL_PATH), '/')), "The page links {$href}, which is not in public/. Run `npm run build`.");
    }

    private function closedPort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        return $port;
    }
}
