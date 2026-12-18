<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** În ce decont a intrat fiecare rând de abonamente, ca să nu fie decontat de două ori. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_pass_settlements') && !Schema::hasColumn('marketplace_pass_settlements', 'payout_id')) {
            Schema::table('marketplace_pass_settlements', function (Blueprint $table) {
                $table->unsignedBigInteger('payout_id')->nullable()->index()->after('settled_on');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('marketplace_pass_settlements', 'payout_id')) {
            Schema::table('marketplace_pass_settlements', fn (Blueprint $table) => $table->dropColumn('payout_id'));
        }
    }
};
