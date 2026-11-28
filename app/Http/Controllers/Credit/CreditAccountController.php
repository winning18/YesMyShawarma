<?php

namespace App\Http\Controllers\Credit;

use App\Contracts\Notifier;
use App\Http\Controllers\Controller;
use App\Models\CreditAccount;
use App\Services\Branches\BranchContext;
use App\Services\Credit\CreditService;
use App\Services\Modules\ModuleService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Customer credit in the back office (R10, 2026-11-28): accounts, who owes
 * what, statements, payments by bank or cheque, adjustments. The owner and
 * managers (orders.refund); the customer_credit module.
 */
class CreditAccountController extends Controller
{
    public function index(Request $request, CreditService $credit): View
    {
        Gate::authorize('orders.refund');
        $q = trim((string) $request->query('q'));
        $accounts = CreditAccount::with('customer:id,name,phone')
            ->when($q !== '', fn ($w) => $w->where('account_name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('phone', 'like', '%'.$q.'%')))
            ->orderByDesc('balance')->get();

        return view('dashboard.credit.index', [
            'accounts' => $accounts->map(fn (CreditAccount $a) => ['account' => $a, 'ageing' => $credit->ageing($a)]),
            'totalOwed' => (int) $accounts->where('balance', '>', 0)->sum('balance'),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('orders.refund');

        return view('dashboard.credit.create');
    }

    public function store(Request $request, CreditService $credit): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $v = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['credit_limit.required' => __('Set the most this customer may owe, in cedis. 0 means every sale needs a manager.')]);
        $account = $credit->open($v['phone'], $v['name'], $v['account_name'] ?? null, $v['credit_limit'], $request->user(), $v['notes'] ?? null);

        return redirect()->route('dashboard.credit.show', $account)->with('status', __('Account opened for :name.', ['name' => $account->displayName()]));
    }

    public function show(Request $request, CreditAccount $account, CreditService $credit): View
    {
        Gate::authorize('orders.refund');
        $from = $request->date('from', 'Y-m-d', 'Africa/Accra')?->startOfDay() ?? Carbon::now('Africa/Accra')->subDays(90)->startOfDay();
        $to = $request->date('to', 'Y-m-d', 'Africa/Accra')?->endOfDay() ?? Carbon::now('Africa/Accra')->endOfDay();

        return view($request->boolean('print') ? 'dashboard.credit.statement-print' : 'dashboard.credit.show', [
            'account' => $account->load('customer'),
            'from' => $from, 'to' => $to,
            'statement' => $credit->statement($account, $from->copy()->utc(), $to->copy()->utc()),
            'ageing' => $credit->ageing($account),
        ]);
    }

    public function update(Request $request, CreditAccount $account): RedirectResponse
    {
        Gate::authorize('orders.refund');
        $v = $request->validate([
            'account_name' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $account->update(['account_name' => $v['account_name'] ?? null, 'credit_limit' => Money::toPesewas($v['credit_limit']), 'notes' => $v['notes'] ?? null, 'is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('Account saved.'));
    }

    public function payment(Request $request, CreditAccount $account, CreditService $credit, BranchContext $context): RedirectResponse
    {
        Gate::authorize('orders.refund');
        abort_unless($branch = $context->branch(), 422, __('Select a branch first.'));
        $v = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'in:bank,cheque,cash,momo'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        // In the back office no till takes it: cash or MoMo taken at a till is recorded at the POS.
        $credit->recordPayment($account, $v['amount'], $v['method'], $branch->id, $request->user(), null, $v['reference'] ?? null);

        return back()->with('status', __('Payment recorded.'));
    }

    public function adjust(Request $request, CreditAccount $account, CreditService $credit, BranchContext $context): RedirectResponse
    {
        Gate::authorize('orders.refund');
        abort_unless($branch = $context->branch(), 422, __('Select a branch first.'));
        $v = $request->validate(['amount' => ['required', 'numeric', 'not_in:0'], 'note' => ['required', 'string', 'max:255']], ['note.required' => __('Say why, e.g. Opening balance or Written off.')]);
        $credit->adjust($account, $v['amount'], $v['note'], $branch->id, $request->user());

        return back()->with('status', __('Adjustment recorded.'));
    }

    /** The balance by SMS to the customer (needs Customer SMS). */
    public function sendStatement(CreditAccount $account, Notifier $sms): RedirectResponse
    {
        Gate::authorize('orders.refund');
        abort_unless(app(ModuleService::class)->enabled(ModuleService::SMS) && $account->customer?->phone, 404);

        $sms->send($account->customer->phone, __(':business: your account balance is GH₵:balance (limit GH₵:limit). Thank you.', [
            'business' => config('app.name'), 'balance' => number_format($account->balance / 100, 2), 'limit' => number_format($account->credit_limit / 100, 2),
        ]));

        return back()->with('status', __('Balance sent by SMS.'));
    }
}
