<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('dia_semana');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->unsignedSmallInteger('duracion_minima_minutos')->default(60);
            $table->unsignedSmallInteger('aviso_previo_horas')->default(0);
            $table->string('zona_horaria', 50)->default('America/Bogota');
            $table->text('observaciones')->nullable();
            $table->timestamps();
            $table->index(['profile_id', 'dia_semana']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_slots');
    }
};
