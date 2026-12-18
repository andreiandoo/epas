<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banii abonamentelor care trec la organizator: câte un rând pentru intrările
 * folosite la un spectacol trecut și unul la expirarea abonamentului.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('marketplace_pass_settlements')) {
            return;
        }

        Schema::create('marketplace_pass_settlements', function (Blueprint $table) {
            $table->id();
            // r:{redemption_id} sau x:{pass_id}, ca rularea repetată să nu dubleze rândurile
            $table->string('key', 40)->unique();
            $table->unsignedBigInteger('marketplace_client_id')->index();
            // cine primește banii: firma spectacolului la consum, firma care a vândut la expirare
            $table->unsignedBigInteger('marketplace_organizer_id')->index();
            $table->unsignedBigInteger('pass_id')->index();
            $table->unsignedBigInteger('pass_product_id')->index();
            $table->string('type', 16); // consumption | expiry
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->unsignedBigInteger('redemption_id')->nullable();
            $table->unsignedInteger('entries')->default(0);
            $table->decimal('gross', 10, 2);
            $table->decimal('commission', 10, 2)->default(0);
            $table->string('commission_mode', 16)->default('included');
            $table->decimal('net', 10, 2);
            $table->string('currency', 3)->default('RON');
            $table->date('settled_on')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_pass_settlements');
    }
};
