<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer credit (owner-approved 2026-11-28; plan step R10; the
     * customer_credit module, any business): a customer's account with a
     * limit, and its ledger of sales on account, payments, refunds and
     * adjustments. `balance` is what's owed, kept in step with the entries
     * (CreditService), like stock_items.quantity with stock_movements.
     * Amounts in pesewas; an entry's amount is signed (+ owes more).
     */
    public function up(): void
    {
        Schema::create('credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('account_name')->nullable();
            $table->unsignedBigInteger('credit_limit')->default(0);
            $table->bigInteger('balance')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // sale | payment | refund | adjustment
            $table->bigInteger('amount');
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 20)->nullable(); // cash | momo | bank | cheque
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['credit_account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('credit_accounts');
    }
};
