<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\Payer;
use App\Models\PayerPrice;
use App\Services\Insurance\PayerPriceImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Claims → Schemes (R6, 2026-11-28): NHIS and the insurers a pharmacy bills,
 * each with its price list. The owner and managers (orders.refund).
 */
class PayerController extends Controller
{
    public function index(): View
    {
        Gate::authorize('orders.refund');

        return view('dashboard.insurance.payers.index', ['payers' => Payer::withCount('prices')->orderBy('kind')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('orders.refund');

        return view('dashboard.insurance.payers.form', ['payer' => null, 'prices' => collect()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $payer = Payer::create($this->validated($request));

        return redirect()->route('dashboard.insurance.payers.edit', $payer)->with('status', __(':name added. Now import its price list.', ['name' => $payer->name]));
    }

    public function edit(Request $request, Payer $payer): View
    {
        Gate::authorize('orders.refund');
        $q = trim((string) $request->query('q'));

        return view('dashboard.insurance.payers.form', [
            'payer' => $payer,
            'prices' => $payer->prices()->with(['menuItem:id,name,sku', 'pack:id,name'])
                ->when($q !== '', fn ($query) => $query->whereHas('menuItem', fn ($m) => $m->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('sku', $q))->orWhere('code', $q))
                ->join('menu_items', 'menu_items.id', '=', 'payer_prices.menu_item_id')->orderBy('menu_items.name')->select('payer_prices.*')
                ->paginate(50)->withQueryString(),
        ]);
    }

    public function update(Request $request, Payer $payer): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $payer->update($this->validated($request));

        return back()->with('status', __(':name saved.', ['name' => $payer->name]));
    }

    public function importPrices(Request $request, Payer $payer, PayerPriceImportService $import): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']], ['file.required' => __('Choose the price list file first.')]);

        try {
            $result = $import->import($payer, $request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        if (! $result['ok']) {
            return back()->with('import_errors', $result['errors'])->withErrors(['file' => __('Nothing was imported. Fix these rows, then try again:')]);
        }

        return back()->with('status', __(':count prices saved.', ['count' => $result['saved']]));
    }

    public function deletePrice(Payer $payer, PayerPrice $price): RedirectResponse
    {
        Gate::authorize('orders.refund');
        abort_unless($price->payer_id === $payer->id, 404);
        $price->delete();

        return back()->with('status', __('Removed: that item is no longer covered by :name.', ['name' => $payer->name]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in([Payer::NHIS, Payer::PRIVATE])],
            'copay_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return [...$v, 'copay_percent' => $v['kind'] === Payer::NHIS ? 0 : (int) ($v['copay_percent'] ?? 0), 'is_active' => $request->boolean('is_active', true)];
    }
}
