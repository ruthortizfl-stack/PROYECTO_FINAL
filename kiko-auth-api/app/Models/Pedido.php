<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pedido extends Model
{
    protected $table = 'pedidos';

    protected $fillable = [
        'cliente_id',
        'mesa_id',
        'usuario_id',
        'codigo_pedido',
        'tipo_pedido',
        'estado_pedido',
        'fecha_pedido',
        'nombre_contacto',
        'telefono_contacto',
        'direccion_entrega',
        'subtotal',
        'descuento',
        'total',
        'observaciones',
    ];

    protected $casts = [
        'fecha_pedido' => 'datetime',
        'subtotal'     => 'decimal:2',
        'descuento'    => 'decimal:2',
        'total'        => 'decimal:2',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'pedido_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoPedido::class, 'pedido_id');
    }
}
