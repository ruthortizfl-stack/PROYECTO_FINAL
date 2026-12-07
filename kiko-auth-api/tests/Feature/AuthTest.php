<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function datosRegistro(array $extra = []): array
    {
        return array_merge(['nombres' => 'Ana', 'apellidos' => 'Quispe Ruiz', 'email' => 'ana@kiko.com', 'password' => 'Clave1234'], $extra);
    }

    public function test_register_crea_cliente_y_cuenta_con_rol_cliente_y_devuelve_jwt(): void
    {
        $this->api('POST', '/auth/register', $this->datosRegistro(['telefono' => '987654321', 'tipo_documento' => 'DNI', 'numero_documento' => '71234567']))
             ->assertCreated()
             ->assertJsonStructure(['estado', 'access_token', 'token_type', 'expires_in', 'usuario' => ['id', 'email', 'rol', 'perfil_cliente']])
             ->assertJsonPath('usuario.rol.slug', 'cliente')
             ->assertJsonPath('usuario.perfil_cliente.nombres', 'Ana')
             ->assertJsonMissingPath('usuario.password');

        $cuenta = Usuario::where('email', 'ana@kiko.com')->first();
        $this->assertNotNull($cuenta->cliente_id);            // se creó también en `clientes`
        $this->assertNull($cuenta->empleado_id);
        $this->assertNotSame('Clave1234', $cuenta->password); // Hash::make
        $this->assertDatabaseHas('clientes', ['id' => $cuenta->cliente_id, 'numero_documento' => '71234567']);
    }

    public function test_register_ignora_rol_id_enviado_por_el_cliente(): void
    {
        $this->api('POST', '/auth/register', $this->datosRegistro(['rol_id' => 1]))->assertCreated();

        $this->assertSame('cliente', Usuario::where('email', 'ana@kiko.com')->first()->rol->slug); // nunca administrador
    }

    public function test_register_valida_422_y_correo_duplicado(): void
    {
        $this->api('POST', '/auth/register', ['email' => 'no-es-correo', 'password' => '123'])
             ->assertStatus(422)->assertJsonStructure(['estado', 'mensaje', 'errores' => ['nombres', 'apellidos', 'email', 'password']]);

        $this->api('POST', '/auth/register', $this->datosRegistro(['email' => 'admin@kiko.com']))
             ->assertStatus(422)->assertJsonValidationErrors('email', 'errores');

        // tipo_documento y numero_documento van juntos
        $this->api('POST', '/auth/register', $this->datosRegistro(['tipo_documento' => 'DNI']))
             ->assertStatus(422)->assertJsonValidationErrors('numero_documento', 'errores');
    }

    public function test_register_es_atomico_si_falla_la_cuenta_no_queda_cliente_huerfano(): void
    {
        Usuario::where('rol_id', 5)->delete();
        Rol::whereKey(5)->delete();   // sin rol base, la creación de la cuenta fallará dentro de la transacción
        $antes = Cliente::count();

        $this->api('POST', '/auth/register', $this->datosRegistro())->assertStatus(500)
             ->assertExactJson(['estado' => 'error', 'mensaje' => 'Fallo crítico al ejecutar la transacción de registro.']);

        $this->assertSame($antes, Cliente::count());          // rollback: el cliente NO quedó guardado
    }

    public function test_login_correcto_devuelve_token_y_registra_acceso_exitoso(): void
    {
        $this->api('POST', '/auth/login', ['email' => 'admin@kiko.com', 'password' => 'Admin123'])
             ->assertOk()
             ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'usuario' => ['rol' => ['permisos']]])
             ->assertJsonPath('token_type', 'bearer');

        $h = $this->admin()->accesos()->latest('id')->first();
        $this->assertSame('exitoso', $h->resultado);
        $this->assertNotNull($h->ip_address);
        $this->assertSame('admin@kiko.com', $h->email_intentado);
    }

    public function test_login_incorrecto_401_y_registra_fallido_con_correo_inexistente_tambien(): void
    {
        $this->api('POST', '/auth/login', ['email' => 'admin@kiko.com', 'password' => 'mala'])
             ->assertUnauthorized()->assertJsonPath('estado', 'error');
        $this->assertDatabaseHas('login_histories', ['user_id' => $this->admin()->id, 'resultado' => 'fallido', 'detalle' => 'Contraseña incorrecta']);

        // Correo que no existe: se registra con user_id NULL
        $this->api('POST', '/auth/login', ['email' => 'fantasma@kiko.com', 'password' => 'x'])->assertUnauthorized();
        $this->assertDatabaseHas('login_histories', ['user_id' => null, 'email_intentado' => 'fantasma@kiko.com', 'resultado' => 'fallido']);
    }

    public function test_login_rechaza_cuenta_inactiva_y_rol_desactivado(): void
    {
        $this->admin()->update(['es_activo' => false]);
        $this->api('POST', '/auth/login', ['email' => 'admin@kiko.com', 'password' => 'Admin123'])->assertUnauthorized();
        $this->assertDatabaseHas('login_histories', ['email_intentado' => 'admin@kiko.com', 'detalle' => 'Cuenta desactivada']);

        Rol::where('slug', 'cajero')->update(['es_activo' => false]);
        $this->api('POST', '/auth/login', ['email' => 'cajero@kiko.com', 'password' => 'Cajero123'])->assertUnauthorized();
        $this->assertDatabaseHas('login_histories', ['email_intentado' => 'cajero@kiko.com', 'detalle' => 'Rol desactivado']);
    }

    public function test_login_sin_datos_422(): void
    {
        $this->api('POST', '/auth/login', [])->assertStatus(422);
    }

    public function test_me_devuelve_perfil_de_empleado_o_de_cliente_sin_password(): void
    {
        $this->api('GET', '/auth/me', [], $this->tokenAdmin())
             ->assertOk()
             ->assertJsonPath('usuario.email', 'admin@kiko.com')
             ->assertJsonPath('usuario.perfil_empleado.codigo_empleado', 'EMP-001')
             ->assertJsonPath('usuario.rol.slug', 'administrador')
             ->assertJsonMissingPath('usuario.password')
             ->assertJsonMissingPath('usuario.updated_at');

        $this->api('GET', '/auth/me', [], $this->tokenCliente())
             ->assertOk()->assertJsonPath('usuario.perfil_cliente.nombres', 'Luis')->assertJsonPath('usuario.rol.permisos', []);
    }

    public function test_rutas_privadas_sin_token_401_json_aun_sin_header_accept(): void
    {
        foreach (['/auth/me', '/roles', '/empleados', '/permisos'] as $ruta) {
            $this->app['auth']->forgetGuards();
            $this->app['tymon.jwt']->unsetToken();
            $this->get("/api/v1{$ruta}")           // GET "normal", sin Accept: application/json
                 ->assertUnauthorized()
                 ->assertHeader('Content-Type', 'application/json')
                 ->assertJsonPath('estado', 'error');
        }
    }

    public function test_token_manipulado_401(): void
    {
        [$cabecera, $carga, $firma] = explode('.', $this->tokenAdmin());
        $pos = intdiv(strlen($firma), 2);
        $firma[$pos] = $firma[$pos] === 'A' ? 'B' : 'A';   // se altera un carácter del MEDIO de la firma

        $this->api('GET', '/auth/me', [], "{$cabecera}.{$carga}.{$firma}")->assertUnauthorized();
        $this->api('GET', '/auth/me', [], 'esto-no-es-un-jwt')->assertUnauthorized();
    }

    public function test_logout_revoca_token_en_blacklist_y_registra_el_evento(): void
    {
        $token = $this->tokenAdmin();

        $this->api('GET', '/auth/me', [], $token)->assertOk();
        $this->api('POST', '/auth/logout', [], $token)->assertOk();
        $this->api('GET', '/auth/me', [], $token)->assertUnauthorized();      // mismo token, ya revocado
        $this->api('GET', '/empleados', [], $token)->assertUnauthorized();

        $this->assertDatabaseHas('login_histories', ['user_id' => $this->admin()->id, 'resultado' => 'logout']);
    }

    public function test_un_token_vigente_deja_de_servir_si_la_cuenta_se_desactiva(): void
    {
        $token = $this->tokenCajero();
        $this->api('GET', '/auth/me', [], $token)->assertOk();

        Usuario::where('email', 'cajero@kiko.com')->update(['es_activo' => false]);

        $this->api('GET', '/auth/me', [], $token)->assertUnauthorized();   // el JWT era válido, pero la cuenta ya no
    }

    public function test_error_500_no_expone_trazas_ni_sql_aunque_app_debug_sea_true(): void
    {
        $this->assertTrue(config('app.debug'));
        Route::get('/api/v1/prueba-500', fn () => throw new \RuntimeException('SQLSTATE[42S02]: tabla secreta'));

        $r = $this->getJson('/api/v1/prueba-500')->assertStatus(500);

        $r->assertExactJson(['estado' => 'error', 'mensaje' => 'Error interno del servidor.']);
        $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
    }

    public function test_ruta_inexistente_404_y_metodo_no_permitido_405_en_json(): void
    {
        $this->getJson('/api/v1/no-existe')->assertNotFound()->assertJsonPath('estado', 'error');
        $this->getJson('/api/v1/auth/login')->assertStatus(405)->assertJsonPath('estado', 'error');
    }

    public function test_una_cuenta_no_puede_ser_de_empleado_y_cliente_a_la_vez(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Usuario::create([
            'empleado_id' => Empleado::where('codigo_empleado', 'EMP-004')->value('id'),
            'cliente_id'  => Cliente::first()->id,
            'rol_id' => 5, 'name' => 'Mixta', 'email' => 'mixta@kiko.com', 'password' => 'x',
        ]);
    }
}
