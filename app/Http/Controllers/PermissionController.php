<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CheckAccess;
use App\Services\AccessService;
use App\Services\PermissionTableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * The Permissions page (Admin), and picking whose records are open.
 */
class PermissionController extends Controller
{
    public function index(PermissionTableService $table): View
    {
        return view('settings.permissions', ['state' => $table->state()]);
    }

    public function save(Request $request, PermissionTableService $table): RedirectResponse
    {
        $table->save((array) json_decode((string) $request->input('state'), true));

        return back()->with('success', 'Permissions are saved.');
    }

    /**
     * Opens the first page of where the person was, with the records of the one picked.
     */
    public function person(Request $request, AccessService $access, int $person): RedirectResponse
    {
        $user = $request->user();
        if ($person === $user->id) {
            $request->session()->forget(CheckAccess::PERSON);
        } else {
            abort_unless($access->people($user)->contains('id', $person), 403, 'You cannot open the records of this person.');
            $request->session()->put(CheckAccess::PERSON, $person);
        }
        $page = (string) $request->query('page');

        return redirect()->route(Route::has($page) && ! str_contains(Route::getRoutes()->getByName($page)->uri(), '{') ? $page : 'dashboard');
    }
}
