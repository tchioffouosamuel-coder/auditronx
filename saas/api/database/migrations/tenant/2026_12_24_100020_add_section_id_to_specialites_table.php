<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rattache la spécialité à une section (Système → Section → Spécialité).
 *
 * Nullable et `nullOnDelete` : une spécialité importée avant que la structure
 * ne soit saisie doit exister quand même, et supprimer une section ne doit que
 * détacher ses spécialités, jamais les détruire. Le `cycle` texte de la
 * spécialité est conservé tel quel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('specialites', function (Blueprint $table) {
            $table->foreignId('section_id')
                ->nullable()
                ->after('nom')
                ->constrained('sections')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('specialites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('section_id');
        });
    }
};
