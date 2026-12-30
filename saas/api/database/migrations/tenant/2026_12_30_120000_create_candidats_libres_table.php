<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Candidats libres (§photos & carte scolaire).
 *
 * Un candidat libre n'est pas inscrit dans une classe : il se présente à un
 * examen sans être élève régulier de l'établissement. La fiche est donc
 * autonome — pas de rattachement à `inscriptions` — et ne porte que l'identité
 * et le contexte d'examen, plus la photo pour la carte.
 *
 * `numero_candidat` est l'identifiant d'examen. Nullable (il peut arriver après
 * la saisie de la fiche) mais unique quand il est renseigné, pour la même
 * raison que le matricule d'un élève : deux candidats qui le partagent, ce sont
 * deux cartes qu'on ne sait plus distinguer.
 *
 * `photo_path` / `photo_updated_at` : mêmes colonnes et même usage que la fiche
 * élève (disque `public_direct`, cloisonné par établissement).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidats_libres', function (Blueprint $table) {
            $table->id();
            $table->string('numero_candidat')->nullable()->unique();
            $table->string('nom');
            $table->string('prenoms')->nullable();
            $table->string('sexe', 1)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('lieu_naissance')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('examen')->nullable();
            $table->string('serie')->nullable();
            $table->string('photo_path')->nullable();
            $table->dateTime('photo_updated_at')->nullable();
            $table->timestamps();

            $table->index('nom');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidats_libres');
    }
};
