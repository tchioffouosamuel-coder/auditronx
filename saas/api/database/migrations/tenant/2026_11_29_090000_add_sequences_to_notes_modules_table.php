<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les deux séquences d'un trimestre.
 *
 * Un trimestre se note en deux séquences, chacune en deux volets — la moyenne
 * des UEA (/60) et l'épreuve intégratrice (/40), donc une note sur 100. La
 * note trimestrielle est la moyenne des deux séquences.
 *
 * `moyenne_uea` et `note_integratrice` restent les colonnes que lit le calcul
 * des bulletins. Quand des séquences sont saisies, elles en deviennent la
 * moyenne (voir NoteModule::booted). Les notes saisies avant cette migration,
 * sans séquences, gardent leurs valeurs : rien n'est repris ni recalculé.
 *
 * `saisie_par_enseignant_id` : `saisie_par` pointe sur `users`, alors qu'un
 * enseignant saisit désormais lui-même les notes de ses modules. Sans cette
 * colonne, une note saisie par un enseignant n'aurait pas d'auteur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes_modules', function (Blueprint $table) {
            $table->decimal('seq1_uea', 5, 2)->nullable()->after('trimestre');
            $table->decimal('seq1_integratrice', 5, 2)->nullable()->after('seq1_uea');
            $table->decimal('seq2_uea', 5, 2)->nullable()->after('seq1_integratrice');
            $table->decimal('seq2_integratrice', 5, 2)->nullable()->after('seq2_uea');
            $table->foreignId('saisie_par_enseignant_id')->nullable()->after('saisie_par')
                ->constrained('enseignants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notes_modules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('saisie_par_enseignant_id');
            $table->dropColumn(['seq1_uea', 'seq1_integratrice', 'seq2_uea', 'seq2_integratrice']);
        });
    }
};
