<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refonte « tout autour de la Spécialité » — phase 1 (schéma additif, rien de
 * cassé). Voir la mémoire projet `refonte-specialites-roles`.
 *
 * - Une matière (discipline) peut servir plusieurs spécialités → pivot.
 * - Un enseignant a une spécialité « de base » (affectation MINESEC) ; le reste
 *   de son enseignement se déduit des cours qu'on lui attribue.
 * - La portée d'une accréditation devient structurée : des spécialités (rôle
 *   pédagogique : animateur/censeur) et/ou des classes (rôle disciplinaire :
 *   surveillant général), plus un drapeau d'accès total.
 *
 * Les anciennes colonnes texte (`disciplines.departement`, `enseignants.section`,
 * `accreditations.groupe`) et l'entité `departements` sont conservées ici ; leur
 * suppression viendra en phase 3, une fois le périmètre basculé.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Matière ↔ Spécialité (plusieurs à plusieurs).
        Schema::create('discipline_specialite', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discipline_id')->constrained()->cascadeOnDelete();
            $table->foreignId('specialite_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['discipline_id', 'specialite_id']);
        });

        // Spécialité de base d'un enseignant (nullable : non renseignée au départ).
        Schema::table('enseignants', function (Blueprint $table) {
            $table->foreignId('specialite_id')->nullable()->after('section')
                ->constrained('specialites')->nullOnDelete();
        });

        // Portée structurée des accréditations.
        Schema::table('accreditations', function (Blueprint $table) {
            $table->boolean('acces_total')->default(false)->after('groupe');
        });

        // Accès total hérité de l'ancien `groupe = '*'`.
        DB::table('accreditations')->where('groupe', '*')->update(['acces_total' => true]);

        Schema::create('accreditation_specialite', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accreditation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('specialite_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['accreditation_id', 'specialite_id']);
        });

        Schema::create('accreditation_classe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accreditation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['accreditation_id', 'classe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accreditation_classe');
        Schema::dropIfExists('accreditation_specialite');

        Schema::table('accreditations', function (Blueprint $table) {
            $table->dropColumn('acces_total');
        });

        Schema::table('enseignants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('specialite_id');
        });

        Schema::dropIfExists('discipline_specialite');
    }
};
