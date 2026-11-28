<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marketplace affiliate settings have a marketplace_client_id and no tenant,
 * so tenant_id must accept NULL. The foreign key and the unique index stay
 * (NULLs don't collide on a unique index).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('affiliate_settings') || ! Schema::hasColumn('affiliate_settings', 'tenant_id')) {
            return;
        }

        Schema::table('affiliate_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Not reversible safely once marketplace rows (tenant_id NULL) exist.
    }
};
