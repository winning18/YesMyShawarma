<?php

namespace App\Http\Controllers\Credit;

use App\Http\Controllers\Controller;
use App\Models\CreditAccount;
use App\Services\Branches\BranchContext;
use App\Services\Credit\CreditService;
use App\Services\Shifts\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Customer credit at the till (R10, 2026-11-28): finding an account for a
 * sale "On account", and taking a payment into the till. Whoever takes POS
 * sales; the customer_credit module.
 */
class CreditTillController extends Controller
{
    public function accounts(Request $request): JsonResponse
    {
        Gate::authorize('orders.create');
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['accounts' => []]);
        }
        $digits = preg_replace('/\D/', '', $q);

        return response()->json(['accounts' => CreditAccount::with('customer:id,name,phone')->where('is_active', true)
            ->where(fn ($w) => $w->where('account_name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
                    ->when(strlen($digits) >= 4, fn ($c) => $c->orWhere('phone', 'like', '%'.substr($digits, -9).'%'))))
            ->limit(10)->get()
            ->map(fn (CreditAccount $a) => ['id' => $a->id, 'name' => $a->displayName(), 'phone' => $a->customer?->phone, 'balance' => $a->balance, 'limit' => $a->credit_limit, 'available' => $a->available()])]);
    }

    public function payment(Request $request, BranchContext $context, CreditService $credit, ShiftService $shifts): JsonResponse
    {
        Gate::authorize('orders.create');
        abort_unless($branch = $context->branch(), 422, 'No branch selected.');

        $v = $request->validate([
            'credit_account_id' => ['required', 'integer', 'exists:credit_accounts,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'method' => ['required', 'in:cash,momo'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], ['credit_account_id.required' => __('Choose the customer\'s account.'), 'amount.required' => __('Enter the amount paid.')]);

        $shift = $shifts->activeForBranch($branch->id);
        if (! $shift) {
            return response()->json(['message' => __('Open the till first: a payment goes into a till\'s takings.')], 422);
        }
        $account = CreditAccount::findOrFail($v['credit_account_id']);
        $credit->recordPayment($account, $v['amount'], $v['method'], $branch->id, $request->user(), $shift, $v['reference'] ?? null);

        return response()->json(['message' => __('Payment of GH₵:amount recorded for :name. They now owe GH₵:balance.', [
            'amount' => number_format((float) $v['amount'], 2), 'name' => $account->displayName(), 'balance' => number_format(max(0, $account->balance) / 100, 2),
        ])]);
    }
}
