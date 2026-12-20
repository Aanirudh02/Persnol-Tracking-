<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Saved" and the errors of a form wait in the session for the next page. A lookup in the background (fetch) that
 * comes in between must not use them up, or the page shows nothing.
 */
class KeepMessagesForThePage
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $mode = $request->header('Sec-Fetch-Mode');
        $isInBackground = $request->expectsJson() || ($mode !== null && $mode !== 'navigate');
        if ($isInBackground && $request->isMethod('GET') && $request->hasSession()) {
            $request->session()->reflash();
        }

        return $next($request);
    }
}
