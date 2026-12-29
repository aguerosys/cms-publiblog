<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Páginas del constructor visual: contenido propio de un blog (no artículos), con borrador, publicación e historial. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            // La dirección: /blog/{slug}/. Una página publicada no cambia de dirección (ver PageRepository).
            $table->string('slug', 80);
            $table->string('meta_title', 200)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->boolean('noindex')->default(false);
            // Lo que se edita: { v, sections }. Y lo publicado, con sus propios datos: { title, slug, meta_*, noindex, sections }.
            $table->longText('draft');
            $table->longText('published')->nullable();
            $table->string('status', 16)->default('draft');
            $table->text('last_error')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['blog_id', 'slug']);
        });

        Schema::create('page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->longText('data');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['page_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('pages');
    }
};
