<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmpleadoResource;
use App\Models\Empleado;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recurso principal del proyecto. Los datos laborales viven en `empleados` y las credenciales en `users`
 * (vinculadas por users.empleado_id). El estado de la cuenta depende del estado laboral del empleado.
 */
class EmpleadoController extends Controller
{
    /**
     * Listar empleados
     *
     * Requiere `empleados.ver`. Admite `search` (código, nombres, apellidos, documento o correo),
     * `estado` (activo, inactivo, suspendido) y `limit` (1-100, por defecto 20).
     *
     * Endpoint: GET /api/v1/empleados
     */
    public function index(Request $request): JsonResponse
    {
        $query = Empleado::with('usuario.rol');

        // Búsqueda cruzada con agrupación lógica (el filtro por estado no se rompe con los OR)
        if ($request->filled('search')) {
            $criterio = trim((string) $request->input('search'));

            $query->where(function ($sub) use ($criterio) {
                $sub->where('codigo_empleado', 'LIKE', "%{$criterio}%")
                    ->orWhere('nombres', 'LIKE', "%{$criterio}%")
                    ->orWhere('apellidos', 'LIKE', "%{$criterio}%")
                    ->orWhere('numero_documento', $criterio)
                    ->orWhereHas('usuario', fn ($q) => $q->where('email', 'LIKE', "%{$criterio}%"));
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', (string) $request->input('estado'));
        }

        $limit = max(1, min((int) $request->integer('limit', 20), 100));
        $empleados = $query->orderBy('id', 'desc')->take($limit)->get();

        return response()->json([
            'estado' => 'exito',
            'total'  => $empleados->count(),
            'datos'  => EmpleadoResource::collection($empleados),
        ], Response::HTTP_OK);
    }

    /**
     * Ver un empleado
     *
     * Requiere `empleados.ver`. Responde 404 si el `id` no existe o fue dado de baja.
     *
     * Endpoint: GET /api/v1/empleados/{id}
     */
    public function show(string $id): JsonResponse
    {
        $empleado = Empleado::with('usuario.rol')->find($id);

        if (! $empleado) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "El empleado con identificador '{$id}' no existe en el sistema.",
                'datos'   => null,
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Empleado localizado correctamente.',
            'datos'   => new EmpleadoResource($empleado),
        ], Response::HTTP_OK);
    }

