<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photo de la fiche élève.
 *
 * La colonne `photo_path` existe déjà sur `eleves` (voir la migration de
 * création) mais n'était jamais alimentée : aucun écran ne téléversait de
 * photo. On y ajoute seulement l'horodatage de dernière mise à jour, comme le
 * personnel (voir add_photo_to_enseignants_table), pour que l'URL servie
 * porte un suffixe de version et que le navigateur ne garde pas l'ancienne
 * image en cache après un remplacement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eleves', function (Blueprint $table): void {
            $table->dateTime('photo_updated_at')->nullable()->after('photo_path');
        });
    }

    public function down(): void
    {
        Schema::table('eleves', function (Blueprint $table): void {
            $table->dropColumn('photo_updated_at');
        });
    }
};
