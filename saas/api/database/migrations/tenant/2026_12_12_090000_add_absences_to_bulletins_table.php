<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conduite de l'élève sur le bulletin (bloc « CONDUITE », cf. bulletins
 * smapp) : heures d'absences justifiées et non justifiées, et sanctions.
 *
 * Saisies au conseil de classe, comme la décision et l'observation, et
 * **recopiées sur le bulletin** : une réimpression porte la conduite figée au
 * calcul. Les heures sont des entiers (0–999) ; la colonne reste assez large
 * pour une année entière d'absences.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulletins', function (Blueprint $table) {
            $table->unsignedSmallInteger('absences_non_justifiees')->nullable()->after('observation');
            $table->unsignedSmallInteger('absences_justifiees')->nullable()->after('absences_non_justifiees');
            $table->string('sanctions')->nullable()->after('absences_justifiees');
        });
    }

    public function down(): void
    {
        Schema::table('bulletins', function (Blueprint $table) {
            $table->dropColumn(['absences_non_justifiees', 'absences_justifiees', 'sanctions']);
        });
    }
};
