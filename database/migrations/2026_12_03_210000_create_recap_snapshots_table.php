<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Recap-urile calculate dinainte pentru emailul de final de an; linkul privat /recapul-meu/{token}
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recap_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_client_id')->index();
            $table->foreignId('marketplace_customer_id');
            $table->unsignedSmallInteger('year');
            $table->string('token', 32)->unique();
            $table->json('payload');
            $table->unsignedSmallInteger('events')->default(0);
            $table->timestamp('emailed_at')->nullable()->index();
            $table->timestamp('opened_at')->nullable();
            $table->unsignedInteger('open_count')->default(0);
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
            $table->unique(['marketplace_customer_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recap_snapshots');
    }
};
