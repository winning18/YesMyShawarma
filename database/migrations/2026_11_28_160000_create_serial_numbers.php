<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Serial numbers and warranty (owner-approved 2026-11-28; plan step R9;
     * the serials module): a product with serials (phones, electronics) has
     * every unit's serial or IMEI recorded from receiving to sale, and a
     * warranty in months from the day it's sold.
     */
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->boolean('tracks_serials')->default(false)->after('scale_code');
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('tracks_serials');
        });

        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('serial', 60)->unique();
            $table->string('status', 20)->default('in_stock'); // in_stock | in_transit | sold | written_off
            $table->foreignId('purchase_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->date('warranty_until')->nullable();
            $table->timestamps();

            $table->index(['menu_item_id', 'branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
        Schema::table('menu_items', fn (Blueprint $table) => $table->dropColumn(['tracks_serials', 'warranty_months']));
    }
};
