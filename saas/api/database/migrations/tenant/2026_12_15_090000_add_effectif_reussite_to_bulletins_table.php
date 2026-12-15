<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taux de réussite de la classe, figé sur le bulletin (bloc « PROFIL DE LA
 * CLASSE ») : le nombre d'élèves dont la moyenne atteint le seuil de réussite.
 *
 * Figé comme `moyenne_classe` et compagnie, pour qu'une réimpression — y
 * compris d'un seul bulletin — affiche le bon taux sans recompter la classe.
 * Le total est `effectif_classe` ; le pourcentage s'en déduit à l'impression.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulletins', function (Blueprint $table) {
            $table->unsignedSmallInteger('effectif_reussite')->default(0)->after('effectif_classe');
        });
    }

    public function down(): void
    {
        Schema::table('bulletins', function (Blueprint $table) {
            $table->dropColumn('effectif_reussite');
        });
    }
};
