<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De când e valabil abonamentul, separat de deschiderea rezervărilor:
 * lunile curg de aici, iar spectacolele dinainte nu intră.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('marketplace_pass_products', 'validity_starts_on')) {
            Schema::table('marketplace_pass_products', function (Blueprint $table) {
                $table->date('validity_starts_on')->nullable()->after('validity_months');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('marketplace_pass_products', 'validity_starts_on')) {
            Schema::table('marketplace_pass_products', fn (Blueprint $table) => $table->dropColumn('validity_starts_on'));
        }
    }
};
