<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Empleado */
final class EmpleadoResource extends JsonResource
{
    /** Transforma el modelo Empleado en el contrato JSON estándar. */
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'codigo_empleado'    => $this->codigo_empleado,
            'tipo_documento'     => $this->tipo_documento,
            'numero_documento'   => $this->numero_documento,
            'nombres'            => $this->nombres,
            'apellidos'          => $this->apellidos,
            'nombre_completo'    => $this->nombre_completo,
            'telefono'           => $this->telefono,
            'direccion'          => $this->direccion,
            'cargo'              => $this->cargo,
            'fecha_contratacion' => $this->fecha_contratacion?->format('Y-m-d'),
            'estado'             => $this->estado,
            // Cuenta de acceso (null si el empleado aún no tiene cuenta)
            'cuenta_usuario'     => UsuarioResource::make($this->whenLoaded('usuario')),
            // 'created_at', 'updated_at' y 'deleted_at' quedan ocultos automáticamente
        ];
    }
}
