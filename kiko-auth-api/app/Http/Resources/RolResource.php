<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Rol */
final class RolResource extends JsonResource
{
    /** Transforma las columnas internas de MySQL en etiquetas JSON estandarizadas. */
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'nombre'      => $this->nombre,
            'slug'        => $this->slug,
            'descripcion' => $this->descripcion,
            'es_activo'   => (bool) $this->es_activo,
            // Solo los slugs de permiso, y únicamente si la relación fue cargada
            'permisos'    => $this->whenLoaded('permisos', fn () => $this->permisos->pluck('slug')->values()),
            // 'created_at' y 'updated_at' quedan ocultos automáticamente
        ];
    }
}
