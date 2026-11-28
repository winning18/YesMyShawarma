<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Models\Payer;
use App\Services\Branches\BranchContext;
use App\Services\Insurance\ClaimService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Claims (R6, 2026-11-28): a pharmacy's NHIS and insurance claims at the
 * current branch, what each scheme owes, marking claims submitted, recording
 * payments and rejections, and a month's export. The owner and managers
 * (orders.refund). ClaimService does the work.
 */
class ClaimController extends Controller
{
    public function index(Request $request, BranchContext $context, ClaimService $claims): View|RedirectResponse
    {
        Gate::authorize('orders.refund');
        if (! $branch = $context->branch()) {
            return redirect()->guest(route('branches.select'))->with('status', __('Select a branch to see its claims.'));
        }
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : Carbon::now('Africa/Accra')->format('Y-m');
        $start = Carbon::createFromFormat('Y-m', $month, 'Africa/Accra')->startOfMonth();

        return view('dashboard.insurance.claims.index', [
            'branch' => $branch,
            'month' => $month,
            'payers' => Payer::orderBy('name')->get(['id', 'name']),
            'owed' => $claims->owedByPayer($branch->id),
            'claims' => Claim::where('branch_id', $branch->id)
                ->whereBetween('created_at', [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()])
                ->when($request->integer('payer'), fn ($q, $id) => $q->where('payer_id', $id))
                ->when(array_key_exists((string) $request->query('status'), Claim::STATUSES), fn ($q) => $q->where('status', $request->query('status')))
                ->with(['payer:id,name', 'order:id,reference'])->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Claim $claim): View
    {
        Gate::authorize('orders.refund');

        return view('dashboard.insurance.claims.show', ['claim' => $claim->load(['payer', 'order', 'items.orderItem', 'creator:id,name'])]);
    }

    public function submit(Request $request, BranchContext $context, ClaimService $claims): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $ids = array_map('intval', (array) $request->input('claims', []));
        $count = $claims->markSubmitted(Claim::where('branch_id', $context->id())->whereIn('id', $ids)->get(), $request->user());

        return back()->with('status', trans_choice('{0} Nothing to mark: choose claims still to submit.|{1} 1 claim marked submitted.|[2,*] :count claims marked submitted.', $count));
    }

    public function pay(Request $request, Claim $claim, ClaimService $claims): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $v = $request->validate(['amount' => ['required', 'numeric', 'min:0.01']], ['amount.required' => __('Enter the amount the scheme paid for this claim.')]);
        $claims->recordPayment($claim, $v['amount'], $request->user());

        return back()->with('status', __('Payment recorded.'));
    }

    public function reject(Request $request, Claim $claim, ClaimService $claims): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $v = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => __('Say why the scheme rejected it, from their letter or statement.')]);
        $claims->reject($claim, $v['reason'], $request->user());

        return back()->with('status', __('Claim marked rejected.'));
    }

    public function export(Request $request, BranchContext $context, ClaimService $claims): StreamedResponse
    {
        Gate::authorize('orders.refund');
        abort_unless($branch = $context->branch(), 422, 'No branch selected.');
        $payer = Payer::findOrFail($request->integer('payer'));
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : Carbon::now('Africa/Accra')->format('Y-m');

        return response()->streamDownload(function () use ($claims, $payer, $branch, $month) {
            $out = fopen('php://output', 'w');
            foreach ($claims->exportRows($payer, $branch->id, $month) as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, str($payer->name)->slug().'-claims-'.$month.'.csv', ['Content-Type' => 'text/csv']);
    }
}
