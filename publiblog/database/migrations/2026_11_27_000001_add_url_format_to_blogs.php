<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Formato de URL de los artículos: /blog/{categoria}/{slug} (el de siempre) o /blog/{slug}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            $table->string('url_format', 16)->default('category')->after('base_url'); // category | flat
        });
    }

    public function down(): void
    {
        Schema::table('blogs', fn (Blueprint $t) => $t->dropColumn('url_format'));
    }
};
