<?php

namespace App\Services\Setup;

use App\Models\Branch;
use App\Models\FaqItem;
use App\Models\MenuItem;
use App\Models\SitePage;
use App\Models\User;
use App\Services\Content\WebsiteThemeService;
use App\Services\Menu\BranchPriceService;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessProfile;
use App\Services\Settings\BusinessType;
use App\Services\Settings\SettingsService;
use App\Services\Users\AppearanceService;
use App\Services\Users\UserManagementService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fills in a fresh install for a new Express POS client (step 10, the
 * `expresspos:new-client` command): the business name, its first branch,
 * the owner's account, Solusys Digital's support account, and the modules
 * it starts with. Every other module stays off (CLAUDE.md product rule 3).
 *
 * Only ever on an empty install — never on Yes My Shawarma or a client
 * already set up. Nothing here is any one business's: it's all input.
 */
class ClientSetupService
{
    /**
     * Marks an install set up by this command. Data migrations that copy
     * Yes My Shawarma's values in ("if the install has orders…") must skip
     * an install with this setting (CLAUDE.md product rule 5), or a
     * client's install would get Yes My Shawarma's values once it has
     * orders of its own.
     */
    public const SETUP_MARKER = 'client_setup_at';

    public function __construct(
        private readonly UserManagementService $users,
        private readonly ModuleService $modules,
        private readonly SettingsService $settings,
    ) {}

    public function isFreshInstall(): bool
    {
        return ! Branch::exists() && ! User::exists() && ! DB::table('orders')->exists();
    }

    /**
     * @param  array{business: string, brand: array{primary: string, accent: string, background: string, logo: string}, branch: array{name: string, phone: string, address: string, lat: float, lng: float, opens_at: string, closes_at: string}, owner: array{name: string, email: string, phone: ?string}, support_email: ?string, modules: list<string>, theme?: string, type?: string, appearance?: string, branch_prices?: bool}  $input
     * @return array{branch: Branch, owner: array{user: User, temporary_password: string}, support: ?array{user: User, temporary_password: string}}
     */
    public function setUp(array $input): array
    {
        if (! $this->isFreshInstall()) {
            throw new RuntimeException('This install already has branches, users or orders. New-client setup only runs on an empty install.');
        }

        $unknown = array_diff($input['modules'], array_keys(ModuleService::MODULES));
        if ($unknown !== []) {
            throw new RuntimeException('Unknown module(s): '.implode(', ', $unknown).'.');
        }

        // Restaurant, pharmacy or shop (R1, 2026-11-25): set once, here.
        $type = $input['type'] ?? BusinessType::RESTAURANT;
        if (! isset(BusinessType::TYPES[$type])) {
            throw new RuntimeException("Unknown business type {$type}. Use restaurant, pharmacy or shop.");
        }
        $notForType = array_filter($input['modules'], fn (string $module) => ! BusinessType::typeAllowsModule($type, $module));
        if ($notForType !== []) {
            throw new RuntimeException('Not for a '.strtolower(BusinessType::TYPES[$type]).': '.implode(', ', $notForType).'. Leave '.(count($notForType) === 1 ? 'it' : 'them').' off for this kind of business.');
        }

        Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        return DB::transaction(function () use ($input, $type) {
            $this->settings->set(self::SETUP_MARKER, now()->toIso8601String());
            app(BusinessType::class)->set($type);
            $this->settings->set('business_name', trim($input['business']));
            // The business's own colours and logo (required, owner 2026-11-24).
            $profile = app(BusinessProfile::class);
            $profile->setBrandColours($input['brand']['primary'], $input['brand']['accent'], $input['brand']['background'] ?? null);
            $profile->setLogoFromFile($input['brand']['logo']);

            $branch = Branch::create([
                ...$input['branch'],
                'slug' => Str::slug($input['branch']['name']) ?: 'main',
                'is_accepting_orders' => true,
                'is_active' => true,
            ]);
            $branch->menuItems()->attach(MenuItem::pluck('id'), ['is_available' => true]);
            $this->settings->set('business_main_branch_id', (string) $branch->id);

            // Every module stored, on or off, so nothing depends on the
            // install's default.
            foreach (array_keys(ModuleService::MODULES) as $module) {
                $this->modules->set($module, in_array($module, $input['modules'], true));
            }

            // A website starts with an About page and FAQ in the business's name (2026-11-24).
            if (in_array(ModuleService::WEBSITE, $input['modules'], true)) {
                $this->seedWebsiteStarter(trim($input['business']), $type);
            }
            // The website's look (2026-11-24): chosen at onboarding, Classic unless said otherwise.
            app(WebsiteThemeService::class)->set($input['theme'] ?? WebsiteThemeService::DEFAULT);
            // The staff app's look (dark mode, 2026-11-29): chosen at onboarding, light unless said otherwise.
            app(AppearanceService::class)->setBusinessDefault($input['appearance'] ?? AppearanceService::LIGHT);
            // Whether branches have different prices (owner, 2026-11-30); changeable in Settings.
            if ($input['branch_prices'] ?? false) {
                app(BranchPriceService::class)->setEnabled(true);
            }

            $owner = $this->users->create(['name' => $input['owner']['name'], 'email' => $input['owner']['email'], 'phone' => $input['owner']['phone'] ?? null], 'owner', $branch->id);

            $support = null;
            if (($input['support_email'] ?? null) && strcasecmp($input['support_email'], $input['owner']['email']) !== 0) {
                $support = $this->users->create(['name' => 'Solusys Digital Support', 'email' => $input['support_email']], 'owner', $branch->id);
            }

            return ['branch' => $branch, 'owner' => $owner, 'support' => $support];
        });
    }

    private function seedWebsiteStarter(string $business, string $type): void
    {
        // A restaurant's text is the original; a pharmacy and a shop have their own (R1).
        $starter = require database_path($type === BusinessType::RESTAURANT ? 'seeders/data/site_content_starter.php' : "seeders/data/site_content_starter_{$type}.php");
        $fill = fn (string $text) => str_replace(':name', $business, $text);

        SitePage::updateOrCreate(['slug' => 'about'], ['body' => $fill($starter['about'])]);
        foreach ($starter['faq'] as $i => [$question, $answer]) {
            FaqItem::create(['question' => $fill($question), 'answer' => $fill($answer), 'sort_order' => $i + 1]);
        }
    }
}
