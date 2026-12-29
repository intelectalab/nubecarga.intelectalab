<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Dominio\RolBase;
use Illuminate\Auth\Authenticatable as EsAutenticable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    /** Solo el confirmado: uno a medio activar no cuenta. */
    public function segundoFactor(): HasOne
    {
        return $this->hasOne(SegundoFactor::class)->whereNotNull('confirmado_en');
    }

    public function sesiones(): HasMany
    {
        return $this->hasMany(Sesion::class);
    }

    public function sesionesAbiertas(): HasMany
    {
        return $this->sesiones()->whereNull('revocada_en')->where('vence', '>', now());
    }

    /** Quien está limitado a sucursales solo ve a personas que comparten alguna (doc 17). */
    #[Scope]
    protected function visiblePara(Builder $consulta, self $actor): void
    {
        if (! $actor->todas_las_sucursales) {
            $consulta->where(fn (Builder $c) => $c->whereKey($actor->id)->orWhere(fn (Builder $c) => $c
                ->where('todas_las_sucursales', false)
                ->whereHas('sucursales', fn (Builder $s) => $s->whereIn('sucursal.id', $actor->sucursales()->pluck('sucursal.id')))));
        }
    }

    public function puedeIngresar(): bool
    {
        return $this->estado === 'ACTIVO' && $this->tenant?->estado === 'ACTIVO' && RolBase::from($this->rol->codigo)->usaPanel();
    }
}
