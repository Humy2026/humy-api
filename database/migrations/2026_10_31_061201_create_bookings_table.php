<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('carer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('carer_profile_id')->nullable()->constrained('profiles')->nullOnDelete();
            $table->foreignId('carer_service_id')->nullable()->constrained('carer_services')->nullOnDelete();
            $table->string('tipo_servicio', 30);
            $table->text('descripcion_servicio')->nullable();
            $table->date('fecha_servicio');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->string('zona_horaria', 50);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('duracion_minutos');
            $table->string('direccion_servicio');
            $table->text('notas')->nullable();
            $table->decimal('precio_hora', 10, 2);
            $table->decimal('precio_total', 12, 2);
            $table->char('moneda', 3);
            $table->string('estado', 20)->default('pendiente');
            $table->dateTime('respondida_en')->nullable();
            $table->dateTime('cancelada_en')->nullable();
            $table->dateTime('iniciada_en')->nullable();
            $table->dateTime('completada_en')->nullable();
            $table->string('motivo_rechazo', 500)->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->timestamps();
            $table->index(['carer_user_id', 'estado', 'starts_at']);
            $table->index(['customer_user_id', 'estado', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
