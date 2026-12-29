<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Auth\Authenticatable as EsAutenticable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Usuario extends Model implements Authenticatable
{
    use ConUlid, EsAutenticable, PerteneceATenant, SoftDeletes;

    protected $table = 'usuario';

    // El rol, el estado y la contraseña se asignan uno por uno, nunca desde una lista recibida.
    protected $fillable = ['nombre', 'email'];

    protected $hidden = ['password_hash'];

    protected $casts = ['todas_las_sucursales' => 'boolean', 'ultimo_acceso' => 'datetime'];

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public static function normalizarCorreo(string $correo): string
    {
        return mb_strtolower(trim($correo));
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function sucursales(): BelongsToMany
    {
        return $this->belongsToMany(Sucursal::class, 'usuario_sucursal')->wherePivotNull('deleted_at');
    }

    public function puedeIngresar(): bool
    {
        return $this->estado === 'ACTIVO' && $this->tenant?->estado === 'ACTIVO';
    }
}
