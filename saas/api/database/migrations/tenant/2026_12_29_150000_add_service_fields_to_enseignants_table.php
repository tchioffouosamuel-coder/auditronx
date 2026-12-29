<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service de l'enseignant, repris sur l'emploi de temps individuel. La date de
 * prise de service est conservée plutôt que l'ancienneté : celle-ci s'en
 * déduit et reste juste d'une année à l'autre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->unsignedSmallInteger('heures_dues')->nullable();
            $table->unsignedSmallInteger('abattement')->nullable();
            $table->date('date_prise_service')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropColumn(['heures_dues', 'abattement', 'date_prise_service']);
        });
    }
};
