<?php

namespace App\Services\Navigation;

use App\Models\User;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use App\Services\Users\PageAccessService;
use Illuminate\Support\Facades\Gate;

/**
 * Products, Stock and Settings as one sidebar link each with tabs on their
 * pages, like Reports and invoices (owner, 2026-11-30). Each section's tabs
 * are listed once here, in the sidebar's old order: the sidebar link opens
 * the first one this person may see, and the app layout draws the tab strip
 * on every page of the section. A tab shows only to someone allowed it and
 * with its module on, exactly as its old sidebar link did.
 */
class SectionTabs
{
    public function __construct(
        private readonly ModuleService $modules,
        private readonly BusinessType $type,
        private readonly PageAccessService $pages,
    ) {}

    /**
     * @return array<string, array{label: string, tabs: list<array{label: string, route: string, active: list<string>, show: bool}>}>
     */
    public function sections(?User $user): array
    {
        $page = fn (string ...$p) => $user !== null && collect($p)->contains(fn ($x) => $this->pages->canSee($user, $x));
        $can = fn (string $ability) => $user !== null && Gate::forUser($user)->allows($ability);
        $on = fn (string $module) => $this->modules->enabled($module);
        $restaurant = $this->type->isRestaurant();

        return [
            'products' => [
                'label' => $restaurant ? __('Menu Editor') : __('Products'),
                'tabs' => [
                    ['label' => $restaurant ? __('Menu') : __('Products'), 'route' => 'dashboard.menu-items.index', 'active' => ['dashboard.menu-items.index', 'dashboard.menu-items.create', 'dashboard.menu-items.edit', 'dashboard.products.import*'], 'show' => $page('menu')],
                    ['label' => __('Categories'), 'route' => 'dashboard.categories.index', 'active' => ['dashboard.categories.*'], 'show' => $page('menu')],
                    ['label' => __('Modifiers'), 'route' => 'dashboard.option-groups.index', 'active' => ['dashboard.option-groups.*'], 'show' => $restaurant && $page('menu')],
                    ['label' => __('Item availability'), 'route' => 'dashboard.menu-items.availability', 'active' => ['dashboard.menu-items.availability'], 'show' => $page('availability')],
                    ['label' => __('Time table'), 'route' => 'dashboard.menu-items.timetable', 'active' => ['dashboard.menu-items.timetable'], 'show' => $restaurant && $page('menu')],
                ],
            ],
            'stock' => [
                'label' => __('Stock'),
                'tabs' => $restaurant ? [] : [
                    ['label' => __('Stock levels'), 'route' => 'dashboard.inventory.index', 'active' => ['dashboard.inventory.index', 'dashboard.inventory.history', 'dashboard.inventory.all-branches'], 'show' => $page('stock')],
                    ['label' => __('Purchase orders'), 'route' => 'dashboard.inventory.purchase-orders.index', 'active' => ['dashboard.inventory.purchase-orders.*'], 'show' => $page('stock')],
                    ['label' => __('Suppliers'), 'route' => 'dashboard.inventory.suppliers.index', 'active' => ['dashboard.inventory.suppliers.*'], 'show' => $page('stock')],
                    ['label' => __('Stock counts'), 'route' => 'dashboard.inventory.counts.index', 'active' => ['dashboard.inventory.counts.*'], 'show' => $page('stock')],
                    ['label' => __('Transfers'), 'route' => 'dashboard.inventory.transfers.index', 'active' => ['dashboard.inventory.transfers.*'], 'show' => $page('stock')],
                    ['label' => __('Stock reports'), 'route' => 'dashboard.inventory.reports', 'active' => ['dashboard.inventory.reports'], 'show' => $page('stock')],
                    ['label' => __('Expiry'), 'route' => 'dashboard.inventory.expiry', 'active' => ['dashboard.inventory.expiry'], 'show' => $page('stock')],
                    ['label' => __('Controlled drugs register'), 'route' => 'dashboard.inventory.register', 'active' => ['dashboard.inventory.register'], 'show' => $this->type->current() === BusinessType::PHARMACY && $page('stock')],
                ],
            ],
            'settings' => [
                'label' => __('Settings'),
                'tabs' => [
                    ['label' => __('Business profile'), 'route' => 'dashboard.business-profile.edit', 'active' => ['dashboard.business-profile.*'], 'show' => $can('business.manage')],
                    ['label' => __('Modules'), 'route' => 'dashboard.modules.edit', 'active' => ['dashboard.modules.*'], 'show' => $can('business.manage')],
                    ['label' => __('Tax'), 'route' => 'dashboard.tax.edit', 'active' => ['dashboard.tax.*'], 'show' => $can('business.manage') && $on(ModuleService::TAX)],
                    ['label' => __('Website content'), 'route' => 'dashboard.site-pages.index', 'active' => ['dashboard.site-pages.*', 'dashboard.faq-items.*', 'dashboard.home-strips.*'], 'show' => $on(ModuleService::WEBSITE) && $can('content.manage')],
                    ['label' => __('Counters'), 'route' => 'dashboard.counters.index', 'active' => ['dashboard.counters.*'], 'show' => $can('settings.manage')],
                    ['label' => __('Printers'), 'route' => 'dashboard.printers.index', 'active' => ['dashboard.printers.*'], 'show' => $can('settings.manage')],
                    ['label' => __('General'), 'route' => 'dashboard.settings.index', 'active' => ['dashboard.settings.*'], 'show' => $can('settings.manage')],
                    ['label' => __('Staff members'), 'route' => 'dashboard.staff-members.index', 'active' => ['dashboard.staff-members.*'], 'show' => $on(ModuleService::WEBSITE) && $can('settings.manage')],
                ],
            ],
        ];
    }

    /** @return list<array{label: string, route: string, active: list<string>, show: bool}> the tabs this person sees */
    public function visible(string $section, ?User $user): array
    {
        return array_values(array_filter($this->sections($user)[$section]['tabs'] ?? [], fn ($t) => $t['show']));
    }

    /** The first tab's address, for the sidebar link; null when none is open to this person. */
    public function firstUrl(string $section, ?User $user): ?string
    {
        $first = $this->visible($section, $user)[0] ?? null;

        return $first ? route($first['route']) : null;
    }

    /** Which section the current page belongs to, if any. */
    public function current(?string $routeName, ?User $user): ?string
    {
        if ($routeName === null) {
            return null;
        }
        foreach ($this->sections($user) as $key => $section) {
            foreach ($section['tabs'] as $tab) {
                if (request()->routeIs(...$tab['active'])) {
                    return $key;
                }
            }
        }

        return null;
    }
}
