<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Limită de vânzare comună pentru mai multe abonamente (același sales_group)
 * și valabilitate în luni de la cumpărare, plafonată de valid_until.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_pass_products', function (Blueprint $table) {
            if (!Schema::hasColumn('marketplace_pass_products', 'sales_group')) {
                $table->string('sales_group', 64)->nullable()->after('max_sales');
                $table->unsignedSmallInteger('validity_months')->nullable()->after('valid_until');
                $table->index(['marketplace_client_id', 'sales_group']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_pass_products', function (Blueprint $table) {
            if (Schema::hasColumn('marketplace_pass_products', 'sales_group')) {
                $table->dropIndex(['marketplace_client_id', 'sales_group']);
                $table->dropColumn(['sales_group', 'validity_months']);
            }
        });
    }
};
