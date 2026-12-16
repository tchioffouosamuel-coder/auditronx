<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le « concepteur » (accréditation « Conception ») doit avoir accès à TOUT.
 *
 * Conception était semée avec `groupe = null` (migration du 05/12) : comme
 * `estAccesTotal()` vaut `groupe === '*'`, elle était traitée comme un
 * périmètre restreint et ne voyait aucun enseignant (ni Personnel, ni
 * Assiduité, ni les listes de Scolarité) — il ne lui restait que la section
 * Système. On lui donne l'accès total (`groupe = '*'`), qui s'ajoute à
 * l'accès technique qu'elle porte déjà : la Conception voit tout et garde le
 * matériel (firmware, bornes, QR).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('accreditations')
            ->where('label', 'Conception')
            ->where(function ($q) {
                $q->whereNull('groupe')->orWhere('groupe', '!=', '*');
            })
            ->update(['groupe' => '*', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Retour à l'accès purement technique (périmètre restreint).
        DB::table('accreditations')
            ->where('label', 'Conception')
            ->where('groupe', '*')
            ->update(['groupe' => null, 'updated_at' => now()]);
    }
};
