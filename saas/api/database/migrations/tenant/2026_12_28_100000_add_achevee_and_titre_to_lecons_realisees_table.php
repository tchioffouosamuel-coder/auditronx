<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Validation des leçons par l'enseignant (§cours-du-jour) :
 * - `achevee` : l'enseignant coche qu'une leçon est terminée ; la date de la
 *   ligne fait alors foi comme date de fin de la leçon ;
 * - `titre` + `progression_lecon_id` nullable : une leçon/activité qui ne
 *   figure pas dans la fiche de progression est saisie librement (titre), sans
 *   référence à une leçon du programme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lecons_realisees', function (Blueprint $table) {
            $table->string('titre')->nullable()->after('progression_lecon_id');
            $table->boolean('achevee')->default(false)->after('date');
        });

        // Leçon manuelle = progression_lecon_id null. La contrainte d'unicité
        // (emploi_du_temps_id, progression_lecon_id, date) tolère plusieurs NULL,
        // donc les leçons manuelles ne se gênent pas entre elles. `change()`
        // reste portable (MySQL en prod, SQLite en test).
        Schema::table('lecons_realisees', function (Blueprint $table) {
            $table->unsignedBigInteger('progression_lecon_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // On retire d'abord les leçons manuelles, sinon le retour à NOT NULL
        // échouerait sur leurs valeurs nulles.
        DB::table('lecons_realisees')->whereNull('progression_lecon_id')->delete();

        Schema::table('lecons_realisees', function (Blueprint $table) {
            $table->unsignedBigInteger('progression_lecon_id')->nullable(false)->change();
            $table->dropColumn(['titre', 'achevee']);
        });
    }
};
