<?php

namespace App\Http\Middleware;

use App\Services\Settings\BusinessType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `pharmacy` on a route: a pharmacy's part only (NHIS and insurance, R6). Anyone else gets 404. */
class EnsurePharmacy
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(BusinessType::class)->current() === BusinessType::PHARMACY, 404);

        return $next($request);
    }
}
