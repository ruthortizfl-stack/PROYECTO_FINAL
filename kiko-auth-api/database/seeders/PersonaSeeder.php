<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PersonaSeeder extends Seeder
{
    /**
     * Personal y clientes de ejemplo + cuentas iniciales para probar la API.
     * CAMBIAR estas claves fuera de un entorno de desarrollo.
     */
    public function run(): void
    {
        // [código, documento, nombres, apellidos, cargo, teléfono, cuenta(email, clave, rol) | null]
        $empleados = [
            ['EMP-001', '40111111', 'Juan',    'Mendoza Ríos',     'Administrador', '987000001', ['admin@kiko.com',  'Admin123',  'administrador']],
            ['EMP-002', '40222222', 'Lucía',   'Cruz Paredes',     'Cajera',        '987000002', ['cajero@kiko.com', 'Cajero123', 'cajero']],
            ['EMP-003', '40333333', 'Sofía',   'Vega Torres',      'Mozo',          '987000003', ['mozo@kiko.com',   'Mozo12345', 'mozo']],
            ['EMP-004', '40444444', 'Diego',   'Luna Castillo',    'Cocinero',      '987000004', null],
            ['EMP-005', '40555555', 'Pedro',   'Morales Díaz',     'Mozo',          '987000005', null],
            ['EMP-006', '40666666', 'Andrea',  'Silva Núñez',      'Cocinera',      '987000006', null],
        ];

        foreach ($empleados as [$codigo, $doc, $nombres, $apellidos, $cargo, $tel, $cuenta]) {
            $empleado = Empleado::firstOrCreate(['codigo_empleado' => $codigo], [
                'tipo_documento'     => 'DNI',
                'numero_documento'   => $doc,
                'nombres'            => $nombres,
                'apellidos'          => $apellidos,
                'telefono'           => $tel,
                'cargo'              => $cargo,
                'fecha_contratacion' => '2026-01-15',
                'estado'             => 'activo',
            ]);

            if ($cuenta !== null) {
                [$email, $clave, $slugRol] = $cuenta;
                Usuario::updateOrCreate(['email' => $email], [
                    'empleado_id' => $empleado->id,
                    'rol_id'      => Rol::where('slug', $slugRol)->value('id'),
                    'name'        => $empleado->nombre_completo,
                    'password'    => Hash::make($clave),
                    'es_activo'   => true,
                ]);
            }
        }

        // Clientes: dos ocasionales (sin cuenta) y uno registrado con cuenta
        foreach ([
            ['Carlos', 'Pérez Lima',    '987111111', null],
            ['María',  'Torres Vidal',  '987222222', null],
        ] as [$nombres, $apellidos, $tel]) {
            Cliente::firstOrCreate(['nombres' => $nombres, 'apellidos' => $apellidos], ['telefono' => $tel]);
        }

        $cliente = Cliente::firstOrCreate(['email' => 'cliente@kiko.com'], [
            'tipo_documento' => 'DNI', 'numero_documento' => '70123456',
            'nombres' => 'Luis', 'apellidos' => 'Fernández Soto', 'telefono' => '987333333',
        ]);
        Usuario::updateOrCreate(['email' => 'cliente@kiko.com'], [
            'cliente_id' => $cliente->id,
            'rol_id'     => Rol::where('slug', 'cliente')->value('id'),
            'name'       => 'Luis Fernández Soto',
            'password'   => Hash::make('Cliente123'),
            'es_activo'  => true,
        ]);
    }
}
