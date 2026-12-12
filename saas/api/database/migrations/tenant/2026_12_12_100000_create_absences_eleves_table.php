<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absences des élèves, saisies par trimestre sur une page dédiée (comme les
 * notes), indépendamment du calcul des bulletins. Le calcul lit ensuite ces
 * heures et les **fige** dans le bloc CONDUITE du bulletin (voir
 * CalculBulletin) : un bulletin trimestriel porte les heures de son trimestre,
 * l'annuel la somme de l'année.
 *
 * Une ligne par (inscription, année, trimestre) ; les heures sont des entiers
 * (0–999). La sanction est un texte libre (avertissement, blâme, exclusion…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absences_eleves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained()->cascadeOnDelete();
            $table->string('annee_scolaire');
            $table->unsignedTinyInteger('trimestre');
            $table->unsignedSmallInteger('heures_non_justifiees')->nullable();
            $table->unsignedSmallInteger('heures_justifiees')->nullable();
            $table->string('sanctions')->nullable();
            $table->timestamps();

            $table->unique(['inscription_id', 'annee_scolaire', 'trimestre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absences_eleves');
    }
};
