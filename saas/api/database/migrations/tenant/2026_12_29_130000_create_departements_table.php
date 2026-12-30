<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Départements — à NE PAS confondre avec l'ancienne entité `departements`
 * (supprimée en phase 3), qui regroupait des spécialités via
 * `specialites.departement_id`.
 *
 * Ici un **département** est un ensemble de **matières transversales** rattaché
 * à une Section, concept parallèle à la Spécialité : une matière peut relever
 * d'un ou plusieurs départements, d'une ou plusieurs spécialités, ou des deux.
 * Un département n'a pas de classe ni de référentiel : il ne sert qu'à grouper
 * des matières pour en confier la pédagogie (périmètre d'accréditation, stats).
 *
 * La colonne texte `disciplines.departement` (ancien périmètre legacy) n'est pas
 * touchée : elle vit sa vie à part, sans rapport avec cette entité.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->string('code')->unique();
            $table->string('nom');
            $table->boolean('actif')->default(true);
            $table->integer('ordre')->default(0);
            $table->timestamps();
        });

        // Matière ↔ Département (plusieurs à plusieurs), calqué sur
        // `discipline_specialite`.
        Schema::create('departement_discipline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('departement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discipline_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['departement_id', 'discipline_id']);
        });

        // Portée d'une accréditation sur des départements (rôle pédagogique
        // transversal), calqué sur `accreditation_specialite`.
        Schema::create('accreditation_departement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accreditation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('departement_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['accreditation_id', 'departement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accreditation_departement');
        Schema::dropIfExists('departement_discipline');
        Schema::dropIfExists('departements');
    }
};
