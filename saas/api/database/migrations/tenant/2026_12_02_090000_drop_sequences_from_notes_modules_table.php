<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retour à deux évaluations par trimestre.
 *
 * Les séquences n'existent pas dans l'établissement : un trimestre porte
 * **deux notes**, la moyenne des UEA (/60) et l'épreuve intégratrice (/40),
 * dont la somme fait la note sur 100. Le découpage en deux séquences, ajouté
 * le 29/11, demandait quatre saisies pour deux évaluations réelles.
 *
 * Aucune donnée n'est perdue : `moyenne_uea` et `note_integratrice` portent
 * déjà la valeur consolidée — le modèle les posait à chaque enregistrement à
 * partir des séquences — et ce sont elles, et elles seules, que lisent le
 * calcul des bulletins et les relevés. Les quatre colonnes abandonnées ne
 * servaient qu'à l'écran de saisie.
 *
 * Le `down()` les recrée vides : revenir en arrière rendrait les séquences
 * saisissables à nouveau, sans rétablir celles qui ont été supprimées. Les
 * parts du trimestre, elles, resteraient justes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes_modules', function (Blueprint $table) {
            $table->dropColumn(['seq1_uea', 'seq1_integratrice', 'seq2_uea', 'seq2_integratrice']);
        });
    }

    public function down(): void
    {
        Schema::table('notes_modules', function (Blueprint $table) {
            $table->decimal('seq1_uea', 5, 2)->nullable()->after('trimestre');
            $table->decimal('seq1_integratrice', 5, 2)->nullable()->after('seq1_uea');
            $table->decimal('seq2_uea', 5, 2)->nullable()->after('seq1_integratrice');
            $table->decimal('seq2_integratrice', 5, 2)->nullable()->after('seq2_uea');
        });
    }
};
