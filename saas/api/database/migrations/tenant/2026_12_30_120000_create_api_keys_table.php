<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clés API d'intégration serveur-à-serveur (par établissement).
 *
 * Une clé agit pour le compte d'un utilisateur (son créateur) mais est nommée,
 * révocable et restreinte à des « scopes » de lecture — indépendamment des
 * sessions humaines. Le secret n'est jamais stocké en clair : seul son hash
 * SHA-256 l'est. Canal dédié : en-tête `X-Api-Key`, routes `/api/v1`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            // Le compte « au nom duquel » la clé agit : son périmètre s'applique.
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nom');
            $table->string('cle_hash', 64);               // sha256 hex du secret
            $table->string('prefixe', 24)->index();       // début de clé, pour l'affichage
            $table->json('scopes');                       // ex. ["eleves:read","classes:read"]
            $table->timestamp('derniere_utilisation_at')->nullable();
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('revoquee_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
