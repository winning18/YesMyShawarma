<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AccountSuspensionController;
use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\BranchesController;
use App\Http\Controllers\BranchManagementController;
use App\Http\Controllers\BranchPriceController;
use App\Http\Controllers\BranchSelectionController;
use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryManagementController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CounterController;
use App\Http\Controllers\Credit\CreditAccountController;
use App\Http\Controllers\Credit\CreditTillController;
use App\Http\Controllers\Customer\Account\AddressesController as AccountAddressesController;
use App\Http\Controllers\Customer\Account\DetailsController as AccountDetailsController;
use App\Http\Controllers\Customer\Account\OrdersController as AccountOrdersController;
use App\Http\Controllers\Customer\Auth\AuthenticatedSessionController as CustomerAuthenticatedSessionController;
use App\Http\Controllers\Customer\Auth\PasswordResetController as CustomerPasswordResetController;
use App\Http\Controllers\Customer\Auth\RegisteredUserController as CustomerRegisteredUserController;
use App\Http\Controllers\CustomerImportController;
use App\Http\Controllers\CustomerManagementController;
use App\Http\Controllers\DamageReportController;
use App\Http\Controllers\DeliveryFeesReportController;
use App\Http\Controllers\DisplayChoiceController;
use App\Http\Controllers\ExpenseKindController;
use App\Http\Controllers\ExpensesReportController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\FaqItemManagementController;
use App\Http\Controllers\FreebieController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HeroSliderController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HomeStripController;
use App\Http\Controllers\Insurance\ClaimController;
use App\Http\Controllers\Insurance\PayerController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\PharmacyController;
use App\Http\Controllers\Inventory\PurchaseOrderController;
use App\Http\Controllers\Inventory\SerialController;
use App\Http\Controllers\Inventory\StockCountController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Inventory\SupplierController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MarketListController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\MenuItemManagementController;
use App\Http\Controllers\MenuItemScheduleController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\OptionGroupManagementController;
use App\Http\Controllers\OrderActionController;
use App\Http\Controllers\OrderDashboardController;
use App\Http\Controllers\OrderHistoryController;
use App\Http\Controllers\PageViewController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProductPackController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfitReportController;
use App\Http\Controllers\PromotionManagementController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RecipeManagementController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ReportsInvoicesController;
use App\Http\Controllers\RetailPosController;
use App\Http\Controllers\ReviewManagementController;
use App\Http\Controllers\ReviewsController;
use App\Http\Controllers\Rider\AuthenticatedSessionController as RiderAuthenticatedSessionController;
use App\Http\Controllers\Rider\DashboardController as RiderDashboardController;
use App\Http\Controllers\Rider\DeliveryHistoryController as RiderDeliveryHistoryController;
use App\Http\Controllers\Rider\ProfileController as RiderProfileController;
use App\Http\Controllers\Rider\RefundController as RiderRefundController;
use App\Http\Controllers\RiderAvailabilityController;
use App\Http\Controllers\RiderCashupController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SitePageManagementController;
use App\Http\Controllers\SmsBroadcastController;
use App\Http\Controllers\SmsOptOutController;
use App\Http\Controllers\StaffMemberManagementController;
use App\Http\Controllers\StockItemController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\TableController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\TaxReportController;
use App\Http\Controllers\TodayReportController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\VariantController;
use App\Http\Controllers\WebsiteThemeController;
use App\Http\Controllers\WeeklyReportController;
use App\Http\Controllers\WorkingHoursController;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->middleware('module:website')->name('sitemap');
Route::get('/robots.txt', [RobotsController::class, 'index'])->name('robots');
Route::get('/site.webmanifest', ManifestController::class)->name('manifest');
Route::get('/llms.txt', LlmsController::class)->middleware('module:website')->name('llms');

// The opt-out link in an SMS broadcast always works, whatever is switched
// off — a customer can always stop marketing messages.
Route::get('/stop/{code}', [SmsOptOutController::class, 'show'])->where('code', '[A-Za-z0-9]{8}')->name('sms.opt-out.show');
Route::post('/stop/{code}', [SmsOptOutController::class, 'store'])->where('code', '[A-Za-z0-9]{8}')->middleware('throttle:10,1')->name('sms.opt-out.store');

// The home page: the customer website, or — with the Website module
// switched off (POS-only, Express POS step 4) — the staff login.
Route::get('/', [HomeController::class, 'index'])->middleware('track.visit')->name('home');

// track.visit records an anonymous first-party-cookie visit for every
// page in the actual browse-to-order funnel — home through tracking —
// so the Performance page's conversion rate (orders ÷ visits) means
// something. Deliberately not applied anywhere under /dashboard, /rider,
// or the customer auth routes below. /sitemap.xml above is deliberately
// outside this group too — a crawler fetching it isn't a customer visit.
// The whole customer site belongs to the Website module (ModuleService).
Route::middleware(['module:website', 'track.visit', 'prices:online'])->group(function () {
    Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
    Route::get('/menu/{menuItem:slug}', [MenuController::class, 'show'])->name('menu.show');

    Route::get('/branches', [BranchesController::class, 'index'])->name('branches.index');
    Route::get('/branches/{branch}/select', [BranchesController::class, 'select'])->name('branches.pick');
    Route::post('/branches/nearest', [BranchesController::class, 'nearest'])->middleware('throttle:30,1')->name('branches.nearest');
    // Branch landing pages by slug. 'select' is excluded so this never
    // swallows the staff /branches/select picker registered further down.
    Route::get('/branches/{branch:slug}', [BranchesController::class, 'show'])
        ->where('branch', '(?!select$)[a-z0-9-]+')
        ->name('branches.show');

    Route::get('/contact', [ContactController::class, 'index'])->name('contact');
    // 'public-form' (AppServiceProvider): 3/minute, 10/hour, 20/day per IP
    // — generous for a real visitor, and caps a scripted flood that a
    // per-minute limit alone still let through all day.
    Route::post('/contact', [ContactController::class, 'submit'])->middleware('throttle:public-form')->name('contact.submit');
    Route::get('/about', [AboutController::class, 'index'])->name('about');
    Route::get('/faq', [FaqController::class, 'index'])->name('faq');

    Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])->middleware('throttle:public-form')->name('newsletter.subscribe');

    Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
    Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
    Route::patch('/cart/{line}', [CartController::class, 'updateQuantity'])->name('cart.update');
    Route::patch('/cart/{line}/options/{option}', [CartController::class, 'updateOptionQuantity'])->name('cart.options.update');
    Route::delete('/cart/{line}', [CartController::class, 'remove'])->name('cart.remove');

    Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
    // 10/minute per IP — a real customer retrying after a validation error
    // or trying a couple of promo codes stays well under this; a script
    // hammering order placement or promo codes doesn't.
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');
    Route::post('/checkout/apply-promo', [CheckoutController::class, 'applyPromoCode'])->middleware('throttle:10,1')->middleware('module:promotions')->name('checkout.apply-promo');
    Route::get('/checkout/{order:track_token}/confirmation', [CheckoutController::class, 'confirmation'])->name('checkout.confirmation');
    Route::get('/checkout/{order:track_token}/paystack-return', [CheckoutController::class, 'paystackReturn'])->name('checkout.paystack-return');
    Route::get('/checkout/{order:track_token}/declined', [CheckoutController::class, 'declined'])->name('checkout.declined');

    Route::get('/track', [TrackingController::class, 'lookup'])->name('tracking.lookup');
    // 10/minute per IP — without this, a guest's (phone, reference) pair is
    // brute-forceable to view a stranger's order (name, address, items).
    Route::post('/track/find', [TrackingController::class, 'find'])->middleware('throttle:10,1')->name('tracking.find');
    Route::get('/track/{order:track_token}', [TrackingController::class, 'show'])->name('tracking.show');
    Route::get('/track/{order:track_token}/data', [TrackingController::class, 'data'])->name('tracking.data');
    Route::post('/track/{order:track_token}/review', [TrackingController::class, 'storeReview'])->middleware('module:reviews')->name('tracking.review.store');

    Route::get('/reviews', [ReviewsController::class, 'index'])->middleware('module:reviews')->name('reviews.index');

    Route::get('/terms-and-conditions', [PolicyController::class, 'terms'])->name('policy.terms');
    Route::get('/refund-policy', [PolicyController::class, 'refunds'])->name('policy.refunds');
    Route::get('/privacy-policy', [PolicyController::class, 'privacy'])->name('policy.privacy');
    Route::get('/cookie-policy', [PolicyController::class, 'cookies'])->name('policy.cookies');
    Route::post('/cookie-consent', [PolicyController::class, 'updateCookieConsent'])->name('cookie-consent.update');

    Route::post('/page-views/{pageView}/duration', [PageViewController::class, 'recordDuration'])->name('page-views.duration');
});

