<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Option » de la classe (Bâtiment, Électrotechnique, Froid et climatisation,
 * Menuiserie…) : la précision de métier qui distingue deux classes d'un même
 * niveau et d'une même série.
 *
 * Le bulletin l'imprime à la place de la classe, sous la forme « niveau
 * option ». Comme le code et le nom, l'option est **recopiée** sur le bulletin
 * au calcul (`classe_niveau`, `classe_option`) : une réimpression porte le
 * libellé d'alors, même si la classe a été renommée depuis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('option')->nullable()->after('niveau');
        });

        Schema::table('bulletins', function (Blueprint $table) {
            $table->string('classe_niveau')->nullable()->after('classe_nom');
            $table->string('classe_option')->nullable()->after('classe_niveau');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('option');
        });

        Schema::table('bulletins', function (Blueprint $table) {
            $table->dropColumn(['classe_niveau', 'classe_option']);
        });
    }
};
