<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drapeau « accréditation système » : une accréditation posée par
 * l'application (aujourd'hui « Conception », l'accès technique) que la Direction
 * assigne mais ne modifie ni ne supprime, et qui ne figure pas dans la liste
 * des accréditations de section. Le drapeau remplace un masquage par libellé,
 * fragile au renommage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accreditations', function (Blueprint $table) {
            $table->boolean('systeme')->default(false)->after('acces_technique');
        });

        // « Conception », seedée par la migration des accès techniques, est la
        // seule accréditation système à ce jour.
        DB::table('accreditations')->where('label', 'Conception')->update(['systeme' => true]);
    }

    public function down(): void
    {
        Schema::table('accreditations', function (Blueprint $table) {
            $table->dropColumn('systeme');
        });
    }
};
