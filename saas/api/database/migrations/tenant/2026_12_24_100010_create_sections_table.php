<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sections d'un système d'enseignement : le niveau intermédiaire entre le
 * système et la spécialité (Système → Section → Spécialité → Classe).
 *
 * Le code n'est unique qu'à l'intérieur d'un système : deux systèmes peuvent
 * réutiliser un même code de section sans collision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('systeme_id')->constrained('systemes')->cascadeOnDelete();
            $table->string('code');
            $table->string('nom');
            $table->boolean('actif')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->unique(['systeme_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
