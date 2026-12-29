<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dispositions d'export réutilisables (§export des listes) : une sélection
 * ordonnée de colonnes qu'un utilisateur enregistre pour la retrouver au
 * prochain export, partagée entre les postes d'un même établissement plutôt
 * que coincée dans le navigateur où elle a été définie.
 *
 * `contexte` sépare les catalogues de colonnes qui n'ont rien à voir entre eux
 * (« eleves », « classes »…) : une disposition d'une liste d'élèves n'a pas de
 * sens pour une liste de classes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_dispositions', function (Blueprint $table) {
            $table->id();
            $table->string('contexte');
            $table->string('nom');
            // Ordre inclus : la position des clés dans le tableau est l'ordre des
            // colonnes à l'export.
            $table->json('colonnes');
            $table->timestamps();

            // Un même nom ne désigne qu'une disposition par contexte :
            // réenregistrer sous un nom existant la remplace (updateOrCreate).
            $table->unique(['contexte', 'nom']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_dispositions');
    }
};
