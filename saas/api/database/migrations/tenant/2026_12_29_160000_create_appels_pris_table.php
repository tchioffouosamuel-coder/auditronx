<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marque qu'un appel a été pris sur une séance (créneau) à une date — même
 * quand aucune absence n'a été saisie (classe tout-présente, qui ne laisse
 * aucune ligne dans `appels_eleves`). Sert à signaler les séances déjà faites.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appels_pris', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('emploi_du_temps_id');
            $table->date('date');
            $table->timestamps();
            $table->unique(['emploi_du_temps_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appels_pris');
    }
};
