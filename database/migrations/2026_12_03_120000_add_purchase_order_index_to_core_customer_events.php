<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase rows by order: the tracking endpoint checks it on every purchase (one purchase
 * per order) and analytics:backfill-purchases looks for paid orders without one.
 * Built CONCURRENTLY so the busy tracking inserts are not blocked while it builds.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('core_customer_events')) {
            return;
        }

        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS core_customer_events_purchase_order_idx
            ON core_customer_events (order_id) WHERE event_type = 'purchase'");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS core_customer_events_purchase_order_idx');
    }
};
