<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un JWT sigue siendo criptográficamente válido hasta que expira, aunque la cuenta se desactive.
 * Este middleware consulta el estado ACTUAL de la cuenta (y de su rol) en cada petición privada:
 * si fue desactivada, el token deja de servir al instante (401).
 */
final class CuentaActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Usuario|null $usuario */
        $usuario = auth('api')->user();

        if ($usuario !== null && (! $usuario->es_activo || ($usuario->rol !== null && ! $usuario->rol->es_activo))) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'La cuenta o su rol se encuentran desactivados.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
