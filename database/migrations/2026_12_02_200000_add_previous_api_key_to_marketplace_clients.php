<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Key rotation for marketplace clients: the old key keeps working next to the new one until it expires or is
 * retired, so the site and the apps can move over without downtime.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_clients', function (Blueprint $table) {
            if (! Schema::hasColumn('marketplace_clients', 'previous_api_key')) {
                $table->string('previous_api_key')->nullable()->index();
            }
            if (! Schema::hasColumn('marketplace_clients', 'previous_api_key_expires_at')) {
                $table->timestamp('previous_api_key_expires_at')->nullable();
            }
            if (! Schema::hasColumn('marketplace_clients', 'previous_api_key_last_used_at')) {
                $table->timestamp('previous_api_key_last_used_at')->nullable();
            }
            if (! Schema::hasColumn('marketplace_clients', 'api_key_rotated_at')) {
                $table->timestamp('api_key_rotated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_clients', function (Blueprint $table) {
            foreach (['previous_api_key', 'previous_api_key_expires_at', 'previous_api_key_last_used_at', 'api_key_rotated_at'] as $col) {
                if (Schema::hasColumn('marketplace_clients', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
