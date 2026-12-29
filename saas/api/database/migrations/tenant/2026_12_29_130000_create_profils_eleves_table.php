<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profils spécifiques (handicap, OEV, déplacés / réfugiés).
 *
 * Table à part et non colonnes de `eleves` : la fiche élève est lisible par
 * les enseignants, alors que ces données sont réservées à l'administration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profils_eleves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->cascadeOnDelete();
            $table->string('categorie', 20);
            $table->string('precision')->nullable();
            $table->timestamps();

            $table->unique(['eleve_id', 'categorie']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profils_eleves');
    }
};
