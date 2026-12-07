<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // Una cuenta pertenece a un empleado O a un cliente (o a ninguno: cuenta administrativa)
            $table->foreignId('empleado_id')->nullable()->unique()->constrained('empleados')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('cliente_id')->nullable()->unique()->constrained('clientes')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('rol_id')->constrained('roles')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('name', 150);
            $table->string('email', 150)->unique();
            $table->string('password', 255);                // hash Bcrypt, nunca texto plano
            $table->boolean('es_activo')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