// Distinct /customer/* paths — staff auth already owns /login, /register,
// /logout in routes/auth.php, and these would otherwise collide exactly.
Route::middleware(['module:website', 'guest:customer'])->group(function () {
    Route::get('/customer/register', [CustomerRegisteredUserController::class, 'create'])->name('customer.register');
    // Unlike login (Customer\LoginRequest rate-limits per phone+IP itself),
    // this has no rate limiting of its own — without this it's open to
    // being hammered with phone numbers, probing which already have an
    // account (the "already registered" error) or just spamming new rows.
    Route::post('/customer/register', [CustomerRegisteredUserController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/customer/login', [CustomerAuthenticatedSessionController::class, 'create'])->name('customer.login');
    Route::post('/customer/login', [CustomerAuthenticatedSessionController::class, 'store']);

    // Forgot password by texted code. throttle per IP here; SmsCodeService
    // also caps texts per number.
    Route::get('/customer/forgot-password', [CustomerPasswordResetController::class, 'create'])->name('customer.password.request');
    Route::post('/customer/forgot-password', [CustomerPasswordResetController::class, 'sendCode'])->middleware('throttle:6,1')->name('customer.password.code');
    Route::get('/customer/reset-password', [CustomerPasswordResetController::class, 'edit'])->name('customer.password.reset');
    Route::post('/customer/reset-password', [CustomerPasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('customer.password.update');
});

Route::middleware(['module:website', 'auth:customer', 'prices:online'])->group(function () {
    Route::post('/customer/logout', [CustomerAuthenticatedSessionController::class, 'destroy'])->name('customer.logout');

    // My account (owner, 2026-11-11).
    Route::get('/account', [AccountDetailsController::class, 'show'])->name('customer.account.show');
    Route::patch('/account', [AccountDetailsController::class, 'update'])->name('customer.account.update');
    Route::put('/account/password', [AccountDetailsController::class, 'updatePassword'])->middleware('throttle:10,1')->name('customer.account.password');
    Route::post('/account/phone/code', [AccountDetailsController::class, 'sendPhoneCode'])->middleware('throttle:6,1')->name('customer.account.phone.code');
    Route::post('/account/phone', [AccountDetailsController::class, 'confirmPhone'])->middleware('throttle:10,1')->name('customer.account.phone.confirm');
    Route::delete('/account/phone', [AccountDetailsController::class, 'cancelPhone'])->name('customer.account.phone.cancel');
    Route::put('/account/sms-offers', [AccountDetailsController::class, 'updateSmsOffers'])->middleware('module:sms')->name('customer.account.sms-offers');

    Route::get('/account/orders', [AccountOrdersController::class, 'index'])->name('customer.account.orders');
    Route::post('/account/orders/{order}/reorder', [AccountOrdersController::class, 'reorder'])->whereNumber('order')->name('customer.account.reorder');

    Route::get('/account/addresses', [AccountAddressesController::class, 'index'])->middleware('module:delivery')->name('customer.account.addresses');
    Route::post('/account/addresses', [AccountAddressesController::class, 'store'])->middleware('module:delivery')->name('customer.account.addresses.store');
    Route::put('/account/addresses/{address}', [AccountAddressesController::class, 'update'])->whereNumber('address')->middleware('module:delivery')->name('customer.account.addresses.update');
    Route::post('/account/addresses/{address}/default', [AccountAddressesController::class, 'makeDefault'])->whereNumber('address')->middleware('module:delivery')->name('customer.account.addresses.default');
    Route::delete('/account/addresses/{address}', [AccountAddressesController::class, 'destroy'])->whereNumber('address')->middleware('module:delivery')->name('customer.account.addresses.destroy');
});

Route::middleware(['auth', 'verified', 'branch', 'password.change_required', 'staff.web_orders_check'])->group(function () {
    Route::get('/dashboard', [OrderDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/performance', [PerformanceController::class, 'index'])->name('dashboard.performance');
    Route::get('/dashboard/orders', [OrderDashboardController::class, 'data'])->name('dashboard.orders.data');
    Route::get('/dashboard/orders/history', [OrderHistoryController::class, 'index'])->name('dashboard.orders.history');
    Route::get('/dashboard/help', [HelpController::class, 'index'])->name('dashboard.help.index');
    Route::get('/dashboard/help/{guide}', [HelpController::class, 'show'])->where('guide', 'staff|owner|go-live|image-sizes')->name('dashboard.help.show');
    Route::get('/dashboard/orders/live', [OrderDashboardController::class, 'live'])->name('dashboard.orders.live');
    Route::get('/dashboard/orders/{order}', [OrderHistoryController::class, 'show'])->name('dashboard.orders.show');
    Route::get('/dashboard/orders/{order}/print/{kind}', [PrintController::class, 'show'])->whereIn('kind', ['receipt', 'kitchen'])->name('dashboard.orders.print');
    Route::post('/dashboard/orders/{order}/print/{kind}', [PrintController::class, 'queue'])->whereIn('kind', ['receipt', 'kitchen'])->middleware('throttle:60,1')->name('dashboard.orders.print.queue');

    // The till shows and charges the branch's shop prices (2026-11-30).
    Route::middleware('prices:till')->group(function () {
        Route::get('/dashboard/pos', [PosController::class, 'index'])->name('dashboard.pos.index');
        Route::get('/dashboard/pos/cart', [PosController::class, 'cart'])->name('dashboard.pos.cart.show');
        Route::post('/dashboard/pos/cart/add', [PosController::class, 'addItem'])->name('dashboard.pos.cart.add');
        Route::post('/dashboard/pos/cart/{line}', [PosController::class, 'updateQuantity'])->name('dashboard.pos.cart.update');
        Route::post('/dashboard/pos/cart/{line}/options/{option}', [PosController::class, 'updateOptionQuantity'])->name('dashboard.pos.cart.options.update');
        Route::delete('/dashboard/pos/cart/{line}', [PosController::class, 'removeItem'])->name('dashboard.pos.cart.remove');
        Route::post('/dashboard/pos/orders', [PosController::class, 'store'])->name('dashboard.pos.orders.store');
        // The pharmacy and shop till (R3): search and scan, packs, price changes, held sales, returns.
        Route::middleware('retail')->group(function () {
            Route::get('/dashboard/pos/products', [RetailPosController::class, 'search'])->name('dashboard.pos.products');
            Route::post('/dashboard/pos/scan', [RetailPosController::class, 'scan'])->name('dashboard.pos.scan');
            Route::post('/dashboard/pos/add-product', [RetailPosController::class, 'add'])->name('dashboard.pos.add-product');
            Route::post('/dashboard/pos/cart/{line}/price', [RetailPosController::class, 'price'])->middleware('throttle:30,1')->name('dashboard.pos.cart.price');
            Route::post('/dashboard/pos/pharmacy-check', [RetailPosController::class, 'pharmacyCheck'])->middleware('throttle:30,1')->name('dashboard.pos.pharmacy-check');
            Route::match(['post', 'delete'], '/dashboard/pos/payer', [RetailPosController::class, 'payer'])->name('dashboard.pos.payer');
            Route::get('/dashboard/pos/held', [RetailPosController::class, 'held'])->name('dashboard.pos.held');
            Route::post('/dashboard/pos/held', [RetailPosController::class, 'hold'])->name('dashboard.pos.held.store');
            Route::post('/dashboard/pos/held/{heldSale}/recall', [RetailPosController::class, 'recall'])->name('dashboard.pos.held.recall');
            Route::delete('/dashboard/pos/held/{heldSale}', [RetailPosController::class, 'discard'])->name('dashboard.pos.held.discard');
            Route::get('/dashboard/pos/returns/find', [RetailPosController::class, 'findSale'])->name('dashboard.pos.returns.find');
            Route::post('/dashboard/pos/returns/{order}', [RetailPosController::class, 'return'])->middleware('throttle:30,1')->name('dashboard.pos.returns.store');
        });

        // Tables (2026-11-20): open bills on the POS.
        Route::get('/dashboard/tables', [TableController::class, 'index'])->middleware('module:tables')->name('dashboard.tables.index');
        Route::post('/dashboard/tables', [TableController::class, 'store'])->middleware('module:tables')->name('dashboard.tables.store');
        Route::put('/dashboard/tables/{table}', [TableController::class, 'update'])->whereNumber('table')->middleware('module:tables')->name('dashboard.tables.update');
        Route::delete('/dashboard/tables/{table}', [TableController::class, 'destroy'])->whereNumber('table')->middleware('module:tables')->name('dashboard.tables.destroy');
        Route::post('/dashboard/tables/tabs/{tab}/customer', [TableController::class, 'customer'])->whereNumber('tab')->middleware('module:tables')->name('dashboard.tables.customer');
        Route::get('/dashboard/tables/tabs/{tab}', [TableController::class, 'show'])->whereNumber('tab')->middleware('module:tables')->name('dashboard.tables.show');
        Route::post('/dashboard/tables/tabs/{tab}/settle', [TableController::class, 'settle'])->whereNumber('tab')->middleware('module:tables')->name('dashboard.tables.settle');
        Route::post('/dashboard/tables/tabs/{tab}/move', [TableController::class, 'move'])->whereNumber('tab')->middleware('module:tables')->name('dashboard.tables.move');
        Route::get('/dashboard/tables/tabs/{tab}/bill', [TableController::class, 'bill'])->whereNumber('tab')->middleware('module:tables')->name('dashboard.tables.bill');
        Route::post('/dashboard/tables/tabs/{tab}/print', [TableController::class, 'printBill'])->whereNumber('tab')->middleware(['module:tables', 'throttle:30,1'])->name('dashboard.tables.print');
    });

    Route::post('/dashboard/orders/{order}/accept', [OrderActionController::class, 'accept'])->name('orders.accept');
    Route::post('/dashboard/orders/{order}/reject', [OrderActionController::class, 'reject'])->name('orders.reject');
    Route::post('/dashboard/orders/{order}/cancel', [OrderActionController::class, 'cancel'])->name('orders.cancel');
    Route::post('/dashboard/orders/{order}/assign-rider', [OrderActionController::class, 'assignRider'])->middleware('module:delivery')->name('orders.assign_rider');
    Route::post('/dashboard/orders/{order}/confirm-momo-payment', [OrderActionController::class, 'confirmMomoPayment'])->name('orders.confirm_momo_payment');
    Route::post('/dashboard/orders/{order}/delivery-fee-paid-by', [OrderActionController::class, 'changeDeliveryFeePayer'])->middleware('module:delivery')->name('orders.delivery_fee_paid_by');
    Route::post('/dashboard/orders/{order}/transfer-branch', [OrderActionController::class, 'transferBranch'])->name('orders.transfer_branch');
    Route::post('/dashboard/orders/{order}/delivery-fee', [OrderActionController::class, 'adjustDeliveryFee'])->middleware('module:delivery')->name('orders.adjust_delivery_fee');
    Route::post('/dashboard/orders/{order}/refunds', [RefundController::class, 'store'])->middleware('module:refunds')->name('orders.refunds.store');

    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    Route::get('/dashboard/refunds', [RefundController::class, 'index'])->middleware('module:refunds')->name('dashboard.refunds.index');
    Route::post('/dashboard/refunds/{refund}/approve', [RefundController::class, 'approve'])->middleware('module:refunds')->name('dashboard.refunds.approve');
    Route::post('/dashboard/refunds/{refund}/deny', [RefundController::class, 'deny'])->middleware('module:refunds')->name('dashboard.refunds.deny');
    Route::post('/dashboard/refunds/{refund}/complete', [RefundController::class, 'complete'])->middleware('module:refunds')->name('dashboard.refunds.complete');

    // store()/photo() are NOT here — a rider files/views their own
    // order-specific report too, so those two live in the shared
    // auth:web,rider group below instead (next to orders.advance/arrive).
    Route::get('/dashboard/damage-reports', [DamageReportController::class, 'index'])->middleware('module:refunds')->name('dashboard.damage-reports.index');
    Route::post('/dashboard/damage-reports/{damageReport}/approve', [DamageReportController::class, 'approve'])->middleware('module:refunds')->name('dashboard.damage-reports.approve');
    Route::post('/dashboard/damage-reports/{damageReport}/deny', [DamageReportController::class, 'deny'])->middleware('module:refunds')->name('dashboard.damage-reports.deny');

    Route::get('/dashboard/freebies', [FreebieController::class, 'index'])->middleware('module:freebies,whatsapp_reward')->name('dashboard.freebies.index');
    Route::post('/dashboard/freebies/{freebie}/approve', [FreebieController::class, 'approve'])->whereNumber('freebie')->middleware('module:freebies')->name('dashboard.freebies.approve');
    Route::post('/dashboard/freebies/{freebie}/reject', [FreebieController::class, 'reject'])->whereNumber('freebie')->middleware('module:freebies')->name('dashboard.freebies.reject');

    Route::get('/dashboard/market-list', [MarketListController::class, 'index'])->middleware('module:market_list')->name('dashboard.market-lists.index');
    Route::get('/dashboard/market-list/kinds', [ExpenseKindController::class, 'index'])->middleware('module:market_list')->name('dashboard.market-lists.kinds.index');
    Route::post('/dashboard/market-list/kinds', [ExpenseKindController::class, 'store'])->middleware('module:market_list')->name('dashboard.market-lists.kinds.store');
    Route::put('/dashboard/market-list/kinds/{kind}', [ExpenseKindController::class, 'update'])->whereNumber('kind')->middleware('module:market_list')->name('dashboard.market-lists.kinds.update');
    Route::post('/dashboard/market-list/kinds/{kind}/toggle', [ExpenseKindController::class, 'toggle'])->whereNumber('kind')->middleware('module:market_list')->name('dashboard.market-lists.kinds.toggle');
    Route::post('/dashboard/market-list/kinds/{kind}/move', [ExpenseKindController::class, 'move'])->whereNumber('kind')->middleware('module:market_list')->name('dashboard.market-lists.kinds.move');
    Route::post('/dashboard/market-list/kinds/{kind}/move-items', [ExpenseKindController::class, 'moveItems'])->whereNumber('kind')->middleware('module:market_list')->name('dashboard.market-lists.kinds.move-items');
    Route::post('/dashboard/market-list', [MarketListController::class, 'store'])->middleware('module:market_list')->name('dashboard.market-lists.store');
    Route::get('/dashboard/market-list/{marketList}/edit', [MarketListController::class, 'edit'])->middleware('module:market_list')->name('dashboard.market-lists.edit');
    Route::put('/dashboard/market-list/{marketList}', [MarketListController::class, 'update'])->middleware('module:market_list')->name('dashboard.market-lists.update');
    Route::delete('/dashboard/market-list/{marketList}', [MarketListController::class, 'destroy'])->middleware('module:market_list')->name('dashboard.market-lists.destroy');
    Route::post('/dashboard/market-list/{marketList}/approve', [MarketListController::class, 'approve'])->middleware('module:market_list')->name('dashboard.market-lists.approve');
    Route::post('/dashboard/market-list/{marketList}/send-back', [MarketListController::class, 'sendBack'])->middleware('module:market_list')->name('dashboard.market-lists.send-back');
    Route::get('/dashboard/market-list/{marketList}/receipt', [MarketListController::class, 'receipt'])->middleware('module:market_list')->name('dashboard.market-lists.receipt');

    Route::get('/dashboard/reviews', [ReviewManagementController::class, 'index'])->middleware('module:reviews')->name('dashboard.reviews.index');
    Route::post('/dashboard/reviews/{review}/approve', [ReviewManagementController::class, 'approve'])->middleware('module:reviews')->name('dashboard.reviews.approve');
    Route::post('/dashboard/reviews/{review}/reject', [ReviewManagementController::class, 'reject'])->middleware('module:reviews')->name('dashboard.reviews.reject');

    Route::get('/dashboard/riders', [RiderAvailabilityController::class, 'index'])->middleware('module:delivery')->name('dashboard.riders');

    Route::get('/dashboard/shift', [ShiftController::class, 'show'])->name('shift.show');
    Route::post('/dashboard/shift/start', [ShiftController::class, 'start'])->name('shift.start');
    Route::post('/dashboard/shift/end', [ShiftController::class, 'end'])->name('shift.end');

    Route::get('/dashboard/users', [UserManagementController::class, 'index'])->name('dashboard.users.index');
    Route::get('/dashboard/users/create', [UserManagementController::class, 'create'])->name('dashboard.users.create');
    Route::post('/dashboard/users', [UserManagementController::class, 'store'])->name('dashboard.users.store');
    Route::get('/dashboard/users/{user}/edit', [UserManagementController::class, 'edit'])->name('dashboard.users.edit');
    Route::post('/dashboard/users/{user}/roles', [UserManagementController::class, 'addRole'])->name('dashboard.users.roles.add');
    Route::put('/dashboard/users/{user}/pin', [UserManagementController::class, 'setPin'])->middleware('throttle:20,1')->name('dashboard.users.pin.set');
    Route::delete('/dashboard/users/{user}/pin', [UserManagementController::class, 'clearPin'])->name('dashboard.users.pin.clear');
    Route::put('/dashboard/users/{user}/pages', [UserManagementController::class, 'updatePages'])->name('dashboard.users.pages.update');
    Route::delete('/dashboard/users/{user}/roles', [UserManagementController::class, 'removeRole'])->name('dashboard.users.roles.remove');
    Route::post('/dashboard/users/{user}/change-branch', [UserManagementController::class, 'changeBranch'])->name('dashboard.users.change_branch');
    Route::delete('/dashboard/users/{user}', [UserManagementController::class, 'destroy'])->name('dashboard.users.destroy');
    Route::post('/dashboard/users/{user}/suspend', [AccountSuspensionController::class, 'suspendUser'])->name('dashboard.users.suspend');
    Route::post('/dashboard/users/{user}/unsuspend', [AccountSuspensionController::class, 'liftUser'])->name('dashboard.users.unsuspend');

    Route::get('/dashboard/branches', [BranchManagementController::class, 'index'])->name('dashboard.branches.index');
    Route::get('/dashboard/branches/create', [BranchManagementController::class, 'create'])->name('dashboard.branches.create');
    Route::post('/dashboard/branches', [BranchManagementController::class, 'store'])->name('dashboard.branches.store');
    Route::get('/dashboard/branches/{branch}/edit', [BranchManagementController::class, 'edit'])->name('dashboard.branches.edit');
    Route::put('/dashboard/branches/{branch}', [BranchManagementController::class, 'update'])->name('dashboard.branches.update');
    Route::post('/dashboard/branches/{branch}/toggle-accepting-orders', [BranchManagementController::class, 'toggleAcceptingOrders'])->name('dashboard.branches.toggle-accepting-orders');
    Route::post('/dashboard/branches/{branch}/image', [BranchManagementController::class, 'updateImage'])->name('dashboard.branches.image.update');
    Route::delete('/dashboard/branches/{branch}/image', [BranchManagementController::class, 'destroyImage'])->name('dashboard.branches.image.destroy');

    Route::get('/dashboard/working-hours', [WorkingHoursController::class, 'index'])->name('dashboard.working-hours.index');
    Route::put('/dashboard/working-hours', [WorkingHoursController::class, 'update'])->name('dashboard.working-hours.update');

    Route::get('/dashboard/stock', [StockItemController::class, 'index'])->middleware('module:stock')->name('dashboard.stock.index');
    Route::get('/dashboard/stock/create', [StockItemController::class, 'create'])->middleware('module:stock')->name('dashboard.stock.create');
    Route::post('/dashboard/stock', [StockItemController::class, 'store'])->middleware('module:stock')->name('dashboard.stock.store');
    Route::get('/dashboard/stock/{stockItem}/edit', [StockItemController::class, 'edit'])->middleware('module:stock')->name('dashboard.stock.edit');
    Route::put('/dashboard/stock/{stockItem}', [StockItemController::class, 'update'])->middleware('module:stock')->name('dashboard.stock.update');
    Route::post('/dashboard/stock/{stockItem}/restock', [StockItemController::class, 'restock'])->middleware('module:stock')->name('dashboard.stock.restock');

    Route::get('/dashboard/stock/{stockItem}/history', [StockMovementController::class, 'history'])->middleware('module:stock')->name('dashboard.stock.history');

    // Website content (content.manage: owner, general manager) — the
    // FAQ routes come first so /website/faq isn't read as a page slug.
    Route::get('/dashboard/website', [SitePageManagementController::class, 'index'])->middleware('module:website')->name('dashboard.site-pages.index');
    Route::get('/dashboard/website/look', [WebsiteThemeController::class, 'edit'])->middleware('module:website')->name('dashboard.website-look.edit');
    Route::put('/dashboard/website/look', [WebsiteThemeController::class, 'update'])->middleware('module:website')->name('dashboard.website-look.update');
    Route::get('/dashboard/website/home-strips', [HomeStripController::class, 'edit'])->middleware('module:website')->name('dashboard.home-strips.edit');
    Route::put('/dashboard/website/home-strips', [HomeStripController::class, 'update'])->middleware('module:website')->name('dashboard.home-strips.update');
    Route::get('/dashboard/website/faq', [FaqItemManagementController::class, 'index'])->middleware('module:website')->name('dashboard.faq-items.index');
    Route::post('/dashboard/website/faq', [FaqItemManagementController::class, 'store'])->middleware('module:website')->name('dashboard.faq-items.store');
    Route::put('/dashboard/website/faq/{faqItem}', [FaqItemManagementController::class, 'update'])->middleware('module:website')->name('dashboard.faq-items.update');
    Route::delete('/dashboard/website/faq/{faqItem}', [FaqItemManagementController::class, 'destroy'])->middleware('module:website')->name('dashboard.faq-items.destroy');
    Route::get('/dashboard/website/{page}', [SitePageManagementController::class, 'edit'])->middleware('module:website')->name('dashboard.site-pages.edit');
    Route::put('/dashboard/website/{page}', [SitePageManagementController::class, 'update'])->middleware('module:website')->name('dashboard.site-pages.update');

    Route::get('/dashboard/printers', [PrinterController::class, 'index'])->name('dashboard.printers.index');
    Route::post('/dashboard/printers', [PrinterController::class, 'store'])->name('dashboard.printers.store');
    Route::put('/dashboard/printers/{printer}', [PrinterController::class, 'update'])->whereNumber('printer')->name('dashboard.printers.update');
    Route::post('/dashboard/printers/{printer}/test', [PrinterController::class, 'test'])->whereNumber('printer')->middleware('throttle:20,1')->name('dashboard.printers.test');
    Route::get('/dashboard/printers/{printer}/test', [PrinterController::class, 'testPage'])->whereNumber('printer')->name('dashboard.printers.test-page');
    Route::get('/dashboard/printers/jobs/{job}', [PrinterController::class, 'jobStatus'])->whereNumber('job')->name('dashboard.printers.job-status');
    Route::post('/dashboard/printers/agents', [PrinterController::class, 'connectAgent'])->middleware('throttle:10,1')->name('dashboard.printers.agents.connect');
    Route::delete('/dashboard/printers/agents/{agent}', [PrinterController::class, 'disconnectAgent'])->whereNumber('agent')->name('dashboard.printers.agents.disconnect');

    Route::get('/dashboard/counters', [CounterController::class, 'index'])->name('dashboard.counters.index');
    Route::post('/dashboard/counters', [CounterController::class, 'store'])->name('dashboard.counters.store');
    Route::post('/dashboard/counters/forget-this-device', [CounterController::class, 'forget'])->name('dashboard.counters.forget');
    Route::put('/dashboard/counters/{counter}', [CounterController::class, 'update'])->whereNumber('counter')->name('dashboard.counters.update');
    Route::post('/dashboard/counters/{counter}/pair', [CounterController::class, 'pair'])->whereNumber('counter')->name('dashboard.counters.pair');
    Route::post('/dashboard/counters/{counter}/unpair', [CounterController::class, 'unpair'])->whereNumber('counter')->name('dashboard.counters.unpair');

    Route::get('/dashboard/modules', [ModuleController::class, 'edit'])->name('dashboard.modules.edit');
    Route::put('/dashboard/modules', [ModuleController::class, 'update'])->name('dashboard.modules.update');

    Route::get('/dashboard/tax', [TaxController::class, 'edit'])->middleware('module:tax')->name('dashboard.tax.edit');
    Route::put('/dashboard/tax', [TaxController::class, 'update'])->middleware('module:tax')->name('dashboard.tax.update');

    Route::get('/dashboard/business-profile', [BusinessProfileController::class, 'edit'])->name('dashboard.business-profile.edit');
    Route::put('/dashboard/business-profile', [BusinessProfileController::class, 'update'])->name('dashboard.business-profile.update');
    Route::get('/dashboard/settings', [SettingsController::class, 'index'])->name('dashboard.settings.index');
    Route::put('/dashboard/settings', [SettingsController::class, 'update'])->name('dashboard.settings.update');

    Route::get('/dashboard/staff-members', [StaffMemberManagementController::class, 'index'])->middleware('module:website')->name('dashboard.staff-members.index');
    Route::get('/dashboard/staff-members/create', [StaffMemberManagementController::class, 'create'])->middleware('module:website')->name('dashboard.staff-members.create');
    Route::post('/dashboard/staff-members', [StaffMemberManagementController::class, 'store'])->middleware('module:website')->name('dashboard.staff-members.store');
    Route::get('/dashboard/staff-members/{staffMember}/edit', [StaffMemberManagementController::class, 'edit'])->middleware('module:website')->name('dashboard.staff-members.edit');
    Route::put('/dashboard/staff-members/{staffMember}', [StaffMemberManagementController::class, 'update'])->middleware('module:website')->name('dashboard.staff-members.update');
    Route::post('/dashboard/staff-members/{staffMember}/image', [StaffMemberManagementController::class, 'updateImage'])->middleware('module:website')->name('dashboard.staff-members.image.update');
    Route::delete('/dashboard/staff-members/{staffMember}/image', [StaffMemberManagementController::class, 'destroyImage'])->middleware('module:website')->name('dashboard.staff-members.image.destroy');
    Route::delete('/dashboard/staff-members/{staffMember}', [StaffMemberManagementController::class, 'destroy'])->middleware('module:website')->name('dashboard.staff-members.destroy');

    Route::get('/dashboard/promotions', [PromotionManagementController::class, 'index'])->middleware('module:promotions')->name('dashboard.promotions.index');
    Route::get('/dashboard/promotions/create', [PromotionManagementController::class, 'create'])->middleware('module:promotions')->name('dashboard.promotions.create');
    Route::post('/dashboard/promotions', [PromotionManagementController::class, 'store'])->middleware('module:promotions')->name('dashboard.promotions.store');
    Route::get('/dashboard/promotions/{promotion}/edit', [PromotionManagementController::class, 'edit'])->middleware('module:promotions')->name('dashboard.promotions.edit');
    Route::put('/dashboard/promotions/{promotion}', [PromotionManagementController::class, 'update'])->middleware('module:promotions')->name('dashboard.promotions.update');
    Route::delete('/dashboard/promotions/{promotion}', [PromotionManagementController::class, 'destroy'])->middleware('module:promotions')->name('dashboard.promotions.destroy');
    Route::post('/dashboard/promotions/{promotion}/banner-image', [PromotionManagementController::class, 'updateBannerImage'])->middleware('module:promotions')->name('dashboard.promotions.banner-image.update');
    Route::delete('/dashboard/promotions/{promotion}/banner-image', [PromotionManagementController::class, 'destroyBannerImage'])->middleware('module:promotions')->name('dashboard.promotions.banner-image.destroy');

    Route::get('/dashboard/customers', [CustomerManagementController::class, 'index'])->name('dashboard.customers.index');
    Route::get('/dashboard/customers/export', [CustomerManagementController::class, 'export'])->name('dashboard.customers.export');
    Route::post('/dashboard/customers/{customer}/suspend', [AccountSuspensionController::class, 'suspendCustomer'])->name('dashboard.customers.suspend');
    Route::post('/dashboard/customers/{customer}/unsuspend', [AccountSuspensionController::class, 'liftCustomer'])->name('dashboard.customers.unsuspend');
    Route::get('/dashboard/customers/import', [CustomerImportController::class, 'create'])->name('dashboard.customers.import.create');
    Route::post('/dashboard/customers/import', [CustomerImportController::class, 'store'])->name('dashboard.customers.import.store');
    Route::get('/dashboard/customers/broadcasts', [SmsBroadcastController::class, 'index'])->middleware('module:sms')->name('dashboard.customers.broadcasts.index');
    Route::post('/dashboard/customers/broadcasts', [SmsBroadcastController::class, 'store'])->middleware('module:sms')->name('dashboard.customers.broadcasts.store');
    Route::get('/dashboard/customers/broadcasts/audience', [SmsBroadcastController::class, 'audience'])->middleware('module:sms')->name('dashboard.customers.broadcasts.audience');
    Route::post('/dashboard/customers/broadcasts/{broadcast}/cancel', [SmsBroadcastController::class, 'cancel'])->middleware('module:sms')->name('dashboard.customers.broadcasts.cancel');
    Route::post('/dashboard/customers/broadcasts/{broadcast}/retry', [SmsBroadcastController::class, 'retry'])->middleware('module:sms')->name('dashboard.customers.broadcasts.retry');
    Route::post('/dashboard/customers/broadcasts/{broadcast}/resend', [SmsBroadcastController::class, 'resend'])->middleware('module:sms')->name('dashboard.customers.broadcasts.resend');

    Route::get('/dashboard/reports', [ReportsController::class, 'index'])->name('dashboard.reports.index');

    Route::get('/dashboard/reports/invoices', [ReportsInvoicesController::class, 'index'])->name('dashboard.reports.invoices.index');
    Route::get('/dashboard/reports/invoices/download/{format}', [ReportsInvoicesController::class, 'download'])->name('dashboard.reports.invoices.download');

    Route::get('/dashboard/reports/weekly', [WeeklyReportController::class, 'index'])->name('dashboard.reports.weekly.index');
    Route::get('/dashboard/reports/weekly/download', [WeeklyReportController::class, 'download'])->name('dashboard.reports.weekly.download');

    Route::get('/dashboard/reports/expenses', [ExpensesReportController::class, 'index'])->middleware('module:market_list')->name('dashboard.reports.expenses.index');
    Route::get('/dashboard/reports/expenses/download/{format}', [ExpensesReportController::class, 'download'])->middleware('module:market_list')->name('dashboard.reports.expenses.download');
    Route::get('/dashboard/reports/profit', [ProfitReportController::class, 'index'])->middleware('module:market_list')->name('dashboard.reports.profit.index');
    Route::get('/dashboard/reports/profit/download/{format}', [ProfitReportController::class, 'download'])->middleware('module:market_list')->name('dashboard.reports.profit.download');

    Route::get('/dashboard/reports/delivery-fees', [DeliveryFeesReportController::class, 'index'])->middleware('module:delivery')->name('dashboard.reports.delivery-fees.index');
    Route::get('/dashboard/reports/delivery-fees/download', [DeliveryFeesReportController::class, 'download'])->middleware('module:delivery')->name('dashboard.reports.delivery-fees.download');
    Route::get('/dashboard/rider-cashups', [RiderCashupController::class, 'index'])->middleware('module:delivery')->name('dashboard.rider-cashups.index');
    Route::post('/dashboard/rider-cashups', [RiderCashupController::class, 'store'])->middleware('module:delivery')->name('dashboard.rider-cashups.store');
    Route::post('/dashboard/rider-cashups/{cashup}/void', [RiderCashupController::class, 'void'])->middleware('module:delivery')->name('dashboard.rider-cashups.void');

    Route::get('/dashboard/reports/tax', [TaxReportController::class, 'index'])->middleware('module:tax')->name('dashboard.reports.tax.index');
    Route::get('/dashboard/reports/tax/download', [TaxReportController::class, 'download'])->middleware('module:tax')->name('dashboard.reports.tax.download');

    Route::get('/dashboard/reports/today', [TodayReportController::class, 'index'])->name('dashboard.reports.today.index');

    Route::get('/dashboard/categories', [CategoryManagementController::class, 'index'])->name('dashboard.categories.index');
    Route::get('/dashboard/categories/create', [CategoryManagementController::class, 'create'])->name('dashboard.categories.create');
    Route::post('/dashboard/categories', [CategoryManagementController::class, 'store'])->name('dashboard.categories.store');
    Route::get('/dashboard/categories/{category}/edit', [CategoryManagementController::class, 'edit'])->name('dashboard.categories.edit');
    Route::put('/dashboard/categories/{category}', [CategoryManagementController::class, 'update'])->name('dashboard.categories.update');
    Route::post('/dashboard/categories/{category}/image', [CategoryManagementController::class, 'updateImage'])->name('dashboard.categories.image.update');
    Route::delete('/dashboard/categories/{category}/image', [CategoryManagementController::class, 'destroyImage'])->name('dashboard.categories.image.destroy');

    Route::get('/dashboard/hero-slider', [HeroSliderController::class, 'index'])->middleware('module:website')->name('dashboard.hero-slider.index');

    Route::get('/dashboard/menu-items', [MenuItemManagementController::class, 'index'])->name('dashboard.menu-items.index');
    Route::get('/dashboard/menu-items/availability', [MenuItemManagementController::class, 'availability'])->name('dashboard.menu-items.availability');
    Route::get('/dashboard/menu-items/create', [MenuItemManagementController::class, 'create'])->name('dashboard.menu-items.create');
    Route::post('/dashboard/menu-items', [MenuItemManagementController::class, 'store'])->name('dashboard.menu-items.store');
    Route::get('/dashboard/menu-items/{menuItem}/edit', [MenuItemManagementController::class, 'edit'])->name('dashboard.menu-items.edit');
    Route::put('/dashboard/menu-items/{menuItem}', [MenuItemManagementController::class, 'update'])->name('dashboard.menu-items.update');
    Route::delete('/dashboard/menu-items/{menuItem}', [MenuItemManagementController::class, 'destroy'])->name('dashboard.menu-items.destroy');
    Route::post('/dashboard/menu-items/{menuItem}/toggle-availability', [MenuItemManagementController::class, 'toggleAvailability'])->name('dashboard.menu-items.toggle-availability');
    Route::post('/dashboard/menu-items/{menuItem}/image', [MenuItemManagementController::class, 'updateImage'])->name('dashboard.menu-items.image.update');
    Route::delete('/dashboard/menu-items/{menuItem}/image', [MenuItemManagementController::class, 'destroyImage'])->name('dashboard.menu-items.image.destroy');

    Route::post('/dashboard/menu-items/{menuItem}/components', [MenuItemManagementController::class, 'storeComponent'])->name('dashboard.menu-items.components.store');
    Route::delete('/dashboard/menu-items/{menuItem}/components/{component}', [MenuItemManagementController::class, 'destroyComponent'])->name('dashboard.menu-items.components.destroy');

    Route::post('/dashboard/menu-items/{menuItem}/recipe', [RecipeManagementController::class, 'storeForMenuItem'])->middleware('module:stock')->name('dashboard.menu-items.recipe.store');
    Route::delete('/dashboard/recipe/{recipeItem}', [RecipeManagementController::class, 'destroy'])->middleware('module:stock')->name('dashboard.recipe.destroy');

    // A pharmacy's or shop's stock (R4): levels, suppliers, purchase orders, counts, transfers, reports.
    Route::middleware('retail')->prefix('dashboard/inventory')->name('dashboard.inventory.')->group(function () {
        Route::get('/', [InventoryController::class, 'index'])->name('index');
        Route::get('/all-branches', [InventoryController::class, 'allBranches'])->name('all-branches');
        Route::get('/products', [InventoryController::class, 'products'])->name('products');
        Route::get('/reports', [InventoryController::class, 'reports'])->name('reports');
        Route::get('/products/{menuItem}/history', [InventoryController::class, 'history'])->name('history');
        Route::post('/products/{menuItem}/threshold', [InventoryController::class, 'threshold'])->name('threshold');
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::post('/purchase-orders/{purchaseOrder}/ordered', [PurchaseOrderController::class, 'ordered'])->name('purchase-orders.ordered');
        Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
        Route::get('/counts', [StockCountController::class, 'index'])->name('counts.index');
        Route::post('/counts', [StockCountController::class, 'store'])->name('counts.store');
        Route::get('/counts/{count}', [StockCountController::class, 'show'])->name('counts.show');
        Route::put('/counts/{count}', [StockCountController::class, 'update'])->name('counts.update');
        Route::post('/counts/{count}/cancel', [StockCountController::class, 'cancel'])->name('counts.cancel');
        Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
        Route::get('/transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
        Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
        Route::get('/transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
        Route::post('/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
        Route::post('/transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');
        // Serial numbers and warranty (R9).
        Route::middleware('module:serials')->group(function () {
            Route::get('/warranty', [SerialController::class, 'lookup'])->name('serials.lookup');
            Route::get('/products/{menuItem}/serials', [SerialController::class, 'index'])->name('serials.index');
            Route::post('/products/{menuItem}/serials', [SerialController::class, 'store'])->name('serials.store');
        });
        // Expiry (R5; a pharmacy's or shop's), and a pharmacy's register and prescriptions.
        Route::get('/expiry', [PharmacyController::class, 'expiry'])->name('expiry');
        Route::post('/batches/{batch}/write-off', [PharmacyController::class, 'writeOff'])->name('batches.write-off');
        Route::get('/register', [PharmacyController::class, 'register'])->name('register');
        Route::get('/prescriptions/{prescription}/photo', [PharmacyController::class, 'photo'])->name('prescriptions.photo');
    });

    // Customer credit (R10): any business with the module.
    Route::middleware('module:customer_credit')->group(function () {
        Route::get('/dashboard/pos/credit-accounts', [CreditTillController::class, 'accounts'])->name('dashboard.pos.credit-accounts');
        Route::post('/dashboard/pos/credit-payments', [CreditTillController::class, 'payment'])->middleware('throttle:30,1')->name('dashboard.pos.credit-payments');
        Route::get('/dashboard/credit', [CreditAccountController::class, 'index'])->name('dashboard.credit.index');
        Route::get('/dashboard/credit/create', [CreditAccountController::class, 'create'])->name('dashboard.credit.create');
        Route::post('/dashboard/credit', [CreditAccountController::class, 'store'])->name('dashboard.credit.store');
        Route::get('/dashboard/credit/{account}', [CreditAccountController::class, 'show'])->name('dashboard.credit.show');
        Route::put('/dashboard/credit/{account}', [CreditAccountController::class, 'update'])->name('dashboard.credit.update');
        Route::post('/dashboard/credit/{account}/payments', [CreditAccountController::class, 'payment'])->name('dashboard.credit.payment');
        Route::post('/dashboard/credit/{account}/adjustments', [CreditAccountController::class, 'adjust'])->name('dashboard.credit.adjust');
        Route::post('/dashboard/credit/{account}/sms', [CreditAccountController::class, 'sendStatement'])->middleware('throttle:10,1')->name('dashboard.credit.sms');
    });

    // A pharmacy's NHIS and insurance (R6): schemes, their prices, and claims.
    Route::middleware('pharmacy')->prefix('dashboard/insurance')->name('dashboard.insurance.')->group(function () {
        Route::get('/claims', [ClaimController::class, 'index'])->name('claims.index');
        Route::get('/claims/export', [ClaimController::class, 'export'])->name('claims.export');
        Route::post('/claims/submitted', [ClaimController::class, 'submit'])->name('claims.submit');
        Route::get('/claims/{claim}', [ClaimController::class, 'show'])->name('claims.show');
        Route::post('/claims/{claim}/pay', [ClaimController::class, 'pay'])->name('claims.pay');
        Route::post('/claims/{claim}/reject', [ClaimController::class, 'reject'])->name('claims.reject');
        Route::get('/schemes', [PayerController::class, 'index'])->name('payers.index');
        Route::get('/schemes/create', [PayerController::class, 'create'])->name('payers.create');
        Route::post('/schemes', [PayerController::class, 'store'])->name('payers.store');
        Route::get('/schemes/{payer}', [PayerController::class, 'edit'])->name('payers.edit');
        Route::put('/schemes/{payer}', [PayerController::class, 'update'])->name('payers.update');
        Route::post('/schemes/{payer}/prices', [PayerController::class, 'importPrices'])->name('payers.prices.import');
        Route::delete('/schemes/{payer}/prices/{price}', [PayerController::class, 'deletePrice'])->name('payers.prices.destroy');
    });

    // Pharmacies and shops only (R2): pack sizes and the product import.
    Route::get('/dashboard/products/import', [ProductImportController::class, 'create'])->middleware('retail')->name('dashboard.products.import');
    Route::post('/dashboard/products/import', [ProductImportController::class, 'store'])->middleware(['retail', 'throttle:10,1'])->name('dashboard.products.import.store');
    Route::get('/dashboard/products/import/template', [ProductImportController::class, 'template'])->middleware('retail')->name('dashboard.products.import.template');
    Route::post('/dashboard/menu-items/{menuItem}/packs', [ProductPackController::class, 'store'])->middleware('retail')->name('dashboard.menu-items.packs.store');
    // Sizes and colours (R7).
    Route::post('/dashboard/menu-items/{menuItem}/variants', [VariantController::class, 'options'])->middleware(['retail', 'module:variants'])->name('dashboard.menu-items.variants.options');
    Route::put('/dashboard/menu-items/{menuItem}/variants', [VariantController::class, 'saveAll'])->middleware(['retail', 'module:variants'])->name('dashboard.menu-items.variants.save-all');
    Route::put('/dashboard/menu-items/{menuItem}/variants/{variant}', [VariantController::class, 'update'])->middleware(['retail', 'module:variants'])->name('dashboard.menu-items.variants.update');
    Route::put('/dashboard/menu-items/{menuItem}/branch-prices', [BranchPriceController::class, 'update'])->name('dashboard.menu-items.branch-prices.update');
    Route::put('/dashboard/menu-items/{menuItem}/packs', [ProductPackController::class, 'saveAll'])->middleware('retail')->name('dashboard.menu-items.packs.save-all');
    Route::put('/dashboard/menu-items/{menuItem}/packs/{pack}', [ProductPackController::class, 'update'])->middleware('retail')->name('dashboard.menu-items.packs.update');
    Route::delete('/dashboard/menu-items/{menuItem}/packs/{pack}', [ProductPackController::class, 'destroy'])->middleware('retail')->name('dashboard.menu-items.packs.destroy');

    // Restaurants only (R1): the menu Time table and Modifiers.
    Route::get('/dashboard/menu-items/timetable', [MenuItemScheduleController::class, 'index'])->middleware('restaurant')->name('dashboard.menu-items.timetable');
    Route::post('/dashboard/menu-items/{menuItem}/schedule', [MenuItemScheduleController::class, 'update'])->middleware('restaurant')->name('dashboard.menu-items.schedule.update');
    Route::delete('/dashboard/menu-items/{menuItem}/schedule', [MenuItemScheduleController::class, 'destroy'])->middleware('restaurant')->name('dashboard.menu-items.schedule.destroy');

    Route::get('/dashboard/option-groups', [OptionGroupManagementController::class, 'index'])->middleware('restaurant')->name('dashboard.option-groups.index');
    Route::get('/dashboard/option-groups/create', [OptionGroupManagementController::class, 'create'])->middleware('restaurant')->name('dashboard.option-groups.create');
    Route::post('/dashboard/option-groups', [OptionGroupManagementController::class, 'store'])->middleware('restaurant')->name('dashboard.option-groups.store');
    Route::get('/dashboard/option-groups/{optionGroup}/edit', [OptionGroupManagementController::class, 'edit'])->middleware('restaurant')->name('dashboard.option-groups.edit');
    Route::put('/dashboard/option-groups/{optionGroup}', [OptionGroupManagementController::class, 'update'])->middleware('restaurant')->name('dashboard.option-groups.update');
    Route::post('/dashboard/option-groups/{optionGroup}/options', [OptionGroupManagementController::class, 'storeOption'])->middleware('restaurant')->name('dashboard.option-groups.options.store');
    Route::put('/dashboard/option-groups/{optionGroup}/options/{option}', [OptionGroupManagementController::class, 'updateOption'])->middleware('restaurant')->name('dashboard.option-groups.options.update');
    Route::delete('/dashboard/option-groups/{optionGroup}/options/{option}', [OptionGroupManagementController::class, 'destroyOption'])->middleware('restaurant')->name('dashboard.option-groups.options.destroy');
    Route::post('/dashboard/options/{option}/recipe', [RecipeManagementController::class, 'storeForOption'])->middleware('module:stock')->name('dashboard.options.recipe.store');
});

// Same `users` table as staff, but its own 'rider' guard (config/auth.php)
// — a separate path/entry point AND a separate guard, so a staff login and
// a rider login can be simultaneously active in the same browser instead
// of one overwriting the other's session.
Route::middleware(['guest:rider', 'module:delivery'])->prefix('rider')->name('rider.')->group(function () {
    Route::get('/login', [RiderAuthenticatedSessionController::class, 'create'])->name('login');
    // Same IP-wide ceiling as the staff login route (routes/auth.php) — its
    // own LoginRequest rate-limits per phone+IP, this catches a spray
    // across many different rider phone numbers from one IP.
    Route::post('/login', [RiderAuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:20,1');
});

// 'rider.seen' last — see MarkRiderSeen: what makes a rider "logged in" for
// assignment, only once they're through branch and password checks (and the
// Delivery module is on).
Route::middleware(['auth:rider', 'verified', 'branch', 'password.change_required', 'module:delivery', 'rider.seen'])->prefix('rider')->name('rider.')->group(function () {
    Route::get('/', [RiderDashboardController::class, 'index'])->name('dashboard');
    Route::get('/orders', [RiderDashboardController::class, 'data'])->name('orders.data');
    Route::get('/history', [RiderDeliveryHistoryController::class, 'index'])->name('history');
    Route::get('/profile', [RiderProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/logout', [RiderAuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::post('/orders/{order}/refund', [RiderRefundController::class, 'store'])->whereNumber('order')->middleware('throttle:10,1')->middleware('module:refunds')->name('refunds.store');
    Route::post('/refunds/{refund}/complete', [RiderRefundController::class, 'complete'])->whereNumber('refund')->middleware('module:refunds')->name('refunds.complete');
});

// auth:web,rider, not the bare 'auth' (default 'web' only) — /branches/select
// is the rider-branded branch switcher too (BranchSelectionController),
// reached by whichever of the two guards is actually authenticated for this
// request. /profile is staff-only in practice (riders have their own
// rider.profile.edit), but there's no harm sharing the same guard list here.
Route::middleware('auth:web,rider')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Each person's own Dark mode switch (2026-11-29), staff and riders alike.
    Route::put('/appearance', [AppearanceController::class, 'update'])->name('appearance.update');
    // Each person's display choice per screen: large tiles, small tiles or a list (2026-11-30).
    Route::put('/display-choices', [DisplayChoiceController::class, 'update'])->name('display-choices.update');

    Route::get('/branches/select', [BranchSelectionController::class, 'show'])->name('branches.select');
    Route::post('/branches/select', [BranchSelectionController::class, 'store'])->name('branches.select.store');
});

// auth:web,rider, not the bare 'auth' — these two are the only order actions
// a rider takes themselves (permissions.md: orders.advance_status "own
// only"), called from the rider dashboard's own JS against these exact
// route names. Left inside the staff-only 'auth' group above, a rider's
// own tap on "Arrived"/"Picked up"/"Delivered"/"Delivery failed" 401s,
// since that group resolves to the 'web' guard only. No staff.web_orders_check
// here — these are always POST/JSON calls, which that middleware already
// no-ops for.
Route::middleware(['auth:web,rider', 'verified', 'branch', 'password.change_required'])->group(function () {
    Route::post('/dashboard/orders/{order}/advance', [OrderActionController::class, 'advance'])->name('orders.advance');
    Route::post('/dashboard/orders/{order}/arrive', [OrderActionController::class, 'arrive'])->name('orders.arrive');

    // A rider files a damage report against the order they're carrying
    // from their own dashboard's modal (no order_id = staff's general,
    // not-order-specific report instead — DamageReportController::store()
    // branches on whether one was sent). photo() is here too since a
    // rider must be able to see their own submission back
    // (DamageReportPolicy::viewPhoto()), not just reviewers.
    Route::post('/dashboard/damage-reports', [DamageReportController::class, 'store'])->middleware('module:refunds')->name('dashboard.damage-reports.store');
    Route::get('/dashboard/damage-reports/{damageReport}/photo', [DamageReportController::class, 'photo'])->middleware('module:refunds')->name('dashboard.damage-reports.photo');
});

require __DIR__.'/auth.php';

// The branded 404 view (resources/views/errors/404.blade.php) needs
// session/auth — the customer layout's header checks @auth('customer')
// for the login/signup links. A completely unmatched URI bypasses the
// 'web' middleware group entirely by default (no session, no auth),
// which is why Route::fallback() exists: it's a real route within this
// same file, so it gets the full middleware stack like everything else
// here. Deliberately last in the file — a fallback only ever matches
// once every other route has already failed to.
Route::fallback(fn () => response()->view('errors.404', [], 404));
