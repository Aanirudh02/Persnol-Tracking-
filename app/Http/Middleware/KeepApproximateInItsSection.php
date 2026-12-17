<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An approximate expense is opened, changed and deleted only in the Approximation section.
 */
class KeepApproximateInItsSection
{
    public function handle(Request $request, Closure $next): Response
    {
        $expense = $request->route('expense') ?? $request->route('personalExpense') ?? $request->route('personal_expense');

        if (is_object($expense) && $expense->is_approximate) {
            abort_if((int) $expense->user_id !== (int) $request->user()->id, 403);

            return redirect()->route('approximations.index')->with('info', 'This amount is approximate. Change it here, or make it real.');
        }

        return $next($request);
    }
}
