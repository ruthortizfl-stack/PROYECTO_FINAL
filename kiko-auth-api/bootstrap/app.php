<?php

use App\Http\Middleware\CuentaActiva;
use App\Http\Middleware\VerificarPermiso;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Un invitado en la API nunca se redirige a una pantalla de login (no existe): se responde 401 JSON
        $middleware->redirectGuestsTo(fn () => null);

        // Alias usado en routes/api.php:  ->middleware('permiso:empleados.gestionar')
        $middleware->alias([
            'permiso' => VerificarPermiso::class,
            'activo'  => CuentaActiva::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {

        // 1. Toda petición bajo /api/* responde SIEMPRE en JSON (nunca HTML), aunque no envíe Accept: application/json
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        // 2. 401 Unauthorized: sin token, token inválido, expirado o revocado en la blacklist
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'estado'  => 'error',
                    'mensaje' => 'No autenticado. Debe enviar un encabezado Authorization: Bearer {token} válido.',
                ], Response::HTTP_UNAUTHORIZED);
            }
        });

        // 3. 422 Unprocessable Entity: errores de validación con el detalle por campo
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'estado'  => 'error',
                    'mensaje' => 'Los datos enviados no son válidos.',
                    'errores' => $e->errors(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        });

        // 4. 404 Not Found: ID inexistente (findOrFail) o ruta que no existe
        //    Laravel convierte ModelNotFoundException en NotFoundHttpException antes de llegar aquí.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                $mensaje = $e->getPrevious() instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                    ? 'El recurso solicitado no existe en el sistema.'
                    : 'La ruta solicitada no existe.';

                return response()->json(['estado' => 'error', 'mensaje' => $mensaje], Response::HTTP_NOT_FOUND);
            }
        });

        // 5. 405 Method Not Allowed
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'estado'  => 'error',
                    'mensaje' => 'Método HTTP no permitido para esta ruta.',
                ], Response::HTTP_METHOD_NOT_ALLOWED);
            }
        });

        // 6. 500 Internal Server Error: respuesta genérica, SIN vistas HTML, SIN trazas ni SQL (aunque APP_DEBUG=true).
        //    El detalle real queda solo en storage/logs/laravel.log
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                $codigo = $e instanceof HttpExceptionInterface
                    ? $e->getStatusCode()
                    : Response::HTTP_INTERNAL_SERVER_ERROR;

                return response()->json([
                    'estado'  => 'error',
                    'mensaje' => $codigo === Response::HTTP_INTERNAL_SERVER_ERROR
                        ? 'Error interno del servidor.'
                        : (Response::$statusTexts[$codigo] ?? 'Error en la solicitud.'),
                ], $codigo);
            }
        });
    })->create();
