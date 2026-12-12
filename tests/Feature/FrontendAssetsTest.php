<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Pages render fine on the server even when the browser gets no CSS or JS, so page tests
 * alone cannot see a broken asset setup. These checks look at what the browser will be sent.
 */
class FrontendAssetsTest extends TestCase
{
    /** @var list<string> */
    private const ENTRIES = ['resources/css/app.css', 'resources/js/app.js'];

    /**
     * A Vite dev server that crashed or was killed leaves public/hot behind. Laravel then sends
     * every page's CSS and JS from that dead address and the app shows up unstyled.
     */
    public function test_hot_file_only_exists_while_its_dev_server_is_running(): void
    {
        $hotFile = public_path('hot');

        if (! is_file($hotFile)) {
            $this->assertFileDoesNotExist($hotFile);

            return;
        }

        $devServer = trim((string) file_get_contents($hotFile));
        $parts = parse_url($devServer);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = $parts['port'] ?? 5173;

        $connection = @stream_socket_client("tcp://{$host}:{$port}", $errorCode, $errorMessage, 1);
        if (is_resource($connection)) {
            fclose($connection);
        }

        $this->assertIsResource($connection, "public/hot points to {$devServer} but no Vite dev server is running there, so pages load without CSS/JS. Run `npm run dev`, or delete public/hot to use the build.");
    }

    public function test_build_manifest_lists_every_entry_and_its_files_exist(): void
    {
        if (is_file(public_path('hot'))) {
            $this->markTestSkipped('The Vite dev server serves the assets while public/hot exists.');
        }

        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'No build found. Run `npm run build`.');

        /** @var array<string, array{file: string}> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        foreach (self::ENTRIES as $entry) {
            $this->assertArrayHasKey($entry, $manifest, "{$entry} is missing from the build. Run `npm run build`.");
            $this->assertFileExists(public_path('build/'.$manifest[$entry]['file']), "The built file for {$entry} is missing. Run `npm run build`.");
        }
    }

    public function test_login_page_links_a_stylesheet_the_browser_can_load(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<link[^>]+rel="stylesheet"[^>]+href="([^"]+)"/', $html, 'The login page has no stylesheet.');
        preg_match('/<link[^>]+rel="stylesheet"[^>]+href="([^"]+)"/', $html, $match);
        $href = $match[1];

        if (is_file(public_path('hot'))) {
            $this->assertStringStartsWith(trim((string) file_get_contents(public_path('hot'))), $href);

            return;
        }

        $this->assertFileExists(public_path(ltrim((string) parse_url($href, PHP_URL_PATH), '/')), "The login page links {$href}, which is not in public/. Run `npm run build`.");
    }
}
