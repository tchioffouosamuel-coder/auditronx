<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->boolean('assistant_actif')->default(false);
            $table->json('assistant_user_ids')->nullable();
            $table->unsignedInteger('assistant_fichier_caracteres')->default(12000);
            $table->unsignedInteger('assistant_xlsx_lignes')->default(250);
            $table->unsignedSmallInteger('assistant_xlsx_colonnes')->default(20);
            $table->unsignedSmallInteger('assistant_xlsx_feuilles')->default(4);
            $table->unsignedTinyInteger('assistant_fichiers_max')->default(4);
            $table->unsignedInteger('assistant_fichier_max_kb')->default(5120);
        });
    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table) {
            $table->dropColumn([
                'assistant_actif', 'assistant_user_ids', 'assistant_fichier_caracteres',
                'assistant_xlsx_lignes', 'assistant_xlsx_colonnes', 'assistant_xlsx_feuilles',
                'assistant_fichiers_max', 'assistant_fichier_max_kb',
            ]);
        });
    }
};
