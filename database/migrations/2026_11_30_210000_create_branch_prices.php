<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prices per branch and online prices (owner-approved 2026-11-30, GAP 16).
 * - branch_prices: a branch's own price for a product (or one of its packs),
 *   and its own online price. No row: the product's own price, so every
 *   install is unchanged until a business switches branch prices on.
 * - online_price on menu_items and product_packs: the website price when
 *   every branch shares prices. Empty: the same as at the counter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_pack_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('online_price')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'menu_item_id', 'product_pack_id']);
        });

        Schema::table('menu_items', fn (Blueprint $table) => $table->unsignedBigInteger('online_price')->nullable()->after('base_price'));
        Schema::table('product_packs', fn (Blueprint $table) => $table->unsignedBigInteger('online_price')->nullable()->after('price'));
    }

    public function down(): void
    {
        Schema::table('product_packs', fn (Blueprint $table) => $table->dropColumn('online_price'));
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn('online_price'));
        Schema::dropIfExists('branch_prices');
    }
};
