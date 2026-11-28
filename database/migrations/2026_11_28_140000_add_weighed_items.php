<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Weighed items (owner-approved 2026-11-28; plan step R8; the
     * weighed_items module): a product sold by weight has its price per kg
     * (base_price) and the short code its label scale uses (scale_code);
     * a sale line keeps the weight it sold.
     */
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('sold_by_weight')->default(false)->after('unit_name');
            $table->string('scale_code', 10)->nullable()->unique()->after('sold_by_weight');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('weight_grams')->nullable()->after('units');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('weight_grams'));
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropUnique(['scale_code']);
            $table->dropColumn(['sold_by_weight', 'scale_code']);
        });
    }
};
