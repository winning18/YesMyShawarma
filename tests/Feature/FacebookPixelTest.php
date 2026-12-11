<?php

namespace Tests\Feature;

use App\Jobs\SendFacebookConversionEvent;
use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Marketing\FacebookPixel;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Facebook Pixel and Conversions API (the facebook_pixel module, owner
 * 2026-12-11): only after the customer accepts cookies, customer pages only,
 * a pharmacy sends visits and order totals only.
 */
class FacebookPixelTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private MenuItem $wrap;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->branch = Branch::create([
            'name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A',
            'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59',
        ]);
        $category = Category::create(['name' => 'Wraps', 'slug' => 'wraps']);
        $this->wrap = MenuItem::create(['category_id' => $category->id, 'name' => 'Chicken Wrap', 'slug' => 'chicken-wrap', 'base_price' => 5000]);
        $this->branch->menuItems()->attach($this->wrap->id, ['is_available' => true]);

        app(FacebookPixel::class)->setPixelId('1234567890');
        config(['services.facebook.capi_token' => 'test-token']);
    }

    private function accepted(): static
    {
        return $this->withCookie('cookie_consent', 'accept');
    }

    private function addToCart(): void
    {
        $this->post(route('cart.add'), ['branch_id' => $this->branch->id, 'menu_item_id' => $this->wrap->id, 'quantity' => 2, 'option_ids' => []]);
    }

    private function placeCashOrder(): Order
    {
        $this->addToCart();
        $this->post(route('checkout.store'), ['name' => 'Ama', 'phone' => '0241111111', 'payment_method' => 'cash']);

        return Order::firstOrFail();
    }

    public function test_nothing_loads_until_the_customer_accepts_cookies(): void
    {
        $this->get(route('home'))->assertDontSee('fbevents.js');
        $this->withCookie('cookie_consent', 'decline')->get(route('home'))->assertDontSee('fbevents.js');

        $this->accepted()->get(route('home'))->assertSee('fbevents.js')->assertSee('1234567890');
        Queue::assertNothingPushed(); // page visits are the browser's alone
    }

    public function test_switched_off_or_without_a_pixel_id_nothing_loads_and_the_security_policy_stays_strict(): void
    {
        app(ModuleService::class)->set(ModuleService::FACEBOOK_PIXEL, false);
        $off = $this->accepted()->get(route('home'));
        $off->assertDontSee('fbevents.js');
        $this->assertStringNotContainsString('facebook', $off->headers->get('Content-Security-Policy'));

        app(ModuleService::class)->set(ModuleService::FACEBOOK_PIXEL, true);
        $this->assertStringContainsString('https://connect.facebook.net', $this->accepted()->get(route('home'))->headers->get('Content-Security-Policy'));

        app(FacebookPixel::class)->setPixelId(null);
        $this->accepted()->get(route('home'))->assertDontSee('fbevents.js');
        $this->assertNotNull(app(ModuleService::class)->missingSetup(ModuleService::FACEBOOK_PIXEL));
    }

    public function test_never_on_staff_pages(): void
    {
        $this->accepted()->get(route('login'))->assertDontSee('fbevents.js');
    }

    public function test_viewing_an_item_adding_it_and_checking_out_are_sent_from_browser_and_server(): void
    {
        $this->accepted()->get(route('menu.show', $this->wrap))->assertSee('ViewContent');
        $this->accepted();
        $this->addToCart();
        $this->accepted()->get(route('cart.show'))->assertSee('AddToCart');
        $this->accepted()->get(route('checkout.show'))->assertSee('InitiateCheckout');

        foreach (['ViewContent', 'AddToCart', 'InitiateCheckout'] as $event) {
            Queue::assertPushed(SendFacebookConversionEvent::class, fn ($job) => $job->event['event_name'] === $event && $job->pixelId === '1234567890');
        }
    }

    public function test_a_completed_order_is_sent_once_with_hashed_contact_details(): void
    {
        $this->accepted();
        $order = $this->placeCashOrder();

        $page = $this->accepted()->get(route('checkout.confirmation', $order));
        $page->assertSee('Purchase')->assertSee('order-'.$order->id);
        $this->accepted()->get(route('checkout.confirmation', $order))->assertDontSee('order-'.$order->id);

        $purchases = Queue::pushed(SendFacebookConversionEvent::class, fn ($job) => $job->event['event_name'] === 'Purchase');
        $this->assertCount(1, $purchases);
        $event = $purchases->first()->event;
        $this->assertSame('order-'.$order->id, $event['event_id']);
        $this->assertSame(100.0, $event['custom_data']['value']);
        $this->assertSame('GHS', $event['custom_data']['currency']);
        $this->assertSame([hash('sha256', '233241111111')], $event['user_data']['ph']);
        $this->assertStringNotContainsString('0241111111', json_encode($event));
    }

    public function test_without_the_server_key_only_the_browser_pixel_runs(): void
    {
        config(['services.facebook.capi_token' => null]);

        $this->accepted()->get(route('menu.show', $this->wrap))->assertSee('ViewContent');
        Queue::assertNothingPushed();
    }

    public function test_a_pharmacy_sends_visits_and_order_totals_only(): void
    {
        app(BusinessType::class)->set(BusinessType::PHARMACY);

        $this->accepted()->get(route('menu.show', $this->wrap))->assertDontSee('ViewContent');
        $this->accepted()->get(route('checkout.show'));
        $this->accepted();
        $order = $this->placeCashOrder();
        $this->accepted()->get(route('checkout.confirmation', $order))->assertSee('Purchase')->assertDontSee('Chicken Wrap", ');

        $events = Queue::pushed(SendFacebookConversionEvent::class)->map(fn ($job) => $job->event['event_name'])->all();
        $this->assertSame(['Purchase'], $events);
        $purchase = Queue::pushed(SendFacebookConversionEvent::class)->first()->event['custom_data'];
        $this->assertSame(['value', 'currency'], array_keys($purchase));
    }

    public function test_the_owner_sets_the_pixel_id_in_business_profile(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $owner->assignRole('owner');
        $base = ['name' => 'Mama Put', 'primary_colour' => '#0b7a3a', 'accent_colour' => '#fcd116', 'background_colour' => '#000000'];

        $this->actingAs($owner)->get(route('dashboard.business-profile.edit'))->assertSee('Facebook Pixel ID');
        $this->actingAs($owner)->put(route('dashboard.business-profile.update'), [...$base, 'facebook_pixel_id' => 'not-a-number'])
            ->assertSessionHasErrors('facebook_pixel_id');
        $this->actingAs($owner)->put(route('dashboard.business-profile.update'), [...$base, 'facebook_pixel_id' => '987654321012']);
        $this->assertSame('987654321012', app(FacebookPixel::class)->pixelId());

        // Switched off, the field is gone and a save leaves the ID alone.
        app(ModuleService::class)->set(ModuleService::FACEBOOK_PIXEL, false);
        $this->actingAs($owner)->get(route('dashboard.business-profile.edit'))->assertDontSee('Facebook Pixel ID');
        $this->actingAs($owner)->put(route('dashboard.business-profile.update'), $base);
        $this->assertSame('987654321012', app(FacebookPixel::class)->pixelId());
    }

    public function test_the_cookie_policy_mentions_facebook_only_while_the_module_is_on(): void
    {
        \App\Models\SitePage::create(['slug' => 'cookies', 'title' => 'Cookies', 'body' => 'We use cookies.']);

        $this->get(route('policy.cookies'))->assertSee('Facebook Pixel');
        app(ModuleService::class)->set(ModuleService::FACEBOOK_PIXEL, false);
        $this->get(route('policy.cookies'))->assertDontSee('Facebook Pixel');
    }
}
