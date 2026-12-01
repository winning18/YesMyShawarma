<?php

namespace App\Services\Navigation;

use App\Services\Settings\BusinessType;

/**
 * "← Back to …" on every inner page (owner, 2026-11-30): a page opened from
 * a list links back to that list, always the same place, even after saving.
 * Drawn by the app layout above the page heading. Pages that already had
 * their own back link at the top (Website content's pages, the market list,
 * an order) keep theirs and aren't listed.
 */
class BackLinks
{
    public function __construct(private readonly BusinessType $type) {}

    /** @return array{0: string, 1: string}|null [url, label] */
    public function for(?string $routeName): ?array
    {
        if ($routeName === null) {
            return null;
        }
        $products = $this->type->isRestaurant() ? __('Menu') : __('Products');

        $map = [
            'dashboard.menu-items.create' => ['dashboard.menu-items.index', $products],
            'dashboard.menu-items.edit' => ['dashboard.menu-items.index', $products],
            'dashboard.products.import' => ['dashboard.menu-items.index', $products],
            'dashboard.categories.create' => ['dashboard.categories.index', __('Categories')],
            'dashboard.categories.edit' => ['dashboard.categories.index', __('Categories')],
            'dashboard.option-groups.create' => ['dashboard.option-groups.index', __('Modifiers')],
            'dashboard.option-groups.edit' => ['dashboard.option-groups.index', __('Modifiers')],
            'dashboard.inventory.history' => ['dashboard.inventory.index', __('Stock levels')],
            'dashboard.inventory.serials.index' => ['dashboard.inventory.index', __('Stock levels')],
            'dashboard.inventory.all-branches' => ['dashboard.inventory.index', __('Stock levels')],
            'dashboard.inventory.purchase-orders.create' => ['dashboard.inventory.purchase-orders.index', __('Purchase orders')],
            'dashboard.inventory.purchase-orders.show' => ['dashboard.inventory.purchase-orders.index', __('Purchase orders')],
            'dashboard.inventory.suppliers.create' => ['dashboard.inventory.suppliers.index', __('Suppliers')],
            'dashboard.inventory.suppliers.edit' => ['dashboard.inventory.suppliers.index', __('Suppliers')],
            'dashboard.inventory.counts.show' => ['dashboard.inventory.counts.index', __('Stock counts')],
            'dashboard.inventory.transfers.create' => ['dashboard.inventory.transfers.index', __('Transfers')],
            'dashboard.inventory.transfers.show' => ['dashboard.inventory.transfers.index', __('Transfers')],
            'dashboard.stock.create' => ['dashboard.stock.index', __('Stock')],
            'dashboard.stock.edit' => ['dashboard.stock.index', __('Stock')],
            'dashboard.staff-members.create' => ['dashboard.staff-members.index', __('Staff members')],
            'dashboard.staff-members.edit' => ['dashboard.staff-members.index', __('Staff members')],
            'dashboard.branches.create' => ['dashboard.branches.index', __('Branches')],
            'dashboard.branches.edit' => ['dashboard.branches.index', __('Branches')],
            'dashboard.promotions.create' => ['dashboard.promotions.index', __('Promotions')],
            'dashboard.promotions.edit' => ['dashboard.promotions.index', __('Promotions')],
            'dashboard.users.create' => ['dashboard.users.index', __('Users')],
            'dashboard.users.edit' => ['dashboard.users.index', __('Users')],
            'dashboard.credit.create' => ['dashboard.credit.index', __('Customer credit')],
            'dashboard.credit.show' => ['dashboard.credit.index', __('Customer credit')],
            'dashboard.insurance.claims.show' => ['dashboard.insurance.claims.index', __('Claims')],
            'dashboard.insurance.payers.create' => ['dashboard.insurance.payers.index', __('Schemes and prices')],
            'dashboard.insurance.payers.edit' => ['dashboard.insurance.payers.index', __('Schemes and prices')],
            'dashboard.tables.show' => ['dashboard.tables.index', __('Tables')],
            'dashboard.help.show' => ['dashboard.help.index', __('Help')],
        ];

        if (! isset($map[$routeName]) || ! \Route::has($map[$routeName][0])) {
            return null;
        }

        return [route($map[$routeName][0]), $map[$routeName][1]];
    }
}
