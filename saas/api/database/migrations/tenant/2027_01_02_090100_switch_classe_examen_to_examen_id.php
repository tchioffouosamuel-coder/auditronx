<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La classe d'examen pointe désormais vers un examen du catalogue (`examen_id`)
 * plutôt que de porter un code libre : le code imprimé vient de l'examen choisi.
 * L'ancienne colonne texte `code_examen` (récente, jamais exploitée en prod) est
 * retirée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->foreignId('examen_id')->nullable()->after('est_classe_examen')
                ->constrained('examens')->nullOnDelete();
        });

        Schema::table('classes', function (Blueprint $table) {
            if (Schema::hasColumn('classes', 'code_examen')) {
                $table->dropColumn('code_examen');
            }
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('examen_id');
            $table->string('code_examen', 50)->nullable()->after('est_classe_examen');
        });
    }
};
