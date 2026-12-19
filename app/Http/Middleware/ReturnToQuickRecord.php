<?php

namespace App\Http\Middleware;

use App\Services\QuickRecordService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * An entry added from a form that "+" opened (?back= in its address) goes back to the page "+" was pressed on.
 */
class ReturnToQuickRecord
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $response instanceof RedirectResponse || ! $request->routeIs('*.store', 'scooter.start') || ! in_array('success', $request->session()->get('_flash.new', []), true)) {
            return $response;
        }

        parse_str((string) parse_url((string) $request->headers->get('referer'), PHP_URL_QUERY), $opened);
        $back = QuickRecordService::safe($opened[QuickRecordService::PARAMETER] ?? null);
        if ($back === null) {
            return $response;
        }

        $target = $response->getTargetUrl();
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
        // Save & add another stays on the form, and still knows where to go back to
        $isFormAgain = Str::endsWith((string) parse_url($target, PHP_URL_PATH), '/create') || isset($query['add']);

        return $response->setTargetUrl($isFormAgain
            ? Str::before($target, '?').'?'.http_build_query([...$query, QuickRecordService::PARAMETER => $back])
            : url($back));
    }
}
