<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index on facebook_capi_events (connection_id, status, created_at).
 *
 * On production the table had no index on connection_id at all (the one declared in the create migration is
 * missing there), so every lookup per connection read the whole table (~450k rows, 527 MB on 2026-12-17). The
 * marketplace dashboard asks for MAX(created_at) per connection and status; with created_at in the index that is
 * answered from the index alone. The (connection_id, status) prefix also serves every other lookup by connection.
 *
 * CONCURRENTLY, so inserts keep working while it builds; that is not allowed inside a transaction, hence
 * $withinTransaction = false. Run it on its own:
 *   php artisan migrate --path=database/migrations/2026_12_17_100000_add_connection_status_created_index_to_facebook_capi_events.php
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const INDEX = 'fbcapi_ev_conn_status_created_idx';

    public function up(): void
    {
        if (! Schema::hasTable('facebook_capi_events')) {
            return;
        }

        if (DB::getDriverName() !== 'pgsql') {
            if (! Schema::hasIndex('facebook_capi_events', self::INDEX)) {
                Schema::table('facebook_capi_events', fn ($t) => $t->index(['connection_id', 'status', 'created_at'], self::INDEX));
            }

            return;
        }

        // A CONCURRENTLY build that was interrupted leaves an invalid index behind, which IF NOT EXISTS would keep.
        $invalid = DB::selectOne(
            'SELECT 1 FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND NOT i.indisvalid',
            [self::INDEX]
        );
        if ($invalid) {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);
        }

        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS ' . self::INDEX
            . ' ON facebook_capi_events (connection_id, status, created_at)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX CONCURRENTLY IF EXISTS ' . self::INDEX);

            return;
        }

        if (Schema::hasIndex('facebook_capi_events', self::INDEX)) {
            Schema::table('facebook_capi_events', fn ($t) => $t->dropIndex(self::INDEX));
        }
    }
};
