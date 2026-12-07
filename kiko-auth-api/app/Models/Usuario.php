<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * Cuenta de acceso (tabla `users`). Es el modelo autenticable del guard `api` (JWT).
 * Una cuenta se vincula a un empleado O a un cliente (o a ninguno, p. ej. una cuenta administrativa).
 */
final class Usuario extends Authenticatable implements JWTSubject
{
    protected $table = 'users';

    // 1. Habilita la escritura masiva para Usuario::create()
    protected $fillable = [
        'empleado_id',
        'cliente_id',
        'rol_id',
        'name',
        'email',
        'password',
        'es_activo',
    ];

    // 2. Oculta el hash Bcrypt y el remember_token en cualquier respuesta JSON
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'es_activo'         => 'boolean',
        'email_verified_at' => 'datetime',
    ];

    // 3. La columna se llama `password`, por lo que getAuthPassword() de Laravel funciona sin sobrescribirlo.

    protected static function booted(): void
    {
        // Regla: una cuenta no puede pertenecer a un empleado y a un cliente a la vez
        static::saving(function (Usuario $usuario): void {
            if ($usuario->empleado_id !== null && $usuario->cliente_id !== null) {
                throw new \InvalidArgumentException('Una cuenta no puede estar vinculada a un empleado y a un cliente a la vez.');
            }
        });
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'cliente_id');
    }

    public function accesos(): HasMany
    {
        return $this->hasMany(LoginHistory::class, 'user_id');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'usuario_id');
    }

    /** ¿El rol de esta cuenta (activo) tiene el permiso indicado? (roles -> role_permissions -> permissions) */
    public function tienePermiso(string $slug): bool
    {
        return $this->rol !== null
            && $this->rol->es_activo
            && $this->rol->permisos()->where('permissions.slug', $slug)->exists();
    }

    // --- MÉTODOS OBLIGATORIOS DEL CONTRATO JWTSubject ---
    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    // Claims extra dentro del token
    public function getJWTCustomClaims(): array
    {
        return [
            'rol_id' => $this->rol_id,
            'rol'    => $this->rol?->slug,
        ];
    }
}
