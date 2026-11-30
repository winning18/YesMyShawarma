<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\MenuItem;
use App\Services\Branches\BranchContext;
use App\Services\Menu\BranchPriceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A product's prices at each branch (owner, 2026-11-30, GAP 16): owners
 * (every branch) and general managers (their branches). BranchPriceService
 * does the work.
 */
class BranchPriceController extends Controller
{
    public function update(Request $request, MenuItem $menuItem, BranchContext $context, BranchPriceService $prices): RedirectResponse
    {
        $allowed = self::branchesFor($request, $context);
        abort_if($allowed === [] || ! $prices->enabled(), 403);
        $request->validate(['prices' => ['required', 'array']]);

        $prices->save($menuItem, (array) $request->input('prices'), $allowed);

        return redirect()->to(route('dashboard.menu-items.edit', $menuItem).'#branch-prices')->with('status', __('Branch prices saved.'));
    }

    /** @return list<int> the branches this person sets prices for: an owner every one, a general manager theirs */
    public static function branchesFor(Request $request, BranchContext $context): array
    {
        $user = $request->user();

        return $context->hasRoleAtAnyBranch($user, 'owner')
            ? Branch::pluck('id')->map(fn ($id) => (int) $id)->all()
            : $context->branchIdsForRole($user, 'general_manager')->map(fn ($id) => (int) $id)->all();
    }
}
