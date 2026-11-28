<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Variants (owner-approved 2026-11-28; plan step R7): a product that
     * comes in sizes or colours is a parent (its options in
     * variant_attributes, not sold itself) with a product row per variant
     * (parent_id, its values in variant_values), each with its own SKU,
     * barcode, price and stock.
     */
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('category_id')->constrained('menu_items')->cascadeOnDelete();
            $table->json('variant_attributes')->nullable()->after('medicine_class');
            $table->json('variant_values')->nullable()->after('variant_attributes');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['variant_attributes', 'variant_values']);
        });
    }
};
