<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('mesa_id')->nullable()->constrained('mesas')->restrictOnDelete()->cascadeOnUpdate();
            $table->dateTime('fecha_reserva');
            $table->unsignedSmallInteger('duracion_minutos')->default(90);   // permite detectar reservas que se solapan
            $table->unsignedTinyInteger('cantidad_personas');
            $table->enum('estado', ['pendiente', 'confirmada', 'atendida', 'cancelada', 'no_asistio'])->default('pendiente');
            $table->string('observaciones', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas');
    }
};
