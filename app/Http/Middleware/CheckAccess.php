<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only with the tick its page needs, and opens another person's records when chosen.
 */
class CheckAccess
{
    /** Session key: the person picked in "Records of" */
    public const PERSON = 'records_of';

    public function __construct(private AccessService $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $this->access->begin($actor);
        $isRead = $request->isMethodSafe();

        // What a form or script was opened for wins over the person picked since in another tab
        $fromPage = $request->input('_person') ?? $request->header('X-Person');
        $request->request->remove('_person');
        $request->query->remove('_person');
        $personId = (int) ($fromPage ?? ($isRead ? $request->session()->get(self::PERSON, $actor->id) : $actor->id));

        $route = (string) $request->route()?->getName();
        $needs = AccessService::needs($route, $isRead ? 'GET' : $request->method(), $request);
        $mayOwn = $this->access->meets($actor, $needs);

        if (! AccessService::isOwnOnly($needs) && ($personId !== $actor->id || ($isRead && ! $mayOwn)) && $this->access->meets($actor, $needs, true)) {
            $people = $this->access->people($actor);
            $owner = $people->firstWhere('id', $personId) ?? ($isRead && ! $mayOwn ? $people->first() : null);
            if ($owner !== null) {
                return $this->openFor($owner, $actor, $request, $next);
            }
        }
        // Never save for the signed-in person what was meant for someone else
        abort_if(! $isRead && $personId !== $actor->id && ! AccessService::isOwnOnly($needs), 403, 'You do not have permission to change the records of this person.');

        if (! $mayOwn) {
            $first = $route === 'dashboard' ? $this->access->firstPage($actor) : null;
            abort_if($first === null, 403, 'You do not have permission for this.');

            return redirect()->to($first);
        }

        return $next($request);
    }

    private function openFor(User $owner, User $actor, Request $request, Closure $next): Response
    {
        $this->access->open($owner);
        try {
            return $next($request);
        } finally {
            auth()->setUser($actor);
        }
    }
}
