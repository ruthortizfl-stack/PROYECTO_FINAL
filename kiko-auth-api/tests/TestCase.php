<?php

namespace Tests;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Petición JSON; olvida el guard y el token JWT de la petición anterior (en tests todo corre en un solo proceso). */
    protected function api(string $metodo, string $uri, array $datos = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->flushHeaders();   // withHeaders() acumula: sin esto el token de la llamada anterior se filtra a la siguiente

        return $this->withHeaders($token ? ['Authorization' => "Bearer {$token}"] : [])
            ->json($metodo, "/api/v1{$uri}", $datos);
    }

    protected function tokenDe(string $email, string $clave): string
    {
        return $this->api('POST', '/auth/login', ['email' => $email, 'password' => $clave])
            ->assertOk()->json('access_token');
    }

    protected function tokenAdmin(): string   { return $this->tokenDe('admin@kiko.com', 'Admin123'); }
    protected function tokenCajero(): string  { return $this->tokenDe('cajero@kiko.com', 'Cajero123'); }
    protected function tokenMozo(): string    { return $this->tokenDe('mozo@kiko.com', 'Mozo12345'); }
    protected function tokenCliente(): string { return $this->tokenDe('cliente@kiko.com', 'Cliente123'); }

    protected function admin(): Usuario
    {
        return Usuario::where('email', 'admin@kiko.com')->firstOrFail();
    }
}
