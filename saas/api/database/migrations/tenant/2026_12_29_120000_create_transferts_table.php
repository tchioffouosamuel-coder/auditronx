<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Départs d'élèves vers un autre établissement, numérotés par année scolaire.
 *
 * L'identité et la classe sont recopiées : le registre doit rester lisible
 * après la suppression d'une fiche ou d'une classe. Un transfert annulé reste
 * au registre, pour que son numéro ne soit jamais réattribué.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transferts', function (Blueprint $table) {
            $table->id();
            $table->string('annee_scolaire', 20);
            $table->unsignedInteger('numero');
            $table->string('reference', 60)->unique();
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('nom_complet');
            $table->string('matricule')->nullable();
            $table->string('classe');
            $table->string('etablissement_destination');
            $table->date('date_depart');
            $table->string('motif')->nullable();
            $table->string('enregistre_par')->nullable();
            $table->timestamp('annule_le')->nullable();
            $table->timestamps();

            $table->unique(['annee_scolaire', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transferts');
    }
};
