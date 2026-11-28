<?php

namespace App\Services\Users;

use App\Models\User;
use App\Models\UserPageAccess;
use App\Services\Branches\BranchContext;
use App\Services\Modules\ModuleService;
use App\Services\Settings\BusinessType;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pages per user (owner-approved 2026-11-28). Owners and managers tick which
 * sidebar pages each person has. A role still gives its pages; a tick only
 * records a difference (user_page_access), so nobody's access changes until
 * someone ticks:
 *
 * - removed: the page leaves their sidebar and its addresses answer 403
 *   (EnsurePageAllowed);
 * - added: it joins their sidebar, and its permissions are theirs on that
 *   page's own addresses only (Gate::before, AppServiceProvider) — adding
 *   the Market list for a cashier opens the Market list, nothing else that
 *   happens to share a permission with it.
 *
 * The same at every branch. Dashboard, Help, Switch branch, Users, Branches
 * and the Settings pages are never ticked: everyone keeps the first three,
 * and the rest stay with the owner and managers.
 */
class PageAccessService
{
    /**
     * Each page a tick can control. `routes`: its addresses (route-name
     * patterns; the first page to match a route owns it, so the narrower
     * page comes first). `role`: any of these and the role gives it (none:
     * everyone). `grant`: what a tick adds, on its addresses only.
     * `modules`: any of these on, `types`: one of these business types.
     */
    public const PAGES = [
        'order_history' => ['label' => 'Order History', 'routes' => ['dashboard.orders.history*'], 'role' => [], 'grant' => []],
        'rider_cashup' => ['label' => 'Rider cash-up', 'routes' => ['dashboard.rider-cashups.*'], 'role' => ['delivery_fees.collect'], 'grant' => ['delivery_fees.collect'], 'modules' => ['delivery']],
        'availability' => ['label' => 'Item availability', 'routes' => ['dashboard.menu-items.availability', 'dashboard.menu-items.toggle-availability'], 'role' => ['menu.toggle_availability'], 'grant' => ['menu.toggle_availability']],
        'menu' => ['label' => 'Menu Editor', 'routes' => ['dashboard.menu-items.*', 'dashboard.products.*', 'dashboard.categories.*', 'dashboard.option-groups.*'], 'role' => ['menu.edit_content'], 'grant' => ['menu.edit_content']],
        'hero_slider' => ['label' => 'Hero Slider', 'routes' => ['dashboard.hero-slider.*'], 'role' => ['menu.edit_content'], 'grant' => ['menu.edit_content'], 'modules' => ['website']],
        'promotions' => ['label' => 'Promotions', 'routes' => ['dashboard.promotions.*'], 'role' => ['promotions.manage'], 'grant' => ['promotions.manage'], 'modules' => ['promotions']],
        'customers' => ['label' => 'Customers', 'routes' => ['dashboard.customers.*'], 'role' => ['customers.view'], 'grant' => ['customers.view']],
        'reviews' => ['label' => 'Reviews', 'routes' => ['dashboard.reviews.*'], 'role' => ['reviews.moderate'], 'grant' => ['reviews.moderate'], 'modules' => ['reviews']],
        'reports' => ['label' => 'Reports and invoices', 'routes' => ['dashboard.reports.*'], 'role' => ['reports.view_operational'], 'grant' => ['reports.view_operational']],
        'refunds' => ['label' => 'Refunds', 'routes' => ['dashboard.refunds.*'], 'role' => ['orders.refund', 'orders.refund_request'], 'grant' => ['orders.refund_request'], 'modules' => ['refunds']],
        'damage_reports' => ['label' => 'Damage Reports', 'routes' => ['dashboard.damage-reports.*'], 'role' => ['damage_reports.file', 'damage_reports.review'], 'grant' => ['damage_reports.file'], 'modules' => ['refunds']],
        'freebies' => ['label' => 'Freebies & rewards', 'routes' => ['dashboard.freebies.*'], 'role' => ['freebies.approve'], 'grant' => ['freebies.approve'], 'modules' => ['freebies', 'whatsapp_reward']],
        'market_list' => ['label' => 'Market list', 'routes' => ['dashboard.market-lists.*'], 'role' => ['market_lists.record', 'market_lists.approve'], 'grant' => ['market_lists.record'], 'modules' => ['market_list']],
        'working_hours' => ['label' => 'Working Hours', 'routes' => ['dashboard.working-hours.*'], 'role' => ['reports.view_financial'], 'grant' => ['reports.view_financial']],
        'customer_credit' => ['label' => 'Customer credit', 'routes' => ['dashboard.credit.*'], 'role' => ['orders.refund'], 'grant' => ['orders.refund'], 'modules' => ['customer_credit']],
        'warranty' => ['label' => 'Warranty look-up', 'routes' => ['dashboard.inventory.serials.lookup'], 'role' => ['orders.create'], 'grant' => ['orders.create'], 'modules' => ['serials']],
        'claims' => ['label' => 'Claims', 'routes' => ['dashboard.insurance.*'], 'role' => ['orders.refund'], 'grant' => ['orders.refund'], 'types' => [BusinessType::PHARMACY]],
        'stock' => ['label' => 'Stock', 'routes' => ['dashboard.inventory.*', 'dashboard.stock.*'], 'role' => ['stock.manage'], 'grant' => ['stock.manage']],
    ];

