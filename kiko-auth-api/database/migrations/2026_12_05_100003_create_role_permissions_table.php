<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            // PK compuesta: un permiso no puede asignarse dos veces al mismo rol
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('permiso_id')->constrained('permissions')->cascadeOnDelete()->cascadeOnUpdate();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->primary(['rol_id', 'permiso_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
