<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keys for the marketplace's mobile apps (scan / POS): unlike the marketplace API key, which stays on the
 * server, these ship inside the APK, so they only open the organizer / venue-owner / POS endpoints.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_app_keys')) {
            return;
        }

        Schema::create('marketplace_app_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_client_id')->constrained('marketplace_clients')->cascadeOnDelete();
            $table->string('label');
            $table->string('key_hash', 64)->unique();
            $table->string('key_suffix', 8);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_app_keys');
    }
};
