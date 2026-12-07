<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Permiso */
final class PermisoResource extends JsonResource
{
    /** Transforma el modelo Permiso en el contrato JSON estándar. */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'nombre'      => $this->nombre,
            'slug'        => $this->slug,
            'descripcion' => $this->descripcion,
            // 'created_at' y 'updated_at' quedan ocultos automáticamente
        ];
    }
}
