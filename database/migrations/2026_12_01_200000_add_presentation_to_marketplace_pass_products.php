<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prezentarea abonamentului pe pagina publică: fiecare abonament poartă
 * identitatea organizatorului (culoare, copertă, siglă) și spune pentru cine e.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_pass_products', function (Blueprint $table) {
            if (!Schema::hasColumn('marketplace_pass_products', 'kind')) {
                $table->string('kind', 40)->nullable()->after('description');
                $table->string('tagline', 255)->nullable()->after('kind');
                $table->string('audience', 255)->nullable()->after('tagline');
                $table->json('highlights')->nullable()->after('audience');
                $table->string('gift_text', 255)->nullable()->after('highlights');
                $table->string('accent_color', 9)->nullable()->after('gift_text');
                $table->string('cover_image')->nullable()->after('accent_color');
                $table->string('logo_image')->nullable()->after('cover_image');
                $table->decimal('reference_ticket_price', 10, 2)->nullable()->after('logo_image');
                $table->integer('sort_order')->default(0)->after('reference_ticket_price');
            }
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_pass_products', function (Blueprint $table) {
            foreach (['kind', 'tagline', 'audience', 'highlights', 'gift_text', 'accent_color', 'cover_image', 'logo_image', 'reference_ticket_price', 'sort_order'] as $column) {
                if (Schema::hasColumn('marketplace_pass_products', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
