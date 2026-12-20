<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Found in the phone check: Route::resource() had made addresses such as /petrol/create without a page behind them,
 * and they ended in an error page.
 */
class RoutesHaveAPageTest extends TestCase
{
    public function test_every_address_of_the_app_has_its_controller_method(): void
    {
        $withoutPage = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->getActionName(), 'App\\') && str_contains($route->getActionName(), '@'))
            ->reject(fn (Route $route): bool => method_exists(...explode('@', $route->getActionName())))
            ->map(fn (Route $route): string => $route->uri().' → '.$route->getActionName())
            ->values()->all();

        $this->assertSame([], $withoutPage);
    }
}
