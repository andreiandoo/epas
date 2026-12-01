<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Alte societăți ale aceluiași organizator, la ale căror evenimente merge abonamentul.
// Organizatorul principal rămâne în marketplace_pass_products.marketplace_organizer_id.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_pass_product_organizers')) {
            return;
        }

        Schema::create('marketplace_pass_product_organizers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pass_product_id')->constrained('marketplace_pass_products')->cascadeOnDelete();
            $table->foreignId('marketplace_organizer_id')->constrained('marketplace_organizers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['pass_product_id', 'marketplace_organizer_id'], 'pass_product_organizer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_pass_product_organizers');
    }
};
