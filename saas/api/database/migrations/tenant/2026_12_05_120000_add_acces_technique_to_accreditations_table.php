<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drapeau d'accès aux détails techniques (appareils, bornes, points QR,
 * firmwares, WiFi des bornes). Réservé à l'accréditation « Conception » :
 * à la différence de `exclut_administration`, qui retire un périmètre, ce
 * drapeau en ouvre un, et la Direction (accès total) ne le porte pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accreditations', function (Blueprint $table) {
            $table->boolean('acces_technique')->default(false)->after('exclut_administration');
        });

        // Crée l'accréditation « Conception » dans chaque établissement déjà en
        // service — sans quoi la colonne à `false` partout fermerait l'accès
        // matériel à tout le monde jusqu'à une création manuelle. Reste à
        // assigner : c'est la Direction qui la confie, depuis l'écran
        // Accréditations. Idempotent : si la ligne existe, on ne la touche pas.
        if (! DB::table('accreditations')->where('label', 'Conception')->exists()) {
            DB::table('accreditations')->insert([
                'label' => 'Conception',
                'groupe' => null,
                'niveau' => null,
                'exclut_administration' => false,
                'acces_technique' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('accreditations', function (Blueprint $table) {
            $table->dropColumn('acces_technique');
        });
    }
};
