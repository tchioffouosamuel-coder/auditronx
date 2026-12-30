<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le « poste » faisait doublon avec la fonction et ne portait que des restes de
 * l'ancien système (1, 2, 3). Les valeurs ne se retrouvent pas en arrière.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropColumn('poste');
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->string('poste')->nullable()->after('tel');
        });
    }
};
