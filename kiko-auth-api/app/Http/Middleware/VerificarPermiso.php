<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autorización por permisos (roles -> role_permissions -> permissions).
 * Uso en rutas:  ->middleware('permiso:empleados.gestionar')   (con varios slugs basta con tener UNO)
 * Debe ejecutarse DESPUÉS de auth:api (primero identidad -> 401, luego permiso -> 403).
 */
final class VerificarPermiso
{
    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        /** @var Usuario|null $usuario */
        $usuario = auth('api')->user();

        foreach ($permisos as $permiso) {
            if ($usuario?->tienePermiso($permiso)) {
                return $next($request);
            }
        }

        return response()->json([
            'estado'  => 'error',
            'mensaje' => 'No autorizado. Su rol no tiene el permiso requerido para esta operación.',
        ], Response::HTTP_FORBIDDEN);
    }
}
