<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A delivered cash order was marked paid, but its cash payment row was left
 * 'pending' (fixed in OrderStateMachine, 2026-12-05). Corrects the rows already
 * stuck, on every install: only the label changes, no money figure reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.status', 'pending')
            ->whereColumn('payments.provider', 'orders.payment_method')
            ->whereIn('orders.payment_method', ['cash', 'complimentary'])
            ->where('orders.payment_status', 'paid')
            ->where('orders.status', 'delivered')
            ->select('payments.id', 'orders.delivered_at', 'orders.updated_at')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('payments')->where('id', $row->id)->update([
                        'status' => 'paid',
                        'verified_at' => $row->delivered_at ?? $row->updated_at,
                        'updated_at' => now(),
                    ]);
                }
            }, 'payments.id', 'id');
    }

    public function down(): void
    {
        // A correction; nothing to put back.
    }
};