    /**
     * A new staff member's pages (owner, 2026-11-28), with Dashboard and
     * Help: anything else their role gives starts taken away, for a manager
     * to tick. Staff from before keep everything their role gives.
     */
    public const NEW_STAFF_PAGES = ['order_history', 'refunds', 'availability', 'reports', 'rider_cashup'];

    /** @var array<int, array<string, bool>> each user's ticks, read once a request */
    private array $overrides = [];

    /** @var array<string, ?string> route name => page */
    private array $routePages = [];

    /** @return array<string, array<string, mixed>> the pages this business has (modules on, its type) */
    public function pages(): array
    {
        $modules = app(ModuleService::class);
        $type = app(BusinessType::class);

        return array_filter(self::PAGES, function (array $page, string $key) use ($modules, $type) {
            if (isset($page['modules']) && ! collect($page['modules'])->contains(fn ($m) => $modules->enabled($m))) {
                return false;
            }
            if (isset($page['types']) && ! in_array($type->current(), $page['types'], true)) {
                return false;
            }

            // Stock: a pharmacy's or shop's Stock menu, or a restaurant's with the module.
            return $key !== 'stock' || ! $type->isRestaurant() || $modules->enabled(ModuleService::STOCK);
        }, ARRAY_FILTER_USE_BOTH);
    }

    public function pageForRoute(?string $routeName): ?string
    {
        if ($routeName === null) {
            return null;
        }

        return $this->routePages[$routeName] ??= collect(self::PAGES)
            ->search(fn (array $page) => Str::is($page['routes'], $routeName)) ?: null;
    }

    /** @return array<string, bool> page => added (true) or taken away (false) */
    public function overridesFor(User $user): array
    {
        return $this->overrides[$user->id] ??= UserPageAccess::where('user_id', $user->id)->pluck('allowed', 'page')->map(fn ($v) => (bool) $v)->all();
    }

    /** What the role alone gives, at the branch in use. */
    public function roleAllows(User $user, string $page): bool
    {
        $abilities = self::PAGES[$page]['role'] ?? [];

        return $abilities === [] || $user->canAny($abilities);
    }

    /** In this user's sidebar. */
    public function canSee(User $user, string $page): bool
    {
        return $this->overridesFor($user)[$page] ?? $this->roleAllows($user, $page);
    }

    /** A page taken away from this user owns this address. */
    public function blocks(User $user, ?string $routeName): bool
    {
        $page = $this->pageForRoute($routeName);

        return $page !== null && ($this->overridesFor($user)[$page] ?? null) === false;
    }

    /** A page added for this user owns this address and needs this ability. */
    public function grants(User $user, string $ability, ?string $routeName): bool
    {
        $overrides = $this->overridesFor($user);
        if (! in_array(true, $overrides, true)) {
            return false;
        }
        $page = $this->pageForRoute($routeName);

        return $page !== null && ($overrides[$page] ?? null) === true && in_array($ability, self::PAGES[$page]['grant'], true);
    }

