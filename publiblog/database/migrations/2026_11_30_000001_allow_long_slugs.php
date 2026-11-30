<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Direcciones de artículo de hasta 200 caracteres, como en WordPress: recortarlas al importar rompía las
 * URL antiguas. La ruta del archivo suma la carpeta de la categoría (80), por eso crece también.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('slug', 200)->nullable()->change();
            $table->string('remote_path', 320)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('slug', 120)->nullable()->change();
            $table->string('remote_path')->nullable()->change();
        });
    }
};
