<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UsuarioResource;
use App\Models\Cliente;
use App\Models\LoginHistory;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class AuthController extends Controller
{
    // Rol asignado por el servidor en el auto-registro público (seeder: id 5 = cliente). Evita la escalada de privilegios.
    private const ROL_CLIENTE_ID = 5;

    /**
     * Auto-registro público
     *
     * Crea el Cliente y su cuenta de acceso en una sola transacción atómica y devuelve un token JWT.
     * Cualquier `rol_id` enviado en el cuerpo se ignora: el rol `cliente` lo fija el servidor.
     *
     * Ruta: POST /api/v1/auth/register
     *
     * @unauthenticated
     */
    public function register(Request $request): JsonResponse
    {
        // Validación fuera del try-catch para que Laravel retorne HTTP 422 automáticamente
        $validados = $request->validate([
            'nombres'          => ['required', 'string', 'max:100'],
            'apellidos'        => ['required', 'string', 'max:100'],
            'email'            => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password'         => ['required', 'string', 'min:8'],
            'telefono'         => ['nullable', 'string', 'max:20'],
            'tipo_documento'   => ['nullable', Rule::in(['DNI', 'CE', 'RUC', 'PASAPORTE']), 'required_with:numero_documento'],
            'numero_documento' => ['nullable', 'string', 'max:20', 'required_with:tipo_documento'],
        ], [
            'email.unique'   => 'El correo ya está en uso por otra cuenta.',
            'email.email'    => 'El formato del correo electrónico no es válido.',
            'password.min'   => 'La contraseña debe tener al menos 8 caracteres.',
            'tipo_documento.in' => 'El tipo de documento debe ser DNI, CE, RUC o PASAPORTE.',
        ]);

        try {
            // Transacción atómica: persiste en 'clientes' y luego en 'users'
            $usuario = DB::transaction(function () use ($validados): Usuario {
                $cliente = Cliente::create([
                    'tipo_documento'   => $validados['tipo_documento'] ?? null,
                    'numero_documento' => $validados['numero_documento'] ?? null,
                    'nombres'          => $validados['nombres'],
                    'apellidos'        => $validados['apellidos'],
                    'telefono'         => $validados['telefono'] ?? null,
                    'email'            => $validados['email'],
                ]);

                return Usuario::create([
                    'cliente_id' => $cliente->id,
                    'rol_id'     => self::ROL_CLIENTE_ID,                 // <- constante, NO viene del request
                    'name'       => trim("{$validados['nombres']} {$validados['apellidos']}"),
                    'email'      => $validados['email'],
                    'password'   => Hash::make($validados['password']),
                    'es_activo'  => true,
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('Error en AuthController@register: ' . $e->getMessage());

            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'Fallo crítico al ejecutar la transacción de registro.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // Emisión inmediata del Token JWT para la cuenta recién creada
        $token = auth('api')->login($usuario);
        $this->registrarAcceso($usuario->email, $usuario, 'exitoso', 'Registro público');

        return $this->respuestaConToken($token, $usuario, 'Cliente registrado y autenticado satisfactoriamente.', Response::HTTP_CREATED);
    }

    /**
     * Inicio de sesión
     *
     * Único para cualquier cuenta activa (personal o cliente). Solo entran cuentas con `es_activo = 1`
     * y con rol activo. Cada intento (también con correos inexistentes) queda en `login_histories`.
     *
     * Ruta: POST /api/v1/auth/login
     *
     * @unauthenticated
     */
    public function login(Request $request): JsonResponse
    {
        $validados = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $credenciales = [
            'email'     => $validados['email'],
            'password'  => $validados['password'],
            'es_activo' => 1,
        ];

        $token = auth('api')->attempt($credenciales);
        $cuenta = Usuario::with('rol')->where('email', $validados['email'])->first();

        // Cuenta activa con credenciales correctas, pero su rol fue deshabilitado
        if ($token && $cuenta?->rol !== null && ! $cuenta->rol->es_activo) {
            auth('api')->logout();
            $token = false;
        }

        if (! $token) {
            // El motivo exacto se guarda SOLO en el historial; al cliente se le responde un mensaje genérico
            $detalle = match (true) {
                $cuenta === null                                 => 'Correo no registrado',
                ! $cuenta->es_activo                             => 'Cuenta desactivada',
                $cuenta->rol !== null && ! $cuenta->rol->es_activo => 'Rol desactivado',
                default                                          => 'Contraseña incorrecta',
            };
            $this->registrarAcceso($validados['email'], $cuenta, 'fallido', $detalle);

            return response()->json([
                'estado'  => 'error',
                'mensaje' => 'Correo, contraseña incorrectos o usuario inactivo.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $this->registrarAcceso($validados['email'], $cuenta, 'exitoso');

        return $this->respuestaConToken($token, $cuenta, 'Inicio de sesión correcto.', Response::HTTP_OK);
    }

    /**
     * Perfil del usuario autenticado
     *
     * Devuelve la cuenta con su rol (y permisos) y su perfil de empleado o de cliente.
     *
     * Ruta: GET /api/v1/auth/me (Protegida por middleware auth:api)
     */
    public function me(): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = auth('api')->user();
        $usuario->load(['rol.permisos', 'empleado', 'cliente']);

        return response()->json([
            'estado'  => 'exito',
            'usuario' => UsuarioResource::make($usuario),
        ], Response::HTTP_OK);
    }

    /**
     * Cerrar sesión
     *
     * Revoca el token actual enviándolo a la lista negra (blacklist): deja de ser válido de inmediato.
     *
     * Ruta: POST /api/v1/auth/logout (Protegida por middleware auth:api)
     */
    public function logout(): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = auth('api')->user();
        $this->registrarAcceso($usuario->email, $usuario, 'logout');

        auth('api')->logout();

        return response()->json([
            'estado'  => 'exito',
            'mensaje' => 'Sesión cerrada correctamente. El token ha sido revocado.',
        ], Response::HTTP_OK);
    }

    // -------------------------------------------------------------------------

    private function respuestaConToken(string $token, Usuario $usuario, string $mensaje, int $codigo): JsonResponse
    {
        $usuario->load(['rol.permisos', 'empleado', 'cliente']);

        return response()->json([
            'estado'       => 'exito',
            'mensaje'      => $mensaje,
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => (int) config('jwt.ttl') * 60,
            'usuario'      => UsuarioResource::make($usuario),
        ], $codigo);
    }

    /** Registrar el evento nunca debe tumbar la operación principal: se aísla en try-catch. */
    private function registrarAcceso(string $email, ?Usuario $cuenta, string $resultado, ?string $detalle = null): void
    {
        try {
            LoginHistory::create([
                'user_id'         => $cuenta?->id,            // NULL si el correo no existe
                'email_intentado' => $email,
                'resultado'       => $resultado,              // exitoso | fallido | logout
                'ip_address'      => request()->ip(),
                'user_agent'      => request()->userAgent(),
                'detalle'         => $detalle,
                'fecha_acceso'    => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar el acceso: ' . $e->getMessage());
        }
    }
}
