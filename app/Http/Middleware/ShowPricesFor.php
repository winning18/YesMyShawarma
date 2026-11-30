<?php

namespace App\Http\Middleware;

use App\Services\Branches\BranchContext;
use App\Services\Customers\CustomerBranchSelection;
use App\Services\Menu\BranchPriceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Which branch's prices a page shows (owner, 2026-11-30, GAP 16):
 * `prices:online` on the customer website (the customer's chosen branch, at
 * online prices), `prices:till` at the POS (the staff member's branch, at
 * shop prices). Nothing is saved; BranchPriceService only changes what's shown.
 */
class ShowPricesFor
{
    public function handle(Request $request, Closure $next, string $channel = 'online'): Response
    {
        $branch = $channel === 'till'
            ? app(BranchContext::class)->branch()
            : app(CustomerBranchSelection::class)->current();
        app(BranchPriceService::class)->useFor($branch, $channel !== 'till');

        return $next($request);
    }
}
