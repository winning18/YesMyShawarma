<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * NHIS and private insurance at a pharmacy (owner-approved 2026-11-28;
     * plan step R6). A scheme (payer) has its own prices per product; a sale
     * billed to one makes a claim for the scheme's share, and the patient
     * pays the rest. Amounts in pesewas. Details assumed from common Ghana
     * practice are in schema.md's "NHIS and insurance" section to confirm.
     */
    public function up(): void
    {
        Schema::create('payers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 20); // nhis | private
            $table->unsignedTinyInteger('copay_percent')->default(0);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payer_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_pack_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 60)->nullable();
            $table->unsignedBigInteger('price');
            $table->timestamps();

            $table->unique(['payer_id', 'menu_item_id', 'product_pack_id']);
        });

        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('payer_id')->constrained();
            $table->string('member_name');
            $table->string('member_number', 60);
            $table->string('ccc_code', 30)->nullable();
            $table->string('status', 20)->default('to_submit');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['payer_id', 'status']);
        });

        Schema::create('claim_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->string('code', 60)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('claim_total')->default(0)->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('claim_total'));
        Schema::dropIfExists('claim_items');
        Schema::dropIfExists('claims');
        Schema::dropIfExists('payer_prices');
        Schema::dropIfExists('payers');
    }
};
