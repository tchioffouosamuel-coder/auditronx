<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Matières d'une classe sous l'ancien système (classique) : les disciplines
 * qu'elle suit, avec leur **coefficient** et l'**enseignant chargé** de la
 * matière dans cette classe.
 *
 * Équivalent classique de la maquette APC (`classe_module`) : le coefficient et
 * l'enseignant vivent ici, sur le couple (classe, discipline), et non sur la
 * discipline — deux classes partagent une même matière avec des coefficients ou
 * des enseignants différents. La saisie des notes par séquence et les bulletins
 * classiques (phases suivantes) s'appuieront sur cette table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classe_discipline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('discipline_id')->constrained('disciplines')->cascadeOnDelete();
            $table->foreignId('enseignant_id')->nullable()->constrained('enseignants')->nullOnDelete();
            $table->decimal('coefficient', 4, 1)->default(1);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->unique(['classe_id', 'discipline_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classe_discipline');
    }
};
