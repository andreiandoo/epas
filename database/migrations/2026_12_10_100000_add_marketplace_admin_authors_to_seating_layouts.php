<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// created_by/updated_by duc doar la users; din panoul marketplace scrie un MarketplaceAdmin
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seating_layouts', function (Blueprint $table) {
            if (!Schema::hasColumn('seating_layouts', 'created_by_marketplace_admin_id')) {
                $table->foreignId('created_by_marketplace_admin_id')
                    ->nullable()
                    ->constrained('marketplace_admins')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('seating_layouts', 'updated_by_marketplace_admin_id')) {
                $table->foreignId('updated_by_marketplace_admin_id')
                    ->nullable()
                    ->constrained('marketplace_admins')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('seating_layouts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_marketplace_admin_id');
            $table->dropConstrainedForeignId('updated_by_marketplace_admin_id');
        });
    }
};
