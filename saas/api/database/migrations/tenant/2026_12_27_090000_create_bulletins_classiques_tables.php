<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulletins figés de l'ancien système (classique) + leurs lignes.
 *
 * Pendant classique de `bulletins` / `bulletin_lignes` (APC). Comme eux, ce sont
 * des **photos** : au conseil de classe, on y recopie moyennes, rangs, mentions,
 * décision et barème du moment, et on ne les recalcule plus. Colonnes recentrées
 * sur le /20 et le coefficient (pas de crédit, pas de compétences).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulletins_classiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained('inscriptions')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->string('annee_scolaire', 9);
            $table->string('periode', 10);              // « 1 », « 2 », … ou « annuel »
            $table->string('type', 12);                 // trimestre | annuel
            $table->unsignedTinyInteger('trimestre')->nullable();
            $table->unsignedInteger('version')->default(1);

            // Identité de la classe figée (le code peut changer après coup).
            $table->string('classe_code')->nullable();
            $table->string('classe_nom')->nullable();
            $table->string('classe_niveau')->nullable();
            $table->string('statut_inscription')->nullable();

            $table->decimal('note_maximale', 5, 2)->default(20);
            $table->decimal('moyenne_generale', 5, 2)->nullable();
            $table->decimal('total_points', 8, 2)->nullable();
            $table->decimal('total_coefficients', 6, 1)->nullable();
            $table->unsignedSmallInteger('matieres_notees')->default(0);
            $table->unsignedSmallInteger('notes_manquantes')->default(0);
            $table->string('mention')->nullable();

            $table->unsignedInteger('rang')->nullable();
            $table->boolean('ex_aequo')->default(false);
            $table->unsignedInteger('effectif')->nullable();
            $table->unsignedInteger('effectif_classe')->nullable();
            $table->unsignedInteger('effectif_reussite')->nullable();
            $table->decimal('moyenne_classe', 5, 2)->nullable();
            $table->decimal('moyenne_max', 5, 2)->nullable();
            $table->decimal('moyenne_min', 5, 2)->nullable();

            $table->string('decision_proposee')->nullable();
            $table->string('decision_conseil')->nullable();
            $table->foreignId('decision_conseil_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decision_conseil_at')->nullable();
            $table->text('observation')->nullable();
            $table->unsignedInteger('absences_non_justifiees')->nullable();
            $table->unsignedInteger('absences_justifiees')->nullable();
            $table->string('sanctions')->nullable();

            $table->string('statut')->default('brouillon'); // brouillon | valide | publie
            $table->string('empreinte', 64)->nullable();
            $table->json('bareme')->nullable();

            $table->timestamp('genere_at')->nullable();
            $table->foreignId('genere_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_at')->nullable();
            $table->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('remplace_at')->nullable();
            $table->foreignId('remplace_par')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motif_reouverture')->nullable();

            $table->timestamps();

            $table->unique(['inscription_id', 'periode', 'version'], 'bulletins_classiques_unique');
            $table->index(['classe_id', 'annee_scolaire', 'periode', 'remplace_at'], 'bulletins_classiques_conseil');
        });

        Schema::create('bulletin_classique_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bulletin_classique_id')->constrained('bulletins_classiques')->cascadeOnDelete();
            $table->foreignId('classe_discipline_id')->nullable()->constrained('classe_discipline')->nullOnDelete();
            $table->foreignId('discipline_id')->nullable()->constrained('disciplines')->nullOnDelete();
            $table->unsignedSmallInteger('ordre')->default(0);

            $table->string('code')->nullable();
            $table->string('nom')->nullable();
            $table->decimal('coefficient', 4, 1)->default(1);
            $table->decimal('moyenne', 5, 2)->nullable();
            $table->decimal('total', 8, 2)->nullable();        // moyenne × coefficient
            $table->string('mention')->nullable();
            $table->unsignedInteger('rang_matiere')->nullable();
            $table->decimal('min', 5, 2)->nullable();
            $table->decimal('max', 5, 2)->nullable();
            $table->boolean('note_manquante')->default(false);
            $table->string('enseignant')->nullable();
            $table->json('notes_sequences')->nullable();

            $table->timestamps();

            $table->index('bulletin_classique_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulletin_classique_lignes');
        Schema::dropIfExists('bulletins_classiques');
    }
};
