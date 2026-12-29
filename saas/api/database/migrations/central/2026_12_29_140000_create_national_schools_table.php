<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre national des établissements (codes cartescolaire.cm) — base
 * centrale, liste de référence partagée par tous les établissements.
 *
 * Sert à rechercher le matricule national d'un élève dans **un autre**
 * établissement que le sien : on y choisit l'établissement par son nom et on
 * récupère son code au registre (cf. MatriculeNational::rechercher). La liste
 * est volumineuse (~5 000 écoles) et commune au pays : elle vit donc une fois
 * en central plutôt que recopiée dans chaque base locataire.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::create('national_schools', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // ex: AD08270B01, 10030001
            $table->string('name');
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('national_schools');
    }
};
