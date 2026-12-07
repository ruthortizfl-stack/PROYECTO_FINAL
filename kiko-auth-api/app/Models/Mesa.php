<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mesa extends Model
{
    protected $table = 'mesas';

    protected $fillable = [
        'numero_mesa',
        'capacidad',
        'ubicacion',
        'estado',
    ];

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'mesa_id');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'mesa_id');
    }
}
