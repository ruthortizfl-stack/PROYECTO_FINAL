<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;

class RolSeeder extends Seeder
{
    public function run(): void
    {
        // IDs fijos: AuthController::ROL_CLIENTE_ID = 5 (cliente)
        $roles = [
            1 => ['Administrador', 'administrador', 'Control total del sistema'],
            2 => ['Cajero',        'cajero',        'Cobra pedidos y registra pagos'],
            3 => ['Mozo',          'mozo',          'Atiende mesas, toma pedidos y gestiona reservas'],
            4 => ['Cocina',        'cocina',        'Consulta y prepara los pedidos'],
            5 => ['Cliente',       'cliente',       'Cliente registrado desde el auto-registro público'],
        ];

        foreach ($roles as $id => [$nombre, $slug, $descripcion]) {
            Rol::updateOrCreate(['id' => $id], compact('nombre', 'slug', 'descripcion') + ['es_activo' => true]);
        }

        $permisos = [
            'roles.gestionar'     => 'Gestionar roles y permisos',
            'empleados.ver'       => 'Consultar empleados',
            'empleados.gestionar' => 'Gestionar empleados',
            'clientes.gestionar'  => 'Gestionar clientes',
            'platos.gestionar'    => 'Gestionar menú (categorías y platos)',
            'mesas.gestionar'     => 'Gestionar mesas',
            'reservas.gestionar'  => 'Gestionar reservas',
            'pedidos.gestionar'   => 'Gestionar pedidos',
            'pedidos.consultar'   => 'Consultar pedidos',
            'pagos.gestionar'     => 'Registrar y confirmar pagos',
        ];

        foreach ($permisos as $slug => $nombre) {
            Permiso::updateOrCreate(['slug' => $slug], ['nombre' => $nombre, 'descripcion' => "Autoriza: {$nombre}"]);
        }

        $porRol = [
            'administrador' => array_keys($permisos),
            'cajero'        => ['pedidos.consultar', 'pagos.gestionar', 'clientes.gestionar'],
            'mozo'          => ['pedidos.gestionar', 'pedidos.consultar', 'reservas.gestionar', 'clientes.gestionar', 'mesas.gestionar'],
            'cocina'        => ['pedidos.consultar', 'platos.gestionar'],
            'cliente'       => [],
        ];

        foreach ($porRol as $slugRol => $lista) {
            $ids = Permiso::whereIn('slug', $lista)->pluck('id')->all();
            Rol::where('slug', $slugRol)->first()->permisos()->sync($ids);
        }
    }
}
