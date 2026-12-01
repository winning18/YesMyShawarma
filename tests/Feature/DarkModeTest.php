<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Services\Settings\BusinessProfile;
use App\Services\Settings\SettingsService;
use App\Services\Users\AppearanceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Dark mode (owner-approved 2026-11-29; AppearanceService): the business's
 * default look, chosen at onboarding or in Business profile, and each
 * person's own switch, which follows them on every device.
 */
class DarkModeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $owner;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->branch = Branch::create(['name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A', 'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '00:00', 'closes_at' => '23:59', 'is_active' => true]);
        $this->owner = $this->make('owner');
        $this->cashier = $this->make('staff');
    }

    private function make(string $role): User
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $user = User::factory()->create(['current_branch_id' => $this->branch->id]);
        $user->assignRole($role);

        return $user;
    }

    private function page(User $user)
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);

        return $this->actingAs($user)->withSession(['current_branch_id' => $this->branch->id])->get(route('dashboard.reports.index'))->assertOk();
    }

    private function isDark($response): bool
    {
        return (bool) preg_match('/<html[^>]*class="dark"/', $response->getContent());
    }

    public function test_everyone_from_before_stays_light(): void
    {
        $this->assertFalse($this->isDark($this->page($this->cashier)));
        $this->assertNull(app(SettingsService::class)->get(SettingsService::APPEARANCE));
        $this->page($this->cashier)->assertSee(route('appearance.update'), false)->assertSee('Switch to dark mode');
    }

    public function test_a_person_switches_dark_mode_for_themselves_only(): void
    {
        $this->actingAs($this->cashier)->put(route('appearance.update'), ['dark' => '1'])->assertRedirect();

        $this->assertSame('dark', $this->cashier->fresh()->appearance);
        $this->assertTrue($this->isDark($this->page($this->cashier->fresh())));
        $this->assertFalse($this->isDark($this->page($this->owner)), 'nobody else changes');

        $this->actingAs($this->cashier)->put(route('appearance.update'), ['dark' => '0']);
        $this->assertNull($this->cashier->fresh()->appearance, 'back to the business\'s look: nothing kept');
    }

    public function test_the_business_default_applies_until_someone_chooses_otherwise(): void
    {
        app(AppearanceService::class)->setBusinessDefault('dark');
        $this->cashier->forceFill(['appearance' => 'light'])->save();

        $this->assertTrue($this->isDark($this->page($this->owner)));
        $this->assertFalse($this->isDark($this->page($this->cashier->fresh())));
    }

    public function test_the_owner_sets_the_default_in_business_profile(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->branch->id);
        $profile = app(BusinessProfile::class);
        $base = ['name' => 'Mama Put', 'primary_colour' => '#0b7a3a', 'accent_colour' => '#fcd116', 'background_colour' => '#000000'];
        $as = fn (User $u) => $this->actingAs($u)->withSession(['current_branch_id' => $this->branch->id]);

        $as($this->owner)->get(route('dashboard.business-profile.edit'))->assertOk()->assertSee('Look of the staff app');
        $as($this->owner)->put(route('dashboard.business-profile.update'), [...$base, 'appearance' => 'blue'])->assertSessionHasErrors('appearance');
        $as($this->owner)->put(route('dashboard.business-profile.update'), [...$base, 'appearance' => 'dark'])->assertSessionHasNoErrors();

        $this->assertSame('dark', app(AppearanceService::class)->businessDefault());
        $as($this->cashier)->put(route('dashboard.business-profile.update'), [...$base, 'appearance' => 'light'])->assertForbidden();
        $this->assertSame('dark', app(AppearanceService::class)->businessDefault());
        $this->assertStringContainsString('--brand-primary-text-dark', implode(',', array_keys($profile->cssVariables())));
    }

    public function test_riders_have_the_switch_too(): void
    {
        $rider = $this->make('rider');
        $this->actingAs($rider, 'rider')->put(route('appearance.update'), ['dark' => '1'])->assertRedirect();

        $response = $this->actingAs($rider->fresh(), 'rider')->get(route('rider.profile.edit'))->assertOk();
        $this->assertTrue($this->isDark($response));
    }

    public function test_the_sign_in_page_and_printouts_stay_light(): void
    {
        app(AppearanceService::class)->setBusinessDefault('dark');

        $this->assertFalse($this->isDark($this->get(route('login'))));
    }

    public function test_guests_cant_switch(): void
    {
        $this->put(route('appearance.update'), ['dark' => '1'])->assertRedirect(route('login'));
    }

    public function test_onboarding_chooses_the_look(): void
    {
        Storage::fake('public');
        $path = sys_get_temp_dir().'/expresspos-logo-test.png';
        if (! is_file($path)) {
            imagepng(imagecreatetruecolor(40, 20), $path);
        }
        // A fresh install: the command refuses one with branches or users.
        User::query()->delete();
        Branch::query()->delete();
        $options = ['--business' => 'Mama Put', '--branch' => 'Osu', '--branch-phone' => '+233241112222', '--address' => 'Osu', '--lat' => '5.5', '--lng' => '-0.2', '--owner-name' => 'Akosua', '--owner-email' => 'akosua@example.test', '--modules' => '', '--primary-colour' => '#0b7a3a', '--accent-colour' => '#fcd116', '--background-colour' => '#000000', '--logo' => $path, '--no-interaction' => true];

        $this->artisan('expresspos:new-client', [...$options, '--appearance' => 'purple'])->assertFailed();
        $this->assertFalse(Branch::exists());

        $this->artisan('expresspos:new-client', [...$options, '--appearance' => 'dark'])->assertSuccessful();
        $this->assertSame('dark', app(AppearanceService::class)->businessDefault());
    }
}
