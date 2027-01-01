<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalogue des examens officiels de l'établissement (BEPC, CAP, Probatoire,
 * BAC, GCE O/A Level…). Une classe d'examen pointe vers l'un d'eux.
 *
 * `organe` est l'organe organisateur : « GCE Board », « OBC » (Office du
 * Baccalauréat du Cameroun) ou « DECC » (Direction des Examens, Concours et
 * Certifications). Il décide quel code d'établissement (paramètres examens)
 * s'imprime à côté du code de l'examen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examens', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('code', 50)->nullable();
            $table->string('cycle', 30)->nullable();
            $table->string('organe', 30)->nullable();
            $table->timestamps();

            $table->index('organe');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examens');
    }
};
