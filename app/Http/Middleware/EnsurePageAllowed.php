<?php

namespace App\Http\Middleware;

use App\Services\Users\PageAccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page taken away from a staff member (owner, 2026-11-28; PageAccess-
 * Service) isn't just missing from their sidebar: its addresses answer 403
 * for them too. Runs on every web request; nothing to do for a guest or a
 * user nobody has ticked.
 */
class EnsurePageAllowed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? Auth::guard('web')->user() : null;

        if ($user && app(PageAccessService::class)->blocks($user, $request->route()?->getName())) {
            abort(403, __('This page has been turned off for you. Ask a manager if you need it.'));
        }

        return $next($request);
    }
}
