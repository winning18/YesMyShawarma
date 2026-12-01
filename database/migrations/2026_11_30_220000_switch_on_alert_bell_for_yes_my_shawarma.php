<?php

use App\Services\Setup\ClientSetupService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Alert bell module (owner, 2026-11-30) is on for Yes My Shawarma, which
 * keeps every module on (CLAUDE.md product rule 7): an install with orders
 * that isn't a client set up by expresspos:new-client. Never overwrites a
 * stored switch.
 */
return new class extends Migration
{
    public function up(): void
    {
        $isClient = DB::table('settings')->where('key', ClientSetupService::SETUP_MARKER)->exists();
        if ($isClient || ! DB::table('orders')->exists() || DB::table('settings')->where('key', 'module_alert_bell')->exists()) {
            return;
        }

        DB::table('settings')->insert(['key' => 'module_alert_bell', 'value' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // A stored switch is the business's own; left as it is.
    }
};
