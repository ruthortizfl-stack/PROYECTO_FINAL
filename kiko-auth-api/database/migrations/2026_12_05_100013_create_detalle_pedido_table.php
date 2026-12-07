<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('detalle_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('plato_id')->constrained('platos')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedSmallInteger('cantidad');
            $table->decimal('precio_unitario', 10, 2);       // precio cobrado en ese momento (no cambia si el plato sube de precio)
            $table->decimal('subtotal', 10, 2);
            $table->string('observaciones', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detalle_pedido');
    }
};
