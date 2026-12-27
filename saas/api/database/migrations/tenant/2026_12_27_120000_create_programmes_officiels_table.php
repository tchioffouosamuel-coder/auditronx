<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel « programme officiel » : catalogue national de leçons, partagé
 * et non dupliqué par classe. Une entrée vaut pour toutes les classes d'une
 * même (spécialité, niveau, discipline) une année donnée ; les matières
 * transversales (Maths, Français…) se rattachent par niveau + discipline sans
 * spécialité (specialite_id null).
 *
 * Les tables par classe (programmes / progression_lecons) sont conservées
 * comme projection de travail (app enseignant, stats, fiche de progression) et
 * reçoivent un lien vers l'officiel : la matérialisation recopie les titres
 * officiels par classe sans ressaisie, tout en gardant le réalisé existant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programmes_officiels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discipline_id')->constrained('disciplines')->cascadeOnDelete();
            // Null = matière transversale (rattachement par niveau + discipline).
            $table->foreignId('specialite_id')->nullable()->constrained('specialites')->cascadeOnDelete();
            $table->string('niveau'); // libellé texte, aligné sur classes.niveau
            $table->string('annee_scolaire');
            $table->unsignedInteger('nb_seances_prevues')->default(0);
            $table->timestamps();

            // Unicité pour les référentiels rattachés à une spécialité. Le cas
            // transversal (specialite_id null) est garanti idempotent côté code
            // (updateOrCreate), car NULL n'est pas dédoublonné par l'index.
            $table->unique(
                ['discipline_id', 'specialite_id', 'niveau', 'annee_scolaire'],
                'programmes_officiels_cle_unique'
            );
        });

        Schema::create('lecons_officielles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_officiel_id')->constrained('programmes_officiels')->cascadeOnDelete();
            $table->unsignedInteger('trimestre')->nullable();
            $table->unsignedInteger('semaine_numero')->nullable();
            $table->string('periode')->nullable();
            $table->text('unite_apprentissage')->nullable(); // chapitre
            $table->text('unite_enseignement'); // titre de la leçon
            $table->boolean('theorique')->default(false);
            $table->boolean('pratique')->default(false);
            $table->string('duree')->nullable();
            $table->boolean('digitalisee')->default(false);
            $table->unsignedInteger('ordre');
            $table->timestamps();

            $table->unique(['programme_officiel_id', 'ordre'], 'lecons_officielles_programme_ordre_unique');
        });

        // Liens (nullable, additifs) de la projection par classe vers l'officiel.
        Schema::table('programmes', function (Blueprint $table) {
            $table->foreignId('programme_officiel_id')->nullable()->after('classe_id')
                ->constrained('programmes_officiels')->nullOnDelete();
        });

        Schema::table('progression_lecons', function (Blueprint $table) {
            $table->foreignId('lecon_officielle_id')->nullable()->after('programme_id')
                ->constrained('lecons_officielles')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('progression_lecons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lecon_officielle_id');
        });
        Schema::table('programmes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('programme_officiel_id');
        });
        Schema::dropIfExists('lecons_officielles');
        Schema::dropIfExists('programmes_officiels');
    }
};
