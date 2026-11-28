<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pages per user (owner-approved 2026-11-28; PageAccessService): only
     * where a user differs from what their role gives, a page added
     * (allowed) or taken away (not allowed). No row means the role decides,
     * so every user from before is unchanged. The same at every branch.
     */
    public function up(): void
    {
        Schema::create('user_page_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('page', 40);
            $table->boolean('allowed');
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_page_access');
    }
};
