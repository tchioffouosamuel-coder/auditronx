<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes de l'ancien système (classique) : une note /20 par (inscription,
 * matière de la classe, trimestre, séquence).
 *
 * Équivalent classique de `notes_modules` (APC). Différences assumées :
 * - la note s'accroche à `classe_discipline` (le couple classe↔matière qui
 *   porte le coefficient et l'enseignant), et non à une maquette de modules ;
 * - l'unité de saisie est la **séquence** (plusieurs par trimestre), pas le
 *   trimestre : une matière est évaluée deux fois par trimestre par défaut ;
 * - une note unique sur 20, là où l'APC compose UEA (/60) + intégratrice (/40).
 *
 * Comme en APC, la note s'accroche à l'**inscription** et non à l'élève (un
 * redoublant a deux inscriptions, deux jeux de notes), et une note ayant servi
 * à un bulletin validé se verrouille (`verrouillee_at`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes_disciplines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscription_id')->constrained('inscriptions')->cascadeOnDelete();
            $table->foreignId('classe_discipline_id')->constrained('classe_discipline')->cascadeOnDelete();
            $table->unsignedTinyInteger('trimestre');
            $table->unsignedTinyInteger('sequence');
            $table->decimal('note', 5, 2)->nullable();
            $table->string('appreciation')->nullable();
            $table->foreignId('saisie_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('saisie_par_enseignant_id')->nullable()->constrained('enseignants')->nullOnDelete();
            $table->timestamp('verrouillee_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['inscription_id', 'classe_discipline_id', 'trimestre', 'sequence'],
                'notes_disciplines_unique',
            );
            $table->index(['classe_discipline_id', 'trimestre', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes_disciplines');
    }
};
