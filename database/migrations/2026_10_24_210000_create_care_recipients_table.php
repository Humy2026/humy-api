<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('care_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->string('nombre');
            $table->string('tipo_cuidado', 30);
            $table->string('rol', 100)->nullable();
            $table->string('especificacion')->nullable();
            $table->unsignedTinyInteger('edad')->nullable();
            $table->text('movilidad')->nullable();
            $table->text('medicacion')->nullable();
            $table->text('alergias')->nullable();
            $table->text('diagnostico')->nullable();
            $table->string('contacto_emergencia')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_recipients');
    }
};