    /**
     * Registrar un empleado con su cuenta
     *
     * Requiere `empleados.gestionar`. A diferencia del auto-registro, aquí el administrador autenticado
     * SÍ asigna dinámicamente el `rol_id`. Crea `empleados` + `users` en una transacción atómica.
     *
     * Endpoint: POST /api/v1/empleados
     */
    public function store(Request $request): JsonResponse
    {
        $validados = $request->validate([
            'codigo_empleado'    => ['required', 'string', 'max:20', 'unique:empleados,codigo_empleado'],
            'tipo_documento'     => ['required', Rule::in(['DNI', 'CE', 'PASAPORTE'])],
            'numero_documento'   => ['required', 'string', 'max:20', 'unique:empleados,numero_documento'],
            'nombres'            => ['required', 'string', 'max:100'],
            'apellidos'          => ['required', 'string', 'max:100'],
            'telefono'           => ['nullable', 'string', 'max:20'],
            'direccion'          => ['nullable', 'string', 'max:255'],
            'cargo'              => ['required', 'string', 'max:80'],
            'fecha_contratacion' => ['nullable', 'date'],
            'email'              => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password'           => ['required', 'string', 'min:8'],
            'rol_id'             => ['required', 'integer', 'exists:roles,id'],
        ], [
            'codigo_empleado.unique'  => 'El código de empleado ya está en uso.',
            'numero_documento.unique' => 'El número de documento ya está registrado.',
            'email.unique'            => 'El correo ya está en uso por otra cuenta.',
            'email.email'             => 'El formato del correo electrónico no es válido.',
            'rol_id.exists'           => 'El rol indicado no existe en el catálogo.',
        ]);

        try {
            $empleado = DB::transaction(function () use ($validados): Empleado {
                // Inserción en 'empleados' (datos laborales)
                $empleado = Empleado::create([
                    'codigo_empleado'    => $validados['codigo_empleado'],
                    'tipo_documento'     => $validados['tipo_documento'],
                    'numero_documento'   => $validados['numero_documento'],
                    'nombres'            => $validados['nombres'],
                    'apellidos'          => $validados['apellidos'],
                    'telefono'           => $validados['telefono'] ?? null,
                    'direccion'          => $validados['direccion'] ?? null,
                    'cargo'              => $validados['cargo'],
                    'fecha_contratacion' => $validados['fecha_contratacion'] ?? null,
                    'estado'             => 'activo',
                ]);

                // Inserción en 'users' (credenciales)
                Usuario::create([
                    'empleado_id' => $empleado->id,
                    'rol_id'      => $validados['rol_id'],
                    'name'        => $empleado->nombre_completo,
                    'email'       => $validados['email'],
                    'password'    => Hash::make($validados['password']),
                    'es_activo'   => true,
                ]);

                return $empleado->load('usuario.rol');
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'Fallo crítico al ejecutar la transacción de registro.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Empleado registrado satisfactoriamente.',
            'datos'   => new EmpleadoResource($empleado),
        ], Response::HTTP_CREATED);
    }

    /**
     * Actualizar un empleado
     *
     * Requiere `empleados.gestionar`. `PUT` exige los campos completos; `PATCH` acepta parciales.
     * Las reglas `unique` ignoran el propio registro. `password` solo se re-encripta si se envía.
     * El `estado` laboral gobierna la cuenta: solo `activo` permite iniciar sesión.
     * Si el empleado aún no tiene cuenta y se envían datos de cuenta, se crea (email, password y rol_id obligatorios).
     *
     * Endpoint: PUT/PATCH /api/v1/empleados/{id}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $empleado = Empleado::with('usuario')->find($id);

        if (! $empleado) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "No se puede editar: el empleado con identificador '{$id}' no existe.",
                'datos'   => null,
            ], Response::HTTP_NOT_FOUND);
        }

        $usuario = $empleado->usuario;

        $reglaBase = $request->isMethod('PATCH') ? 'sometimes' : 'required';

        // Con cuenta: igual que el resto de campos. Sin cuenta: solo se exige si el cliente intenta crearla.
        $intentaCuenta   = $request->hasAny(['email', 'password', 'rol_id']);
        $reglaCuenta     = $usuario !== null ? $reglaBase : ($intentaCuenta ? 'required' : 'sometimes');
        $reglaPassword   = $usuario !== null ? 'sometimes' : $reglaCuenta;

        $validados = $request->validate([
            'codigo_empleado'    => [$reglaBase, 'string', 'max:20', Rule::unique('empleados', 'codigo_empleado')->ignore($empleado->id)],
            'tipo_documento'     => [$reglaBase, Rule::in(['DNI', 'CE', 'PASAPORTE'])],
            'numero_documento'   => [$reglaBase, 'string', 'max:20', Rule::unique('empleados', 'numero_documento')->ignore($empleado->id)],
            'nombres'            => [$reglaBase, 'string', 'max:100'],
            'apellidos'          => [$reglaBase, 'string', 'max:100'],
            'telefono'           => ['sometimes', 'nullable', 'string', 'max:20'],
            'direccion'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'cargo'              => [$reglaBase, 'string', 'max:80'],
            'fecha_contratacion' => ['sometimes', 'nullable', 'date'],
            'estado'             => ['sometimes', Rule::in(['activo', 'inactivo', 'suspendido'])],
            'email'              => [$reglaCuenta, 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($usuario?->id)],
            'password'           => [$reglaPassword, 'nullable', 'string', 'min:8'],
            'rol_id'             => [$reglaCuenta, 'integer', 'exists:roles,id'],
        ], [
            'codigo_empleado.unique'  => 'El código de empleado ya está en uso.',
            'numero_documento.unique' => 'El número de documento ya está registrado.',
            'email.unique'            => 'El correo ya está en uso por otra cuenta.',
            'rol_id.exists'           => 'El rol indicado no existe en el catálogo.',
        ]);

        try {
            DB::transaction(function () use ($empleado, $usuario, $validados): void {
                // 1. Datos para la tabla 'empleados'
                $datosEmpleado = array_intersect_key($validados, array_flip([
                    'codigo_empleado', 'tipo_documento', 'numero_documento', 'nombres', 'apellidos',
                    'telefono', 'direccion', 'cargo', 'fecha_contratacion', 'estado',
                ]));

                if ($datosEmpleado !== []) {
                    $empleado->update($datosEmpleado);
                }

                // 2. Datos para la tabla 'users'
                $datosUsuario = array_intersect_key($validados, array_flip(['email', 'rol_id']));

                // Re-encriptar SOLO si llegó una contraseña nueva
                if (! empty($validados['password'])) {
                    $datosUsuario['password'] = Hash::make($validados['password']);
                }

                // El estado laboral gobierna la cuenta: solo un empleado 'activo' puede iniciar sesión
                if (isset($validados['estado'])) {
                    $datosUsuario['es_activo'] = $validados['estado'] === 'activo';
                }

                // El nombre de la cuenta sigue al nombre del empleado
                if (isset($validados['nombres']) || isset($validados['apellidos'])) {
                    $datosUsuario['name'] = $empleado->nombre_completo;
                }

                if ($usuario !== null) {
                    if ($datosUsuario !== []) {
                        $usuario->update($datosUsuario);
                    }
                } elseif (isset($datosUsuario['email'])) {
                    Usuario::create($datosUsuario + [
                        'empleado_id' => $empleado->id,
                        'name'        => $empleado->nombre_completo,
                        'es_activo'   => $empleado->estado === 'activo',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'Error al actualizar el registro transaccional.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Información del empleado actualizada satisfactoriamente.',
            'datos'   => new EmpleadoResource(Empleado::with('usuario.rol')->find($empleado->id)),
        ], Response::HTTP_OK);
    }

    /**
     * Dar de baja un empleado (eliminación lógica)
     *
     * Requiere `empleados.gestionar`. 404 si no existe; 409 si intenta darse de baja a sí mismo.
     * No se borra físicamente (conserva el historial de pedidos y pagos): el empleado queda con
     * `deleted_at`, estado `inactivo` y su cuenta desactivada.
     *
     * Endpoint: DELETE /api/v1/empleados/{id}
     */
    public function destroy(string $id): JsonResponse
    {
        $empleado = Empleado::with('usuario')->find($id);

        if (! $empleado) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => "No se puede eliminar: el empleado con identificador '{$id}' no existe.",
                'datos'   => null,
            ], Response::HTTP_NOT_FOUND);
        }

        if ($empleado->usuario !== null && $empleado->usuario->id === auth('api')->id()) {
            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'No puede darse de baja a sí mismo mientras está autenticado.',
                'datos'   => null,
            ], Response::HTTP_CONFLICT);
        }

        try {
            DB::transaction(function () use ($empleado): void {
                $empleado->usuario?->update(['es_activo' => false]);
                $empleado->update(['estado' => 'inactivo']);
                $empleado->delete(); // SoftDeletes: rellena deleted_at
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'No fue posible completar la baja del empleado.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => "El empleado '{$id}' fue dado de baja (eliminación lógica) y su cuenta quedó desactivada.",
            'datos'   => null,
        ], Response::HTTP_OK);
    }
}