    /**
     * Who may tick whose pages: the owner anyone but an owner or a rider;
     * a manager or general manager the staff of a branch they manage. Never
     * their own.
     */
    public function canTick(User $editor, User $target): bool
    {
        $context = app(BranchContext::class);
        if ($editor->id === $target->id || $context->hasRoleAtAnyBranch($target, 'owner')) {
            return false;
        }
        $targetRoles = $this->rolesOf($target);
        if ($targetRoles === [] || $targetRoles === ['rider']) {
            return false;
        }
        if ($context->hasRoleAtAnyBranch($editor, 'owner')) {
            return true;
        }
        if (array_intersect($targetRoles, ['manager', 'general_manager']) !== []) {
            return false;
        }
        $managed = $context->branchIdsForRole($editor, 'manager')->merge($context->branchIdsForRole($editor, 'general_manager'));

        return $context->branchIdsFor($target)->intersect($managed)->isNotEmpty();
    }

    /**
     * The ticks for the Users page: each page this business has, whether
     * the person has it, and whether that's their role's or a tick's.
     *
     * @return list<array{key: string, label: string, on: bool, changed: bool, role: bool, can_add: bool}>
     */
    public function ticksFor(User $editor, User $target): array
    {
        $overrides = $this->overridesFor($target);
        $roleGives = $this->asTarget($target, fn () => collect($this->pages())->map(fn (array $page, string $key) => $this->roleAllows($target, $key))->all());

        return collect($this->pages())->map(fn (array $page, string $key) => [
            'key' => $key,
            'label' => __($page['label']),
            'on' => $overrides[$key] ?? $roleGives[$key],
            'changed' => array_key_exists($key, $overrides),
            'role' => $roleGives[$key],
            // The editor can only add a page they have themselves.
            'can_add' => $this->canSee($editor, $key),
        ])->values()->all();
    }

    /**
     * Saves the ticks: a page the same as the role's leaves no record; a
     * different one is kept, with who set it.
     *
     * @param  array<string, bool|int|string>  $ticks  page => on
     */
    public function save(User $editor, User $target, array $ticks): void
    {
        $rows = collect($this->ticksFor($editor, $target))->keyBy('key');

        foreach ($rows as $key => $row) {
            $wanted = (bool) ($ticks[$key] ?? false);
            if ($wanted && ! $row['on'] && ! $row['can_add']) {
                continue; // can't give what you don't have
            }
            if ($wanted === $row['role']) {
                UserPageAccess::where('user_id', $target->id)->where('page', $key)->delete();
            } else {
                UserPageAccess::updateOrCreate(['user_id' => $target->id, 'page' => $key], ['allowed' => $wanted, 'set_by' => $editor->id]);
            }
        }

        unset($this->overrides[$target->id]);
    }

    public function applyNewStaffDefaults(User $user): void
    {
        $gives = $this->asTarget($user, fn () => collect($this->pages())->keys()->filter(fn (string $key) => $this->roleAllows($user, $key))->all());

        foreach (array_diff($gives, self::NEW_STAFF_PAGES) as $key) {
            UserPageAccess::updateOrCreate(['user_id' => $user->id, 'page' => $key], ['allowed' => false, 'set_by' => null]);
        }
        unset($this->overrides[$user->id]);
    }

    /** @return list<string> the target's roles at any branch */
    private function rolesOf(User $user): array
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->join(config('permission.table_names.roles'), 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $user->id)->where('model_has_roles.model_type', $user->getMorphClass())
            ->distinct()->pluck('roles.name')->sort()->values()->all();
    }

    /**
     * Runs with the target's own branch as the permission team, so "what
     * their role gives" is read where they work, not where the editor is.
     */
    private function asTarget(User $target, Closure $run): mixed
    {
        $registrar = app(PermissionRegistrar::class);
        $before = $registrar->getPermissionsTeamId();
        $branchId = app(BranchContext::class)->branchIdsFor($target)->first();
        if ($branchId === null) {
            return $run();
        }

        $registrar->setPermissionsTeamId($branchId);
        $target->unsetRelation('roles')->unsetRelation('permissions');
        try {
            return $run();
        } finally {
            $registrar->setPermissionsTeamId($before);
            $target->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
