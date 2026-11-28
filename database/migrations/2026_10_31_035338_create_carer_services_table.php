<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carer_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->decimal('precio_hora', 10, 2);
            $table->decimal('precio_oferta', 10, 2)->nullable();
            $table->boolean('oferta_activa')->default(false);
            $table->text('descripcion')->nullable();
            $table->string('estado', 20)->default('inactivo');
            $table->timestamps();
            $table->unique(['profile_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carer_services');
    }
};
