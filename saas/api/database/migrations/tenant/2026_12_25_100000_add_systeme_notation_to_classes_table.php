<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Système de notation d'une classe : `apc` (nouveau système réformé, modules +
 * crédits — le défaut existant) ou `classique` (ancien système, matières +
 * séquences + coefficients). L'administration choisit, classe par classe,
 * lequel s'applique.
 *
 * Chaîne (enum textuel) par convention du dépôt. Toutes les classes démarrent
 * en `apc` : le comportement actuel est strictement préservé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('systeme_notation')->default('apc')->after('option');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('systeme_notation');
        });
    }
};
