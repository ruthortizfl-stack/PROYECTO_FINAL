<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolSeeder::class,        // roles + permissions + role_permissions
            PersonaSeeder::class,    // empleados + clientes + cuentas (users)
            MenuSeeder::class,       // categorias + platos
            OperacionSeeder::class,  // mesas + reservas + pedidos + detalle_pedido + pagos_pedido
        ]);
    }
}
