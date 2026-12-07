<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\DetallePedido;
use App\Models\Mesa;
use App\Models\PagoPedido;
use App\Models\Pedido;
use App\Models\Plato;
use App\Models\Reserva;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class OperacionSeeder extends Seeder
{
    public function run(): void
    {
        // Las 9 mesas del restaurante
        foreach (range(1, 9) as $numero) {
            Mesa::firstOrCreate(['numero_mesa' => $numero], [
                'capacidad' => $numero <= 6 ? 4 : 6,
                'ubicacion' => $numero <= 6 ? 'Salón principal' : 'Terraza',
                'estado'    => 'disponible',
            ]);
        }

        $cliente = Cliente::where('email', 'cliente@kiko.com')->first();
        $mozo    = Usuario::where('email', 'mozo@kiko.com')->first();
        $cajero  = Usuario::where('email', 'cajero@kiko.com')->first();

        Reserva::firstOrCreate(['cliente_id' => $cliente->id, 'fecha_reserva' => '2026-12-20 20:00:00'], [
            'mesa_id' => Mesa::where('numero_mesa', 7)->value('id'),
            'duracion_minutos' => 120, 'cantidad_personas' => 5, 'estado' => 'confirmada',
            'observaciones' => 'Cumpleaños, solicita una vela',
        ]);

        if (Pedido::exists()) {
            return;
        }

        // Pedido 1: consumo en salón, pagado con Yape
        $this->crearPedido('PED-0001', [
            'cliente_id' => $cliente->id, 'mesa_id' => Mesa::where('numero_mesa', 3)->value('id'),
            'usuario_id' => $mozo->id, 'tipo_pedido' => 'salon', 'estado_pedido' => 'entregado',
        ], [['Lomo saltado', 2], ['Chicha morada', 1]], pago: ['yape', 'YAPE-000123', $cajero->id]);

        // Pedido 2: delivery, pendiente de pago
        $this->crearPedido('PED-0002', [
            'tipo_pedido' => 'delivery', 'estado_pedido' => 'en_preparacion', 'usuario_id' => $mozo->id,
            'nombre_contacto' => 'María Torres', 'telefono_contacto' => '987222222', 'direccion_entrega' => 'Av. Balta 123, Chiclayo',
        ], [['Ceviche clásico', 1], ['Arroz con mariscos', 1]], descuento: 5.00);
    }

    /** subtotal, descuento y total se calculan SIEMPRE en el servidor. */
    private function crearPedido(string $codigo, array $datos, array $lineas, float $descuento = 0, ?array $pago = null): void
    {
        $pedido = Pedido::create($datos + [
            'codigo_pedido' => $codigo, 'fecha_pedido' => now(), 'subtotal' => 0, 'descuento' => $descuento, 'total' => 0,
        ]);

        $subtotal = 0;
        foreach ($lineas as [$nombrePlato, $cantidad]) {
            $plato = Plato::where('nombre', $nombrePlato)->first();
            $linea = round((float) $plato->precio * $cantidad, 2);
            $subtotal += $linea;

            DetallePedido::create([
                'pedido_id' => $pedido->id, 'plato_id' => $plato->id, 'cantidad' => $cantidad,
                'precio_unitario' => $plato->precio, 'subtotal' => $linea,
            ]);
        }

        $pedido->update(['subtotal' => $subtotal, 'total' => $subtotal - $descuento]);

        if ($pago !== null) {
            [$metodo, $referencia, $cobradoPor] = $pago;
            PagoPedido::create([
                'pedido_id' => $pedido->id, 'registrado_por' => $cobradoPor, 'metodo_pago' => $metodo,
                'monto' => $pedido->total, 'estado_pago' => 'confirmado', 'referencia_operacion' => $referencia, 'fecha_pago' => now(),
            ]);
        }
    }
}
