<?php

namespace Tests\Feature;

use App\Models\Pedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EsquemaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_existen_las_14_tablas_del_diseno_y_no_existe_pagos_reserva(): void
    {
        $tablas = ['roles', 'permissions', 'role_permissions', 'users', 'login_histories', 'empleados', 'clientes',
                   'categorias', 'platos', 'mesas', 'reservas', 'pedidos', 'detalle_pedido', 'pagos_pedido'];

        foreach ($tablas as $t) {
            $this->assertTrue(Schema::hasTable($t), "Falta la tabla {$t}");
        }
        $this->assertFalse(Schema::hasTable('pagos_reserva'));
        $this->assertFalse(Schema::hasTable('proveedores'));
        $this->assertFalse(Schema::hasColumn('platos', 'proveedor_id'));
    }

    public function test_relaciones_eloquent_del_flujo_de_un_pedido(): void
    {
        $pedido = Pedido::where('codigo_pedido', 'PED-0001')->firstOrFail();

        $this->assertSame('mozo@kiko.com', $pedido->usuario->email);                 // quién registró el pedido
        $this->assertSame('Luis', $pedido->cliente->nombres);
        $this->assertSame(3, $pedido->mesa->numero_mesa);
        $this->assertCount(2, $pedido->detalles);
        $this->assertSame('Lomo saltado', $pedido->detalles->first()->plato->nombre);
        $this->assertSame('Cajero', explode(' ', $pedido->pagos->first()->cobrador->rol->nombre)[0]);
        $this->assertSame('Platos de fondo', $pedido->detalles->first()->plato->categoria->nombre);
    }

    public function test_totales_calculados_en_el_servidor_y_precio_historico_conservado(): void
    {
        $pedido = Pedido::where('codigo_pedido', 'PED-0001')->firstOrFail();

        $this->assertEquals(78.00, $pedido->subtotal);                                // 2 x 35 + 1 x 8
        $this->assertEquals($pedido->subtotal - $pedido->descuento, $pedido->total);
        $this->assertEquals($pedido->total, $pedido->pagos->sum('monto'));            // pago confirmado == total

        $linea = $pedido->detalles->first();
        $linea->plato->update(['precio' => 99]);                                       // el plato sube de precio...
        $this->assertEquals(35.00, $linea->fresh()->precio_unitario);                 // ...el pedido antiguo conserva lo cobrado
    }

    public function test_la_cuenta_de_cliente_y_la_de_empleado_cuelgan_de_su_ficha(): void
    {
        $this->assertSame('EMP-001', \App\Models\Usuario::where('email', 'admin@kiko.com')->first()->empleado->codigo_empleado);
        $this->assertSame('Luis', \App\Models\Usuario::where('email', 'cliente@kiko.com')->first()->cliente->nombres);
    }
}
