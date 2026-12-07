<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\Plato;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Entradas', 'Platos de fondo', 'Bebidas', 'Postres'] as $nombre) {
            Categoria::firstOrCreate(['nombre' => $nombre], ['es_activo' => true]);
        }

        // [nombre, categoría, precio, descripción]
        $platos = [
            ['Ceviche clásico',      'Entradas',        32.00, 'Pescado fresco en leche de tigre'],
            ['Papa a la huancaína',  'Entradas',        18.00, 'Papa sancochada con crema de ají amarillo'],
            ['Lomo saltado',         'Platos de fondo', 35.00, 'Lomo fino salteado con papas fritas y arroz'],
            ['Arroz con mariscos',   'Platos de fondo', 38.00, 'Arroz al ají amarillo con mariscos'],
            ['Chicha morada',        'Bebidas',          8.00, 'Jarra de chicha morada natural'],
            ['Inca Kola 500 ml',     'Bebidas',          6.00, null],
            ['Suspiro a la limeña',  'Postres',         14.00, 'Manjar blanco con merengue al oporto'],
            ['Mazamorra morada',     'Postres',         10.00, null],
        ];

        foreach ($platos as [$nombre, $categoria, $precio, $descripcion]) {
            Plato::firstOrCreate(['nombre' => $nombre], [
                'categoria_id' => Categoria::where('nombre', $categoria)->value('id'),
                'precio'       => $precio,
                'descripcion'  => $descripcion,
                'estado'       => 'disponible',
            ]);
        }
    }
}
