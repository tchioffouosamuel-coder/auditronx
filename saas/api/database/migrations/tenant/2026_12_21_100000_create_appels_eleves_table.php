<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appel des élèves, pris par séance de cours (un créneau d'emploi du temps à
 * une date). Une ligne par (créneau, date, élève) : présent / absent / retard /
 * renvoyé, avec un motif pour l'absence (qui décide si elle est justifiée).
 *
 * Le cumul de ces appels — nombre de périodes des créneaux manqués, réparties
 * en heures justifiées / non justifiées — alimente le bloc CONDUITE du bulletin
 * (voir CumulAppels et CalculBulletin). La saisie manuelle par trimestre
 * (absences_eleves) reste prioritaire quand elle est renseignée.
 *
 * `annee_scolaire` et `trimestre` sont figés à l'appel (trimestre courant =
 * le plus haut ouvert) : il n'existe pas de calendrier daté des trimestres,
 * tout le reste de l'app s'indexe déjà sur ce couple.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appels_eleves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('emploi_du_temps_id')->constrained('emploi_du_temps')->cascadeOnDelete();
            $table->date('date');
            $table->string('annee_scolaire');
            $table->unsignedTinyInteger('trimestre');
            $table->string('statut')->default('present');
            $table->string('motif')->nullable();
            $table->boolean('justifie')->default(false);
            $table->string('remarque')->nullable();
            $table->timestamps();

            // Un seul statut par élève pour un créneau donné à une date donnée.
            $table->unique(['emploi_du_temps_id', 'date', 'inscription_id']);
            // Le cumul lit par élève × année × trimestre.
            $table->index(['inscription_id', 'annee_scolaire', 'trimestre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appels_eleves');
    }
};
