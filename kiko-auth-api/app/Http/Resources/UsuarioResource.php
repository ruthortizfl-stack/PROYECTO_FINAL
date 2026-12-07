<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Usuario */
final class UsuarioResource extends JsonResource
{
    /** Transforma el modelo Usuario en el contrato JSON estándar de identidad (nunca expone password). */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'nombre'    => $this->name,
            'email'     => $this->email,
            'activo'    => (bool) $this->es_activo,
            'rol'       => RolResource::make($this->whenLoaded('rol')),
            'perfil_empleado' => $this->whenLoaded('empleado', fn (): ?array => $this->empleado === null ? null : [
                'id'              => $this->empleado->id,
                'codigo_empleado' => $this->empleado->codigo_empleado,
                'cargo'           => $this->empleado->cargo,
                'estado'          => $this->empleado->estado,
            ]),
            'perfil_cliente' => $this->whenLoaded('cliente', fn (): ?array => $this->cliente === null ? null : [
                'id'              => $this->cliente->id,
                'nombres'         => $this->cliente->nombres,
                'apellidos'       => $this->cliente->apellidos,
                'telefono'        => $this->cliente->telefono,
            ]),
        ];
    }
}
