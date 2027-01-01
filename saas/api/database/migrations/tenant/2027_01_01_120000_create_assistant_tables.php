<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assistant IA : conversations, messages et consommation mensuelle.
 *
 * La consommation a sa propre table : supprimer une conversation ne doit pas
 * rendre du quota.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('titre', 120);
            $table->timestamps();
        });

        Schema::create('assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            $table->string('role', 12);                // utilisateur | assistant
            $table->longText('contenu');
            $table->json('outils')->nullable();        // [{nom, arguments, statut}]
            $table->json('documents')->nullable();     // [{libelle, url, fichier}]
            $table->string('modele', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('assistant_consommations', function (Blueprint $table) {
            $table->id();
            $table->string('mois', 7)->unique();       // 2027-01
            $table->unsignedInteger('demandes')->default(0);
            $table->unsignedBigInteger('jetons_entree')->default(0);
            $table->unsignedBigInteger('jetons_sortie')->default(0);
            $table->decimal('cout_usd', 12, 6)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_consommations');
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
