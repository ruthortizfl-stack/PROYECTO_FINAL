<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('mesa_id')->nullable()->constrained('mesas')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();  // cuenta que registró el pedido
            $table->string('codigo_pedido', 30)->unique();
            $table->enum('tipo_pedido', ['salon', 'para_llevar', 'delivery'])->default('salon');
            $table->enum('estado_pedido', ['pendiente', 'confirmado', 'en_preparacion', 'listo', 'entregado', 'cancelado'])->default('pendiente');
            $table->dateTime('fecha_pedido');
            $table->string('nombre_contacto', 150)->nullable();
            $table->string('telefono_contacto', 20)->nullable();
            $table->string('direccion_entrega', 255)->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('descuento', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('observaciones', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
