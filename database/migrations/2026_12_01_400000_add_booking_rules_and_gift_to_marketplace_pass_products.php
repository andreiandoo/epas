<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reguli de rezervare pe abonament (de când se poate rezerva, cu câte zile
 * înainte de spectacol) și biletele cadou emise la activare.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_pass_products', function (Blueprint $table) {
            if (!Schema::hasColumn('marketplace_pass_products', 'reservations_open_at')) {
                // ora locală, ca sales_start_at
                $table->dateTime('reservations_open_at')->nullable()->after('max_active_events');
                $table->unsignedSmallInteger('booking_window_days')->nullable()->after('reservations_open_at');
                $table->unsignedBigInteger('gift_event_id')->nullable()->after('gift_text');
                $table->unsignedBigInteger('gift_ticket_type_id')->nullable()->after('gift_event_id');
                $table->unsignedSmallInteger('gift_tickets')->default(0)->after('gift_ticket_type_id');
                $table->index('gift_event_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_pass_products', function (Blueprint $table) {
            foreach (['reservations_open_at', 'booking_window_days', 'gift_event_id', 'gift_ticket_type_id', 'gift_tickets'] as $column) {
                if (Schema::hasColumn('marketplace_pass_products', $column)) {
                    if ($column === 'gift_event_id') {
                        $table->dropIndex(['gift_event_id']);
                    }
                    $table->dropColumn($column);
                }
            }
        });
    }
};
