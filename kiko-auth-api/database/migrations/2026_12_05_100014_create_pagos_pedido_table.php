<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();  // quién cobró
            $table->enum('metodo_pago', ['efectivo', 'yape', 'plin', 'tarjeta', 'transferencia', 'otro']);
            $table->decimal('monto', 10, 2);
            $table->enum('estado_pago', ['pendiente', 'confirmado', 'rechazado', 'anulado'])->default('pendiente');
            $table->string('referencia_operacion', 100)->nullable();
            $table->dateTime('fecha_pago');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_pedido');
    }
};
