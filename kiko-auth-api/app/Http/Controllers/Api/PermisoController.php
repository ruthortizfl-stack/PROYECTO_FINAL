<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermisoResource;
use App\Models\Permiso;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PermisoController extends Controller
{
    /**
     * Catálogo de permisos
     *
     * Requiere `roles.gestionar`. Útil para saber qué `id` se pueden asignar al crear o editar un rol.
     *
     * Endpoint: GET /api/v1/permisos
     */
    public function index(): JsonResponse
    {
        $permisos = Permiso::orderBy('slug')->get();

        return response()->json([
            'estado' => 'exito',
            'total'  => $permisos->count(),
            'datos'  => PermisoResource::collection($permisos),
        ], Response::HTTP_OK);
    }
}
