<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Extra marketplace categories per event. The main one stays in
// events.marketplace_event_category_id.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('event_marketplace_event_category')) {
            return;
        }

        Schema::create('event_marketplace_event_category', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('marketplace_event_category_id')->constrained('marketplace_event_categories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'marketplace_event_category_id'], 'event_mkt_category_unique');
            $table->index('marketplace_event_category_id', 'event_mkt_category_cat_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_marketplace_event_category');
    }
};
