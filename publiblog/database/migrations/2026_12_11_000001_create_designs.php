<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Constructor visual: el diseño de cada blog (borrador y publicado) y su historial de publicaciones. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->unique()->constrained()->cascadeOnDelete();
            $table->longText('draft');
            $table->longText('published')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->string('previous_template', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('design_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->longText('data');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['design_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_versions');
        Schema::dropIfExists('designs');
    }
};
