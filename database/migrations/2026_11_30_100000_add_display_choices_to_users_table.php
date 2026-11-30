<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Display choices (owner-approved 2026-11-30; DisplayChoiceService): how
     * each person sees products on a screen, e.g. {"availability": "small",
     * "till": "list"}. Empty, or a screen missing, means today's display.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('display_choices')->nullable()->after('appearance');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('display_choices');
        });
    }
};
