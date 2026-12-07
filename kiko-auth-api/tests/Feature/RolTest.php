<?php

namespace Tests\Feature;

use App\Models\Rol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_catalogo_de_roles_para_cualquier_usuario_autenticado(): void
    {
        $this->api('GET', '/roles', [], $this->tokenCliente())
             ->assertOk()
             ->assertJsonCount(5, 'datos')
             ->assertJsonStructure(['datos' => [['id', 'nombre', 'slug', 'descripcion', 'es_activo', 'permisos']], 'total']);
    }

    public function test_crud_completo_de_roles_con_codigos_exactos(): void
    {
        $t = $this->tokenAdmin();

        $id = $this->api('POST', '/roles', ['nombre' => 'Supervisor de Sala', 'permisos' => [1, 2]], $t)
                  ->assertCreated()->assertJsonPath('datos.slug', 'supervisor-de-sala')->assertJsonCount(2, 'datos.permisos')->json('datos.id');

        $this->api('GET', "/roles/{$id}", [], $t)->assertOk()->assertJsonPath('datos.nombre', 'Supervisor de Sala');

        // unique ignora el propio registro
        $this->api('PUT', "/roles/{$id}", ['nombre' => 'Supervisor de Sala', 'slug' => 'supervisor-de-sala'], $t)->assertOk();
        $this->api('PUT', "/roles/{$id}", ['nombre' => 'X', 'slug' => 'mozo'], $t)->assertStatus(422);

        $this->api('DELETE', "/roles/{$id}", [], $t)->assertOk();
        $this->api('GET', "/roles/{$id}", [], $t)->assertNotFound();
    }

    public function test_roles_422_y_404(): void
    {
        $t = $this->tokenAdmin();
        $this->api('POST', '/roles', [], $t)->assertStatus(422);
        $this->api('POST', '/roles', ['nombre' => 'Mozo'], $t)->assertStatus(422);        // slug 'mozo' ya existe
        $this->api('POST', '/roles', ['nombre' => 'Raro', 'slug' => 'con espacios'], $t)->assertStatus(422);
        $this->api('PUT', '/roles/9999', ['nombre' => 'X'], $t)->assertNotFound();
        $this->api('DELETE', '/roles/9999', [], $t)->assertNotFound();
    }

    public function test_no_se_puede_eliminar_un_rol_en_uso_ni_el_rol_cliente_409(): void
    {
        $t = $this->tokenAdmin();
        $this->api('DELETE', '/roles/1', [], $t)->assertStatus(409);                      // administrador tiene cuentas

        Rol::create(['nombre' => 'Vacío', 'slug' => 'vacio']);
        $this->assertNotNull(Rol::find(1));
        $this->api('DELETE', '/roles/5', [], $t)->assertStatus(409);                      // rol base del auto-registro
    }

    public function test_escritura_de_roles_y_catalogo_de_permisos_exigen_permiso_403(): void
    {
        $this->api('POST', '/roles', ['nombre' => 'Nuevo'], $this->tokenMozo())->assertForbidden();
        $this->api('GET', '/permisos', [], $this->tokenCliente())->assertForbidden();
    }

    public function test_catalogo_de_permisos_para_el_administrador(): void
    {
        $this->api('GET', '/permisos', [], $this->tokenAdmin())
             ->assertOk()->assertJsonCount(10, 'datos')->assertJsonStructure(['datos' => [['id', 'nombre', 'slug', 'descripcion']]]);
    }

    public function test_busqueda_por_slug_y_por_id(): void
    {
        $t = $this->tokenAdmin();
        $this->api('GET', '/roles?search=coc', [], $t)->assertOk()->assertJsonCount(1, 'datos');
        $this->api('GET', '/roles?search=3', [], $t)->assertOk()->assertJsonPath('datos.0.slug', 'mozo');
        $this->api('GET', '/roles?search=1abc', [], $t)->assertOk()->assertJsonCount(0, 'datos');   // texto con dígitos no se castea a ID
    }

    public function test_un_rol_desactivado_pierde_sus_permisos_de_inmediato(): void
    {
        $token = $this->tokenAdmin();
        $this->api('GET', '/empleados', [], $token)->assertOk();

        Rol::where('slug', 'administrador')->update(['es_activo' => false]);

        $this->api('GET', '/empleados', [], $token)->assertUnauthorized();               // ni su token vigente le sirve
    }
}
