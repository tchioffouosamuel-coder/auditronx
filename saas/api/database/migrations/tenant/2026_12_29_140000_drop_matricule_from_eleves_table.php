<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fin du matricule interne : un élève n'a plus que son matricule national.
 * Les valeurs ne se retrouvent pas en revenant en arrière.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eleves', function (Blueprint $table) {
            $table->dropUnique(['matricule']);
        });

        Schema::table('eleves', function (Blueprint $table) {
            $table->dropColumn('matricule');
        });
    }

    public function down(): void
    {
        Schema::table('eleves', function (Blueprint $table) {
            $table->string('matricule')->nullable()->unique()->after('id');
        });
    }
};
