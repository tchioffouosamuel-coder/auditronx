<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marque une classe comme « classe d'examen » et lui donne un code d'examen,
 * imprimé sur les photos d'examen (photos étiquetées et planches 4×4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->boolean('est_classe_examen')->default(false)->after('systeme_notation');
            $table->string('code_examen', 50)->nullable()->after('est_classe_examen');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn(['est_classe_examen', 'code_examen']);
        });
    }
};
