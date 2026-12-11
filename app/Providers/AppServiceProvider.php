<?php

namespace App\Providers;

use App\Contracts\Notifier;
use App\Contracts\PushNotifier;
use App\Models\Branch;
use App\Models\MenuItem;
use App\Models\ProductPack;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Cart\CartService;
use App\Services\Content\SitePageService;
use App\Services\Content\WebsiteThemeService;
use App\Services\Delivery\DeliveryFeeCalculator;
use App\Services\Freebies\FreebieService;
use App\Services\MarketLists\MarketListService;
use App\Services\Menu\BranchPriceService;
use App\Services\Modules\ModuleService;
use App\Services\Notifications\ArkeselNotifier;
use App\Services\Notifications\LogNotifier;
use App\Services\Notifications\LogPushNotifier;
use App\Services\Notifications\WebPushNotifier;
use App\Services\Payments\PaystackClient;
use App\Services\Settings\BusinessProfile;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use App\Services\Shifts\CounterService;
use App\Services\Shifts\ShiftService;
use App\Services\Users\AppearanceService;
use App\Services\Users\PageAccessService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request (or queued job): its switches are read once and
        // reused by every check on the page.
        $this->app->scoped(ModuleService::class);
        // Branch prices (2026-11-30): which branch and channel this request shows prices for.
        $this->app->scoped(BranchPriceService::class);
        // Restaurant, pharmacy or shop (R1, 2026-11-25), read once per request.
        $this->app->scoped(BusinessType::class);
        // Which counter this device is, read once per request.
        $this->app->scoped(CounterService::class);
        // Each person's page ticks (2026-11-28), read once per request: every permission check asks.
        $this->app->scoped(PageAccessService::class);
        // Facebook Pixel (2026-12-11): this page's events, gathered per request.
        $this->app->scoped(\App\Services\Marketing\FacebookPixel::class);

        // Its settings are optional only so unit tests can build it bare;
        // the app always gives it the business's delivery fee settings.
        $this->app->bind(DeliveryFeeCalculator::class, fn ($app) => new DeliveryFeeCalculator($app->make(SettingsService::class)));

        $this->app->singleton(PaystackClient::class, fn () => new PaystackClient(
            secretKey: config('services.paystack.secret_key') ?: null,
            baseUrl: config('services.paystack.base_url') ?: 'https://api.paystack.co',
        ));

        // Real SMS only once Arkesel is actually configured — local/testing
        // environments fall back to logging, same reasoning as
        // PaystackClient above needing no key to boot.
        $this->app->bind(
            Notifier::class,
            fn () => config('services.arkesel.api_key') ? new ArkeselNotifier : new LogNotifier,
        );

        // Same pattern as Notifier above — real Web Push only once VAPID
        // keys are actually configured.
        $this->app->bind(
            PushNotifier::class,
            fn () => config('services.vapid.public_key') ? new WebPushNotifier : new LogPushNotifier,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every install reports to one Sentry project: tag each event with this
        // install's address so errors show which client they hit.
        if ($host = parse_url((string) config('app.url'), PHP_URL_HOST)) {
            \Sentry\configureScope(fn (\Sentry\State\Scope $scope) => $scope->setTag('install', $host));
        }

        // Branch prices (GAP 16): products and packs loaded on the website or
        // at the till carry the price they're sold at there; the real price
        // goes back before any save (BranchPriceService).
        MenuItem::retrieved(fn (MenuItem $item) => app(BranchPriceService::class)->show($item));
        ProductPack::retrieved(fn (ProductPack $pack) => app(BranchPriceService::class)->show($pack));
        MenuItem::saving(fn (MenuItem $item) => app(BranchPriceService::class)->restore($item));
        ProductPack::saving(fn (ProductPack $pack) => app(BranchPriceService::class)->restore($pack));

        // A pharmacy's or shop's managers and general managers manage stock at
        // their branch (owner, 2026-11-27); a restaurant's stay as they were.
        Gate::before(function (User $user, string $ability) {
            if ($ability !== 'stock.manage' || app(BusinessType::class)->isRestaurant()) {
                return null;
            }
            $context = app(BranchContext::class);
            $branchId = $context->id();

            return $branchId && in_array($context->primaryRoleFor($user, $branchId), ['manager', 'general_manager'], true) ? true : null;
        });

        // @module('freebies') … @endmodule — shows a part only while that
        // module is switched on (ModuleService).
        Blade::if('module', fn (string $module) => app(ModuleService::class)->enabled($module));
        // @restaurant … @endrestaurant — a restaurant's parts only: the
        // kitchen, Modifiers, the menu Time table (BusinessType).
        Blade::if('restaurant', fn () => app(BusinessType::class)->isRestaurant());
        // @pharmacy … @endpharmacy — a pharmacy's parts only: medicines, batches, prescriptions (R5).
        Blade::if('pharmacy', fn () => app(BusinessType::class)->current() === BusinessType::PHARMACY);

        // A pharmacy's or shop's words laid over the app's own (BusinessType).
        // Skipped quietly before the settings table exists, as below.
        try {
            app(BusinessType::class)->applyWording();
        } catch (Throwable) {
            // A fresh install's first migrate: no settings yet.
        }

        // The business's name from its profile (Express POS: set per
        // install), so the 40-odd places that read config('app.name') all
        // follow it. Skipped quietly before the settings table exists (a
        // fresh install's first migrate).
        try {
            config(['app.name' => app(BusinessProfile::class)->name()]);
        } catch (Throwable) {
            // keep APP_NAME
        }

        // Favicon, home-screen icon and brand colours on every layout.
        View::composer('partials.brand-head', function ($view) {
            $profile = app(BusinessProfile::class);
            $view->with('brandIconUrl', $profile->iconUrl());
            $view->with('brandCssVariables', $profile->cssVariables());
        });

        // Dark mode (2026-11-29): the staff and rider layouts only. Receipts,
        // printouts, the customer site and the sign-in page stay light.
        View::composer(['layouts.app', 'layouts.rider'], function ($view) {
            $view->with('darkMode', app(AppearanceService::class)->isDark(auth()->user()));
        });

        // Public forms a bot can reach (contact, newsletter): per IP, three
        // windows at once — a per-minute limit alone still allowed 7,200
        // messages a day from one address. Each limit needs its own key.
        RateLimiter::for('public-form', fn (Request $request) => [
            Limit::perMinute(3)->by('m:'.$request->ip()),
            Limit::perHour(10)->by('h:'.$request->ip()),
            Limit::perDay(20)->by('d:'.$request->ip()),
        ]);

        // Password::defaults() was the bare framework fallback (min 8,
        // nothing else) until now — every password-setting form (register,
        // reset, change, force-change) already calls Password::defaults(),
        // so this one place raises the bar for staff, riders, customers and
        // owners alike. uncompromised() checks the entered password against
        // the Have I Been Pwned breach corpus via k-anonymity (only a hash
        // prefix ever leaves the server, never the password itself) — left
        // off in testing so the suite never depends on that external API's
        // availability (and so fixture passwords like "password", almost
        // certainly in that corpus, keep working in tests without every
        // factory/test needing a "real-looking" one).
        Password::defaults(fn () => app()->environment('testing')
            ? Password::min(8)
            : Password::min(8)->uncompromised());

        // Owner is "implicitly across all branches" (permissions.md) but
        // spatie's teams mode anchors their role row at a single branch (see
        // BranchContext::hasRoleAtAnyBranch) — every other ability check
        // would fail for any order at a different branch. This bypass is
        // the actual mechanism behind that "implicitly".
        Gate::before(function (User $user, string $ability) {
            return app(BranchContext::class)->hasRoleAtAnyBranch($user, 'owner') ? true : null;
        });

        // A page added for one person (owner, 2026-11-28; PageAccessService):
        // its permissions are theirs on that page's own addresses only.
        Gate::before(fn (User $user, string $ability) => app(PageAccessService::class)->grants($user, $ability, request()->route()?->getName()) ? true : null);

        // @haspage('market_list') … @endhaspage (not @page: that's CSS's print rule) — a sidebar page this person has
        // (their role's, as ticked on the Users page).
        Blade::if('haspage', fn (string ...$pages) => ($user = auth()->user()) !== null
            && collect($pages)->contains(fn (string $page) => app(PageAccessService::class)->canSee($user, $page)));

        // A theme's own views know which theme they're drawn in (One-page
        // shares Photo-led's item page, with its own back link).
        View::composer('themes.*', fn ($view) => $view->with([
            'theme' => app(WebsiteThemeService::class)->current(),
            'cartItemCount' => request()->hasSession() ? app(CartService::class)->count() : 0,
        ]));

        View::composer('layouts.customer', function ($view) {
            // Error pages can render on routes without the web middleware
            // (no session at all, e.g. a 404 from /storage/{path}) — no
            // session simply means no cart.
            $view->with('cartItemCount', request()->hasSession() ? app(CartService::class)->count() : 0);
            $view->with('cookieConsentGiven', request()->cookie('cookie_consent') !== null);

            // Footer: the business's own wording and phone numbers.
            $view->with('footerTagline', app(BusinessProfile::class)->tagline());
            $view->with('footerBranches', app(BusinessProfile::class)->branchPhones());
            $view->with('footerHasSocialLinks', app(BusinessProfile::class)->socialLinks() !== []);

            // No Website module (POS-only): just the business name and the
            // page itself — an error page or the SMS opt-out page — with no
            // links into a customer site that isn't there.
            $view->with('websiteOn', app(ModuleService::class)->enabled(ModuleService::WEBSITE));

            // Only pages someone has written are linked (Website content).
            $pages = app(SitePageService::class);
            $view->with('publishedPages', $pages->published());
            $view->with('defaultDescription', $pages->meta('default')['description']);

            // The website's look (WebsiteThemeService): which header to
            // draw, its navigation, and whether a staff preview is on.
            $themes = app(WebsiteThemeService::class);
            $view->with('theme', $themes->current());
            $view->with('themePreviewing', $themes->previewing());
            $view->with('customerNav', $this->customerNav($themes->current(), $pages->published()));
        });

        // Rendered on every staff-dashboard page regardless of which
        // controller sent it there — a controller-by-controller prop is
        // how the Dashboard nav link would end up correct on some pages
        // and stale on others. staff.web_orders_check's redirect and this
        // gate independently arrive at the same "no active shift" fact for
        // a different reason (see RedirectStaffToUnacceptedWebOrders).
        View::composer('layouts.navigation', function ($view) {
            $user = Auth::guard('web')->user();
            $context = app(BranchContext::class);

            // Falls back to their own assigned branch when the session
            // branch isn't resolved yet — /profile and a few other routes
            // sit outside the 'branch' middleware group entirely, so on a
            // brand new session where one of those happens to be the very
            // first page visited, BranchContext::id() is still null. Without
            // this, the nav would silently render as if they weren't staff
            // at all until they happened to load a 'branch'-gated page.
            $branchId = $user ? ($context->id() ?? $context->branchIdsFor($user)->first()) : null;
            $role = $branchId ? $context->primaryRoleFor($user, $branchId) : null;
            $isStaff = $role === 'staff';

            $view->with([
                'navIsStaff' => $isStaff,
                'navHasActiveShift' => $isStaff && $branchId && (bool) app(ShiftService::class)->activeForBranch($branchId),
                // Manager's (and general_manager's) "Dashboard" link goes
                // to the business overview (PerformanceController), same
                // as owner's — the Orders nav item is how they reach the
                // live board/POS/shift instead, at whichever branch is
                // currently selected. Owner never gets this item at all
                // (see OrderDashboardController/PosController's redirects).
                'navIsManager' => in_array($role, ['manager', 'general_manager'], true),
                // Owner/GM/manager with more than one branch. Staff pick
                // theirs when starting a shift instead (navigation-links).
                'navCanSwitchBranch' => $user && ! $context->runsATill($user) && $context->selectableBranchIdsFor($user)->count() > 1,
                // The count beside "Market list" — lists this person
                // could approve right now.
                'navMarketListsAwaiting' => $user && app(ModuleService::class)->enabled(ModuleService::MARKET_LIST) ? app(MarketListService::class)->awaitingApprovalCount($user) : 0,
                'navFreebiesAwaiting' => $user && app(ModuleService::class)->enabled(ModuleService::FREEBIES) ? app(FreebieService::class)->awaitingApprovalCount($user) : 0,
            ]);
        });
    }

    /**
     * The customer website's navigation for $theme. Classic and Photo-led
     * link to pages; One-page links to its home page's sections.
     *
     * @param  array<string, bool>  $published
     * @return list<array{label: string, url: string, active: bool, number: ?string}>
     */
    private function customerNav(string $theme, array $published): array
    {
        if ($theme === WebsiteThemeService::ONE_PAGE) {
            $home = route('home');
            $links = [
                ['label' => __('Menu'), 'url' => $home.'#menu', 'active' => request()->routeIs('menu.*')],
                ...($published['about'] ? [['label' => __('About'), 'url' => $home.'#about', 'active' => request()->routeIs('about')]] : []),
                ['label' => __('Branches'), 'url' => $home.'#branches', 'active' => request()->routeIs('branches.*')],
                ['label' => __('Contact'), 'url' => $home.'#contact', 'active' => request()->routeIs('contact')],
            ];

            return [
                ...collect($links)->values()->map(fn (array $link, int $i) => $link + ['number' => sprintf('%02d', $i + 1)])->all(),
                ['label' => __('Track order'), 'url' => route('tracking.lookup'), 'active' => request()->routeIs('tracking.*'), 'number' => null],
            ];
        }

        return collect([
            ['label' => __('Home'), 'url' => route('home'), 'active' => request()->routeIs('home')],
            ['label' => __('Menu'), 'url' => route('menu.index'), 'active' => request()->routeIs('menu.index')],
            ['label' => __('Branches'), 'url' => route('branches.index'), 'active' => request()->routeIs('branches.index')],
            ['label' => __('Contact us'), 'url' => route('contact'), 'active' => request()->routeIs('contact')],
            ...($published['about'] ? [['label' => __('About us'), 'url' => route('about'), 'active' => request()->routeIs('about')]] : []),
            ['label' => __('Track order'), 'url' => route('tracking.lookup'), 'active' => request()->routeIs('tracking.*')],
        ])->map(fn (array $link) => $link + ['number' => null])->all();
    }
}
