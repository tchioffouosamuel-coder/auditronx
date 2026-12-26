<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le coefficient ne vit plus sur la discipline (matière du catalogue) : il est
 * propre à chaque classe, porté par le pivot `classe_discipline`. On retire donc
 * la colonne dormante `disciplines.coefficient`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('disciplines', 'coefficient')) {
            Schema::table('disciplines', function (Blueprint $table) {
                $table->dropColumn('coefficient');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('disciplines', 'coefficient')) {
            Schema::table('disciplines', function (Blueprint $table) {
                $table->unsignedTinyInteger('coefficient')->default(1);
            });
        }
    }
};
