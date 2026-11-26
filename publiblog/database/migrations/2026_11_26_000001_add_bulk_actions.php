<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acciones masivas sobre artículos: cada artículo pendiente apunta a la operación que lo va a tratar
 * (`bulk_deployment_id`), y el resultado de cada uno cuelga de ella (`deployments.parent_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->unsignedBigInteger('bulk_deployment_id')->nullable()->after('last_deployment_id');
            $table->index('bulk_deployment_id');
        });

        Schema::table('deployments', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_id')->nullable()->after('article_id');
            $table->index('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropIndex(['bulk_deployment_id']);
            $table->dropColumn('bulk_deployment_id');
        });

        Schema::table('deployments', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
            $table->dropColumn('parent_id');
        });
    }
};
