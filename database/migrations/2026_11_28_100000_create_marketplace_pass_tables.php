<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abonamente de spectacole pentru marketplace: definiția (produs, categorii,
 * evenimente eligibile) și abonamentele cumpărate. Doar tabele noi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('marketplace_pass_products')) {
            Schema::create('marketplace_pass_products', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('marketplace_client_id')->index();
                $table->unsignedBigInteger('marketplace_organizer_id')->index();
                $table->string('name');
                $table->string('slug');
                $table->text('description')->nullable();
                $table->text('terms')->nullable();
                $table->unsignedInteger('entries_paid');
                $table->unsignedInteger('entries_bonus')->default(0);
                $table->unsignedInteger('max_entries_per_event')->default(1);
                $table->date('valid_until');
                // Ora României, așa cum e introdusă în panou
                $table->string('sales_start_at', 19)->nullable();
                $table->string('sales_end_at', 19)->nullable();
                $table->unsignedInteger('max_sales')->nullable();
                $table->string('eligibility', 16)->default('all'); // all | selected
                $table->string('status', 16)->default('draft');    // draft | hidden | active
                $table->string('currency', 3)->default('RON');
                $table->timestamps();

                $table->unique(['marketplace_client_id', 'slug']);
            });
        }

        if (!Schema::hasTable('marketplace_pass_variants')) {
            Schema::create('marketplace_pass_variants', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pass_product_id')->index();
                $table->string('category'); // ex. Categoria I
                $table->decimal('price', 10, 2);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('marketplace_pass_product_events')) {
            Schema::create('marketplace_pass_product_events', function (Blueprint $table) {
                $table->unsignedBigInteger('pass_product_id');
                $table->unsignedBigInteger('event_id')->index();
                $table->primary(['pass_product_id', 'event_id']);
            });
        }

        if (!Schema::hasTable('marketplace_passes')) {
            Schema::create('marketplace_passes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('marketplace_client_id')->index();
                $table->unsignedBigInteger('marketplace_organizer_id')->index();
                $table->unsignedBigInteger('pass_product_id')->index();
                $table->unsignedBigInteger('pass_variant_id')->nullable();
                $table->unsignedBigInteger('marketplace_customer_id')->nullable()->index();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('code', 20)->unique();
                $table->string('name');
                $table->string('category');
                $table->unsignedInteger('entries_total');
                $table->unsignedInteger('entries_used')->default(0);
                $table->unsignedInteger('max_entries_per_event')->default(1);
                $table->decimal('amount_paid', 10, 2);      // valoarea abonamentului
                $table->decimal('amount_remaining', 10, 2); // ce mai e de decontat la consum
                $table->decimal('commission_amount', 10, 2)->default(0);
                $table->string('currency', 3)->default('RON');
                $table->date('valid_until');
                $table->string('status', 16)->default('pending'); // pending | active | cancelled
                $table->timestamp('activated_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_passes');
        Schema::dropIfExists('marketplace_pass_product_events');
        Schema::dropIfExists('marketplace_pass_variants');
        Schema::dropIfExists('marketplace_pass_products');
    }
};
