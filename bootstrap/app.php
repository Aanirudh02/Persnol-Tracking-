<?php

use App\Http\Middleware\CheckAccess;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\KeepMessagesForThePage;
use App\Http\Middleware\ResolveOtherChoices;
use App\Http\Middleware\ReturnToQuickRecord;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            KeepMessagesForThePage::class,
            ResolveOtherChoices::class,
            ReturnToQuickRecord::class,
        ]);

        // Before the records in the address are looked up, so a page without a tick is refused first
        $middleware->appendToPriorityList(AuthenticatesRequests::class, CheckAccess::class);

        $middleware->alias([
            'role' => CheckRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($exception instanceof HttpExceptionInterface || ! $request->routeIs('friends.index') || $request->expectsJson()) {
                return null;
            }

            $reference = (string) Str::uuid();

            Log::error('Friends page request failed', [
                'reference' => $reference,
                'route' => $request->route()?->getName(),
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'user_id' => $request->user()?->id,
                'database_connection' => config('database.default'),
                'exception' => $exception,
            ]);

            return response()->view('errors.friends', compact('reference'), 500);
        });
    })->create();
