<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refonte spécialités — phase 3 : suppression de l'entité Département.
 *
 * Le modèle s'est recentré sur la Spécialité (pivots matière/classe/accréditation
 * de la phase 1). L'entité `departements` est restée vide en production (aucun
 * établissement ne l'avait peuplée) et `specialites.departement_id` toujours NULL :
 * on la retire.
 *
 * NON touché volontairement : la colonne texte `disciplines.departement`, qui
 * sert encore de clé au périmètre des accréditations « texte » (voir
 * AccessiblesDisciplines) tant que ces accréditations ne sont pas basculées en
 * périmètre structuré. Son retrait, et celui de `accreditations.groupe` /
 * `enseignants.section`, viendra une fois cette bascule faite.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('specialites', 'departement_id')) {
            Schema::table('specialites', function (Blueprint $table) {
                $table->dropConstrainedForeignId('departement_id');
            });
        }

        Schema::dropIfExists('departements');
    }

    public function down(): void
    {
        Schema::create('departements', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('nom');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
        });

        if (! Schema::hasColumn('specialites', 'departement_id')) {
            Schema::table('specialites', function (Blueprint $table) {
                $table->foreignId('departement_id')->nullable()->constrained('departements')->nullOnDelete();
            });
        }
    }
};
