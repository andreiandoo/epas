<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Predicția lunii salvată la finalul fiecărei zile, ca să vedem ce s-a prezis
// atunci (nu recalculat azi) și cât de bine a nimerit modelul.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_forecast_snapshots')) {
            return;
        }

        Schema::create('marketplace_forecast_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('marketplace_client_id');
            $table->char('month', 7);
            $table->date('as_of_date');
            $table->unsignedTinyInteger('as_of_day');
            $table->string('model', 16);
            $table->decimal('predicted_sales', 14, 2);
            $table->unsignedInteger('predicted_tickets');
            $table->decimal('mtd_sales', 14, 2);
            $table->unsignedInteger('mtd_tickets');
            $table->json('sales_series');
            $table->json('tickets_series');
            // Calculat ulterior, din datele de azi (nu salvat în seara respectivă).
            $table->boolean('backfilled')->default(false);
            $table->timestamps();

            $table->unique(['marketplace_client_id', 'as_of_date', 'model'], 'mp_forecast_snap_unique');
            $table->index(['marketplace_client_id', 'month', 'model'], 'mp_forecast_snap_month');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_forecast_snapshots');
    }
};
