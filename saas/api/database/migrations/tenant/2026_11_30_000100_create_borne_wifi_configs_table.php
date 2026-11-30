<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borne_wifi_configs', function (Blueprint $table) {
            $table->id();
            $table->text('reseaux');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('borne_wifi_configs');
    }
};
