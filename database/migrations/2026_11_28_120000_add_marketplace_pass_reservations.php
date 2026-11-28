<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rezervările din abonament și regulile lor. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('marketplace_pass_products', 'cancel_hours')) {
            Schema::table('marketplace_pass_products', function (Blueprint $table) {
                $table->unsignedInteger('cancel_hours')->default(24);
                // spectacole rezervate în avans simultan; 0 = fără limită
                $table->unsignedInteger('max_active_events')->default(3);
            });
        }

        if (!Schema::hasTable('marketplace_pass_redemptions')) {
            Schema::create('marketplace_pass_redemptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pass_id')->index();
                $table->unsignedBigInteger('event_id')->index();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedInteger('quantity');
                $table->decimal('value', 10, 2); // ce i se cuvine organizatorului pentru aceste intrări
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_pass_redemptions');
        if (Schema::hasColumn('marketplace_pass_products', 'cancel_hours')) {
            Schema::table('marketplace_pass_products', fn (Blueprint $table) => $table->dropColumn(['cancel_hours', 'max_active_events']));
        }
    }
};
