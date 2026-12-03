<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Recap-urile distribuite: linkul public /recap/{token} arată o copie fixă a datelor, cu ce a ales omul să ascundă
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recap_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketplace_client_id')->index();
            $table->foreignId('marketplace_customer_id')->index();
            $table->unsignedSmallInteger('year');
            $table->string('token', 24)->unique();
            $table->string('model', 4)->default('A');
            $table->json('options')->nullable();
            $table->json('payload');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->unique(['marketplace_customer_id', 'year', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recap_shares');
    }
};
