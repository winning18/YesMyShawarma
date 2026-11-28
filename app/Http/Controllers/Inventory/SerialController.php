<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\SerialNumber;
use App\Services\Branches\BranchContext;
use App\Services\Stock\SerialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Serial numbers (R9, 2026-11-28): the warranty look-up at the counter
 * (whoever takes sales), and a product's serials at this branch, where the
 * units already on the shelf get theirs added (stock.manage).
 */
class SerialController extends Controller
{
    public function lookup(Request $request, SerialService $serials): View
    {
        Gate::authorize('orders.create');

        return view('dashboard.inventory.serials.lookup', ['q' => (string) $request->query('q'), 'results' => $serials->lookup((string) $request->query('q'))]);
    }

    public function index(MenuItem $menuItem, BranchContext $context, SerialService $serials): View
    {
        Gate::authorize('stock.manage');
        abort_unless($serials->tracks($menuItem) && ($branch = $context->branch()), 404);

        return view('dashboard.inventory.serials.index', [
            'product' => $menuItem,
            'branch' => $branch,
            'serials' => SerialNumber::where('branch_id', $branch->id)->where('menu_item_id', $menuItem->id)->orderByRaw("status = 'in_stock' desc")->latest('id')->paginate(100),
            'inStock' => SerialNumber::where('branch_id', $branch->id)->where('menu_item_id', $menuItem->id)->where('status', SerialNumber::IN_STOCK)->count(),
        ]);
    }

    /** The units already on the shelf before serials were kept (owner): their serials, once. */
    public function store(Request $request, MenuItem $menuItem, BranchContext $context, SerialService $serials): RedirectResponse
    {
        Gate::authorize('stock.manage');
        abort_unless($serials->tracks($menuItem) && ($branch = $context->branch()), 404);

        $list = $serials->parse((string) $request->input('serials'));
        if ($list === []) {
            return back()->withErrors(['serials' => __('Scan at least one serial.')]);
        }
        $serials->register($menuItem, $branch->id, $list);

        return back()->with('status', trans_choice('{1} 1 serial added.|[2,*] :count serials added.', count($list)));
    }
}
