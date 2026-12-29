<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des certificats de scolarité délivrés.
 *
 * Un certificat par inscription : une réimpression reprend le même numéro.
 * L'identité et la classe sont recopiées, pour que le registre reste lisible
 * après le départ d'un élève ou la suppression d'une classe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificats_scolarite', function (Blueprint $table) {
            $table->id();
            $table->string('annee_scolaire', 20);
            // Numéro d'ordre, qui repart de 1 à chaque année scolaire.
            $table->unsignedInteger('numero');
            $table->string('reference', 60)->unique();
            $table->foreignId('inscription_id')->nullable()->unique()->constrained('inscriptions')->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('nom_complet');
            $table->string('matricule')->nullable();
            $table->string('classe');
            $table->date('delivre_le');
            $table->string('delivre_par')->nullable();
            $table->unsignedInteger('impressions')->default(1);
            $table->timestamps();

            $table->unique(['annee_scolaire', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificats_scolarite');
    }
};
