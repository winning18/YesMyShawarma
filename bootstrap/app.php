<?php

use App\Http\Middleware\EnsureAccountNotSuspended;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePageAllowed;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsurePharmacy;
use App\Http\Middleware\EnsureRestaurant;
use App\Http\Middleware\EnsureRetail;
use App\Http\Middleware\MarkRiderSeen;
use App\Http\Middleware\PreviewWebsiteTheme;
use App\Http\Middleware\RedirectStaffToUnacceptedWebOrders;
use App\Http\Middleware\ResolveCurrentBranch;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ShowPricesFor;
use App\Http\Middleware\TrackVisitorSession;
use App\Http\Middleware\WebsiteDomain;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Sentry\Laravel\Integration as SentryIntegration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        // A suspended account (Express POS Admin, `artisan down`) still takes
        // Paystack's confirmations, so a payment already made is never lost.
        $middleware->preventRequestsDuringMaintenance(except: ['api/webhooks/paystack']);
        // After StartSession (web group), so every guard's session user is readable.
        $middleware->web(prepend: [WebsiteDomain::class], append: [EnsureAccountNotSuspended::class, EnsurePageAllowed::class, PreviewWebsiteTheme::class]);

        $middleware->alias([
            'branch' => ResolveCurrentBranch::class,
            'track.visit' => TrackVisitorSession::class,
            'prices' => ShowPricesFor::class,
            'password.change_required' => EnsurePasswordIsChanged::class,
            'staff.web_orders_check' => RedirectStaffToUnacceptedWebOrders::class,
            'module' => EnsureModuleEnabled::class,
            'restaurant' => EnsureRestaurant::class,
            'retail' => EnsureRetail::class,
            'pharmacy' => EnsurePharmacy::class,
            'rider.seen' => MarkRiderSeen::class,
        ]);

        // Laravel's default "guest" redirect target is a hardcoded
        // route('dashboard') regardless of which guard matched — that
        // would send an already-logged-in customer hitting /login into the
        // staff-only dashboard, or an already-logged-in rider bouncing off
        // /rider/login into the staff dashboard instead of their own. Send
        // each guard's already-authenticated visitor somewhere that
        // actually makes sense for them.
        $middleware->redirectUsersTo(function (Request $request) {
            if (Auth::guard('customer')->check()) {
                return route('home');
            }

            return $request->is('rider*') ? route('rider.dashboard') : route('dashboard');
        });

        // The other direction: a logged-out customer opening My account
        // belongs on the customer login, not the staff one.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('account*') ? route('customer.login') : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The default skeleton's callback only checked the URL prefix, which
        // replaces (not adds to) Laravel's normal expectsJson() detection —
        // that silently broke JSON error responses on the dashboard's own
        // JSON endpoints, which live under routes/web.php, not /api/*.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Reports every exception Laravel would otherwise only write to
        // storage/logs/laravel.log — no-op until SENTRY_LARAVEL_DSN is set
        // (config/sentry.php), so this is safe to leave in across every
        // environment including local dev with no DSN configured.
        SentryIntegration::handles($exceptions);
    })->create();
