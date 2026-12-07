<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmpleadoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function datos(array $extra = []): array
    {
        return array_merge([
            'codigo_empleado' => 'EMP-100', 'tipo_documento' => 'DNI', 'numero_documento' => '45000100',
            'nombres' => 'Carla', 'apellidos' => 'Nueva Rojas', 'cargo' => 'Cocinero',
            'email' => 'carla@kiko.com', 'password' => 'Clave1234', 'rol_id' => 4,
        ], $extra);
    }

    private function id(string $codigo): int
    {
        return Empleado::where('codigo_empleado', $codigo)->value('id');
    }

    public function test_index_devuelve_coleccion_por_resource_sin_columnas_crudas(): void
    {
        $this->api('GET', '/empleados', [], $this->tokenAdmin())
             ->assertOk()
             ->assertJsonStructure(['estado', 'total', 'datos' => [['id', 'codigo_empleado', 'nombres', 'nombre_completo', 'cargo', 'estado', 'cuenta_usuario']]])
             ->assertJsonCount(6, 'datos')
             ->assertJsonMissingPath('datos.0.cuenta_usuario.password')
             ->assertJsonMissingPath('datos.0.updated_at')
             ->assertJsonMissingPath('datos.0.deleted_at');
    }

    public function test_index_busqueda_filtro_y_limite(): void
    {
        $t = $this->tokenAdmin();
        $this->api('GET', '/empleados?search=Sofía', [], $t)->assertOk()->assertJsonCount(1, 'datos');
        $this->api('GET', '/empleados?search=mozo@kiko.com', [], $t)->assertOk()->assertJsonCount(1, 'datos');
        $this->api('GET', '/empleados?limit=3', [], $t)->assertOk()->assertJsonCount(3, 'datos');
        $this->api('GET', '/empleados?search=Mendoza&estado=inactivo', [], $t)->assertOk()->assertJsonCount(0, 'datos');
    }

    public function test_show_200_y_404(): void
    {
        $t = $this->tokenAdmin();
        $this->api('GET', '/empleados/' . $this->id('EMP-001'), [], $t)->assertOk()
             ->assertJsonPath('datos.nombres', 'Juan')->assertJsonPath('datos.cuenta_usuario.rol.slug', 'administrador');
        $this->api('GET', '/empleados/9999', [], $t)->assertNotFound()->assertJsonPath('estado', 'error')->assertJsonPath('datos', null);
    }

    public function test_store_201_admin_asigna_rol_dinamicamente(): void
    {
        $this->api('POST', '/empleados', $this->datos(), $this->tokenAdmin())
             ->assertCreated()
             ->assertJsonPath('datos.cuenta_usuario.rol.slug', 'cocina')   // rol_id = 4 elegido por el admin
             ->assertJsonPath('datos.estado', 'activo')
             ->assertJsonMissingPath('datos.cuenta_usuario.password');

        $cuenta = Usuario::where('email', 'carla@kiko.com')->first();
        $this->assertTrue(Hash::check('Clave1234', $cuenta->password));
        $this->assertSame('Carla Nueva Rojas', $cuenta->name);
        $this->assertNull($cuenta->cliente_id);
    }

    public function test_store_422_validaciones(): void
    {
        $t = $this->tokenAdmin();
        $this->api('POST', '/empleados', [], $t)->assertStatus(422)
             ->assertJsonStructure(['errores' => ['codigo_empleado', 'numero_documento', 'nombres', 'apellidos', 'cargo', 'email', 'password', 'rol_id']]);
        $this->api('POST', '/empleados', $this->datos(['email' => 'admin@kiko.com']), $t)->assertStatus(422)->assertJsonValidationErrors('email', 'errores');
        $this->api('POST', '/empleados', $this->datos(['codigo_empleado' => 'EMP-001']), $t)->assertStatus(422);
        $this->api('POST', '/empleados', $this->datos(['numero_documento' => '40111111']), $t)->assertStatus(422);
        $this->api('POST', '/empleados', $this->datos(['rol_id' => 999]), $t)->assertStatus(422);
        $this->api('POST', '/empleados', $this->datos(['tipo_documento' => 'RUC']), $t)->assertStatus(422);
    }

    public function test_403_si_el_rol_no_tiene_permiso_y_401_sin_token(): void
    {
        // Escritura: cajero, mozo y cliente NO tienen empleados.gestionar
        foreach (['tokenCajero', 'tokenMozo', 'tokenCliente'] as $quien) {
            $this->api('POST', '/empleados', $this->datos(), $this->$quien())->assertForbidden()->assertJsonPath('estado', 'error');
        }
        $this->assertDatabaseMissing('empleados', ['codigo_empleado' => 'EMP-100']);

        // Lectura: tampoco tienen empleados.ver (datos personales protegidos)
        $this->api('GET', '/empleados', [], $this->tokenCliente())->assertForbidden();
        $this->api('GET', '/empleados/1', [], $this->tokenMozo())->assertForbidden();

        $this->api('POST', '/empleados', $this->datos())->assertUnauthorized();
    }

    public function test_update_put_unique_ignora_el_propio_registro(): void
    {
        $t = $this->tokenAdmin();
        $id = $this->id('EMP-003');
        $completo = ['codigo_empleado' => 'EMP-003', 'tipo_documento' => 'DNI', 'numero_documento' => '40333333',
                     'nombres' => 'Sofía', 'apellidos' => 'Vega T.', 'cargo' => 'Mozo', 'email' => 'mozo@kiko.com', 'rol_id' => 3];

        // Reenvía su MISMO código, documento y correo: no debe fallar por unique
        $this->api('PUT', "/empleados/{$id}", $completo, $t)->assertOk()->assertJsonPath('datos.apellidos', 'Vega T.');
        $this->assertSame('Sofía Vega T.', Usuario::where('email', 'mozo@kiko.com')->value('name'));   // el nombre de la cuenta sigue al empleado

        // Datos de OTRO empleado / cuenta: sí falla
        $this->api('PUT', "/empleados/{$id}", array_merge($completo, ['codigo_empleado' => 'EMP-001']), $t)->assertStatus(422);
        $this->api('PUT', "/empleados/{$id}", array_merge($completo, ['numero_documento' => '40111111']), $t)->assertStatus(422);
        $this->api('PUT', "/empleados/{$id}", array_merge($completo, ['email' => 'admin@kiko.com']), $t)->assertStatus(422);
    }

    public function test_update_solo_encripta_clave_si_llega_una_nueva(): void
    {
        $t = $this->tokenAdmin();
        $id = $this->id('EMP-003');
        $hashAntes = Usuario::where('email', 'mozo@kiko.com')->value('password');

        $this->api('PATCH', "/empleados/{$id}", ['cargo' => 'Mozo senior'], $t)->assertOk();
        $this->assertSame($hashAntes, Usuario::where('email', 'mozo@kiko.com')->value('password'));   // intacta

        $this->api('PATCH', "/empleados/{$id}", ['password' => 'NuevaClave99'], $t)->assertOk();
        $this->assertTrue(Hash::check('NuevaClave99', Usuario::where('email', 'mozo@kiko.com')->value('password')));
    }

    public function test_el_estado_laboral_gobierna_la_cuenta(): void
    {
        $t = $this->tokenAdmin();
        $id = $this->id('EMP-003');

        $this->api('PATCH', "/empleados/{$id}", ['estado' => 'suspendido'], $t)->assertOk()->assertJsonPath('datos.estado', 'suspendido');
        $this->assertFalse((bool) Usuario::where('email', 'mozo@kiko.com')->value('es_activo'));
        $this->api('POST', '/auth/login', ['email' => 'mozo@kiko.com', 'password' => 'Mozo12345'])->assertUnauthorized();

        $this->api('PATCH', "/empleados/{$id}", ['estado' => 'activo'], $t)->assertOk();
        $this->api('POST', '/auth/login', ['email' => 'mozo@kiko.com', 'password' => 'Mozo12345'])->assertOk();

        $this->api('PATCH', "/empleados/{$id}", ['estado' => 'jubilado'], $t)->assertStatus(422);
    }

    public function test_update_404_y_422(): void
    {
        $t = $this->tokenAdmin();
        $this->api('PUT', '/empleados/9999', ['nombres' => 'X'], $t)->assertNotFound();
        $this->api('PUT', '/empleados/' . $this->id('EMP-001'), [], $t)->assertStatus(422);
    }

    public function test_update_crea_cuenta_a_empleado_que_no_la_tenia(): void
    {
        $t = $this->tokenAdmin();
        $id = $this->id('EMP-004');   // Diego: sin cuenta

        $this->api('GET', "/empleados/{$id}", [], $t)->assertOk()->assertJsonPath('datos.cuenta_usuario', null);
        $this->api('PATCH', "/empleados/{$id}", ['email' => 'diego@kiko.com'], $t)->assertStatus(422);   // faltan password y rol_id
        $this->api('PATCH', "/empleados/{$id}", ['email' => 'diego@kiko.com', 'password' => 'Clave1234', 'rol_id' => 4], $t)
             ->assertOk()->assertJsonPath('datos.cuenta_usuario.email', 'diego@kiko.com');
        $this->api('POST', '/auth/login', ['email' => 'diego@kiko.com', 'password' => 'Clave1234'])->assertOk();
    }

    public function test_destroy_es_baja_logica_200_luego_404_y_la_cuenta_queda_desactivada(): void
    {
        $t = $this->tokenAdmin();
        $id = $this->api('POST', '/empleados', $this->datos(), $t)->json('datos.id');

        $this->api('DELETE', "/empleados/{$id}", [], $t)->assertOk()->assertJsonPath('datos', null);

        $this->assertSoftDeleted('empleados', ['id' => $id]);                                         // sigue en la BD con deleted_at
        $this->assertFalse((bool) Usuario::where('email', 'carla@kiko.com')->value('es_activo'));      // cuenta desactivada
        $this->api('POST', '/auth/login', ['email' => 'carla@kiko.com', 'password' => 'Clave1234'])->assertUnauthorized();

        $this->api('GET', "/empleados/{$id}", [], $t)->assertNotFound();
        $this->api('DELETE', "/empleados/{$id}", [], $t)->assertNotFound();
        $this->api('GET', '/empleados', [], $t)->assertJsonCount(6, 'datos');                          // ya no aparece en el listado
    }

    public function test_destroy_de_empleado_con_pedidos_conserva_el_historial(): void
    {
        $mozo = Usuario::where('email', 'mozo@kiko.com')->first();
        $antes = Pedido::count();
        $this->assertGreaterThan(0, Pedido::where('usuario_id', $mozo->id)->count());

        $this->api('DELETE', '/empleados/' . $this->id('EMP-003'), [], $this->tokenAdmin())->assertOk();   // sin error SQL 500

        $this->assertSame($antes, Pedido::count());                       // los pedidos siguen intactos
        $this->assertSoftDeleted('empleados', ['codigo_empleado' => 'EMP-003']);
    }

    public function test_destroy_no_permite_darse_de_baja_a_si_mismo(): void
    {
        $this->api('DELETE', '/empleados/' . $this->id('EMP-001'), [], $this->tokenAdmin())->assertStatus(409);
        $this->assertNotNull(Empleado::where('codigo_empleado', 'EMP-001')->first());
    }
}
