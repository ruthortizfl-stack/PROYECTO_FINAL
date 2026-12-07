<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmpleadoController;
use App\Http\Controllers\Api\PermisoController;
use App\Http\Controllers\Api\RolController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {

    // =========================================================================
    // 1. ZONA PÚBLICA: no exige token Bearer
    //    POST obliga a que Email y Password viajen en el Body JSON (nunca en la URL)
    // =========================================================================
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    // =========================================================================
    // 2. ZONA PRIVADA: filtrada por middleware('auth:api')  -> sin token válido: 401
    // =========================================================================
    //    'activo' = la cuenta (y su rol) siguen habilitados: un token de una cuenta desactivada deja de servir
    Route::middleware(['auth:api', 'activo'])->group(function (): void {

        // Sesión del usuario autenticado
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Roles: lectura para todo usuario autenticado, escritura con permiso (403 si no lo tiene)
        Route::get('/roles', [RolController::class, 'index']);
        Route::get('/roles/{id}', [RolController::class, 'show']);
        Route::middleware('permiso:roles.gestionar')->group(function (): void {
            Route::get('/permisos', [PermisoController::class, 'index']);   // catálogo de permisos
            Route::post('/roles', [RolController::class, 'store']);
            Route::put('/roles/{id}', [RolController::class, 'update']);
            Route::delete('/roles/{id}', [RolController::class, 'destroy']);
        });

        // Empleados (recurso principal): lectura con 'empleados.ver', escritura con 'empleados.gestionar'
        Route::middleware('permiso:empleados.ver,empleados.gestionar')->group(function (): void {
            Route::get('/empleados', [EmpleadoController::class, 'index']);
            Route::get('/empleados/{id}', [EmpleadoController::class, 'show']);
        });
        Route::middleware('permiso:empleados.gestionar')->group(function (): void {
            Route::post('/empleados', [EmpleadoController::class, 'store']);
            Route::put('/empleados/{id}', [EmpleadoController::class, 'update']);     // PUT: campos completos
            Route::patch('/empleados/{id}', [EmpleadoController::class, 'update']);   // PATCH: campos parciales
            Route::delete('/empleados/{id}', [EmpleadoController::class, 'destroy']);
        });
    });
});
