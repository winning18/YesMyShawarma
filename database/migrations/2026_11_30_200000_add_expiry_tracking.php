<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expiry beyond medicines (owner-approved 2026-11-30):
 * - menu_items.has_expiry: a pharmacy's or shop's product kept in batches
 *   with expiry dates. Every medicine has it, so it's switched on for every
 *   product with a Medicine class today and nothing changes for pharmacies.
 * - stock_count_items.expiry_date: the expiry of extra units a count finds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('has_expiry')->default(false)->after('medicine_class');
        });

        DB::table('menu_items')->whereNotNull('medicine_class')->update(['has_expiry' => true]);

        Schema::table('stock_count_items', function (Blueprint $table) {
            $table->date('expiry_date')->nullable()->after('counted');
        });
    }

    public function down(): void
    {
        Schema::table('stock_count_items', fn (Blueprint $table) => $table->dropColumn('expiry_date'));
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn('has_expiry'));
    }
};
