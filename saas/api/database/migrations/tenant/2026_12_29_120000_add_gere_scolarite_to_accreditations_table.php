<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Certaines accréditations (ex. la section « Générale » de
        // l'enseignement technique : un groupe de matières et d'enseignants,
        // aucune classe) ne doivent gérer QUE la pédagogie de leurs matières et
        // de leurs enseignants, jamais la scolarité — ni créer de classes, ni
        // ajouter ou inscrire des élèves, ni gérer leurs responsables.
        //
        // Le périmètre (spécialités/classes) ne suffit pas : il filtre ce qui
        // est VU, mais la création d'une classe ou d'un élève n'est pas liée à
        // un périmètre existant. Un drapeau dédié tranche l'autorisation.
        //
        // Défaut `true` : toutes les accréditations déjà en base gardent leur
        // comportement actuel (elles gèrent la scolarité). On décoche le drapeau
        // à la main pour les rôles purement pédagogiques.
        Schema::table('accreditations', function (Blueprint $table) {
            $table->boolean('gere_scolarite')->default(true)->after('acces_technique');
        });
    }

    public function down(): void
    {
        Schema::table('accreditations', function (Blueprint $table) {
            $table->dropColumn('gere_scolarite');
        });
    }
};
