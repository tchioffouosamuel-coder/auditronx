<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Systèmes d'enseignement : EGF, ETF, EGA, ETA.
 *
 * Catalogue commun à tous les établissements (même contenu partout, posé par
 * le seeder StructureCatalogueSeeder), mais chaque établissement n'active que
 * les systèmes qu'il utilise réellement — d'où le drapeau `actif`, propre à la
 * base du tenant. `nb_cycles` / `nb_niveaux` ne sont que des métadonnées
 * d'affichage de la carte (les cycles et niveaux eux-mêmes restent du texte,
 * portés par la spécialité et la classe).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('systemes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();        // ESG-FRANC, ESTP-FRANC, ESG-ANGL, ESTP-ANGL
            $table->string('abbreviation');          // EGF / ETF / EGA / ETA
            $table->string('nom');                   // Enseignement Général Francophone…
            $table->unsignedSmallInteger('nb_cycles')->default(0);
            $table->unsignedSmallInteger('nb_niveaux')->default(0);
            $table->boolean('actif')->default(false);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('systemes');
    }
};
