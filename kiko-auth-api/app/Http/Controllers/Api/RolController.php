<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RolResource;
use App\Models\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class RolController extends Controller
{
    // Rol que el auto-registro público asigna siempre (ver AuthController): no puede eliminarse
    private const ROL_CLIENTE_ID = 5;

    /**
     * Listar roles (catálogo)
     *
     * Admite `search` (por nombre, slug o ID) y `limit` (1-100, por defecto 20). Cada rol incluye sus permisos.
     *
     * Endpoint: GET /api/v1/roles
     */
    public function index(Request $request): JsonResponse
    {
        $query = Rol::with('permisos');

        // 1. Filtro de búsqueda con agrupación lógica (Logical Grouping)
        if ($request->filled('search')) {
            $criterio = trim((string) $request->input('search'));

            $query->where(function ($subQuery) use ($criterio) {
                $subQuery->where('nombre', 'LIKE', "%{$criterio}%")
                         ->orWhere('slug', 'LIKE', "%{$criterio}%");

                // Solo compara por ID si el criterio es numérico (MySQL castearía 'abc' o '1abc' a número)
                if (ctype_digit($criterio)) {
                    $subQuery->orWhere('id', (int) $criterio);
                }
            });
        }

        // 2. Control estricto de límite (entre 1 y 100 para evitar desbordes o limit=0)
        $limit = max(1, min((int) $request->integer('limit', 20), 100));

        // 3. Ejecución de la consulta
        $roles = $query->orderBy('id')->take($limit)->get();

        return response()->json([
            'estado' => 'exito',
            'total'  => $roles->count(),
            'datos'  => RolResource::collection($roles), // Para LISTAS usamos ::collection()
        ], Response::HTTP_OK);
    }

    /**
     * Ver un rol
     *
     * Responde 404 si el `id` no existe.
     *
     * Endpoint: GET /api/v1/roles/{id}
     */
    public function show(string $id): JsonResponse
    {
        $rol = Rol::with('permisos')->find($id);

        if (! $rol) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "El rol con identificador '{$id}' no fue localizado en el sistema.",
                'datos'   => null,
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Rol localizado correctamente.',
            'datos'   => new RolResource($rol), // Para UN registro usamos 'new'
        ], Response::HTTP_OK);
    }

    /**
     * Crear un rol
     *
     * Requiere el permiso `roles.gestionar`. Si no se envía `slug`, se genera a partir del nombre.
     * Opcionalmente asigna permisos con `permisos` (lista de ID de permiso).
     *
     * Endpoint: POST /api/v1/roles
     */
    public function store(Request $request): JsonResponse
    {
        // El slug se genera automáticamente si el cliente no lo envía
        $request->mergeIfMissing(['slug' => Str::slug((string) $request->input('nombre'))]);

        $validados = $request->validate([
            'nombre'      => ['required', 'string', 'max:60'],
            'slug'        => ['required', 'string', 'max:60', 'alpha_dash', 'unique:roles,slug'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'es_activo'   => ['sometimes', 'boolean'],
            'permisos'    => ['sometimes', 'array'],
            'permisos.*'  => ['integer', 'distinct', 'exists:permissions,id'],
        ], [
            'nombre.required'    => 'El nombre del rol es obligatorio.',
            'slug.unique'        => 'Este rol ya se encuentra registrado en el sistema.',
            'nombre.max'         => 'El nombre no debe superar los 60 caracteres.',
            'permisos.*.exists'  => 'Alguno de los permisos indicados no existe.',
        ]);

        $rol = Rol::create(collect($validados)->except('permisos')->all());

        if (isset($validados['permisos'])) {
            $rol->permisos()->sync($validados['permisos']);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Rol registrado satisfactoriamente.',
            'datos'   => new RolResource($rol->load('permisos')),
        ], Response::HTTP_CREATED);
    }

    /**
     * Actualizar un rol
     *
     * Requiere `roles.gestionar`. La regla `unique` ignora el propio ID, de modo que se puede reenviar
     * el mismo nombre/slug sin error. Si se envía `permisos`, reemplaza el conjunto actual.
     *
     * Endpoint: PUT /api/v1/roles/{id}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $rol = Rol::find($id);

        if (! $rol) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "No se puede editar: el rol con identificador '{$id}' no existe.",
                'datos'   => null,
            ], Response::HTTP_NOT_FOUND);
        }

        $validados = $request->validate([
            'nombre'      => ['required', 'string', 'max:60'],
            'slug'        => ['sometimes', 'string', 'max:60', 'alpha_dash', Rule::unique('roles', 'slug')->ignore($rol->id)],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'es_activo'   => ['sometimes', 'boolean'],
            'permisos'    => ['sometimes', 'array'],
            'permisos.*'  => ['integer', 'distinct', 'exists:permissions,id'],
        ], [
            'nombre.required' => 'El nombre del rol es obligatorio.',
            'slug.unique'     => 'Este identificador ya está asignado a otro rol registrado.',
        ]);

        $rol->update(collect($validados)->except('permisos')->all());

        if (isset($validados['permisos'])) {
            $rol->permisos()->sync($validados['permisos']);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Rol actualizado satisfactoriamente.',
            'datos'   => new RolResource($rol->load('permisos')),
        ], Response::HTTP_OK);
    }

    /**
     * Eliminar un rol
     *
     * Requiere `roles.gestionar`. 404 si no existe; 409 si todavía hay cuentas que usan ese rol
     * o si es el rol `cliente` que utiliza el auto-registro.
     *
     * Endpoint: DELETE /api/v1/roles/{id}
     */
    public function destroy(string $id): JsonResponse
    {
        $rol = Rol::find($id);

        if (! $rol) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "No se puede eliminar: el rol con identificador '{$id}' no existe.",
                'datos'   => null,
            ], Response::HTTP_NOT_FOUND);
        }

        // La FK users.rol_id es RESTRICT: se evita el error SQL 500 respondiendo 409
        if ($rol->id === self::ROL_CLIENTE_ID || $rol->usuarios()->exists()) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "No se puede eliminar: el rol '{$rol->nombre}' está en uso por cuentas o es un rol base del sistema.",
                'datos'   => null,
            ], Response::HTTP_CONFLICT);
        }

        $rol->delete(); // role_permissions se limpia por ON DELETE CASCADE

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => "El rol '{$rol->nombre}' fue eliminado del sistema.",
            'datos'   => null,
        ], Response::HTTP_OK);
    }
}
