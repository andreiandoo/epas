<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Serii de spectacole excluse după titlu (ex. „Lumea Mea”): prinde și
 * spectacolele programate după ce abonamentul e pus în vânzare.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('marketplace_pass_products', 'excluded_titles')) {
            Schema::table('marketplace_pass_products', function (Blueprint $table) {
                $table->json('excluded_titles')->nullable()->after('eligibility');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('marketplace_pass_products', 'excluded_titles')) {
            Schema::table('marketplace_pass_products', fn (Blueprint $table) => $table->dropColumn('excluded_titles'));
        }
    }
};
