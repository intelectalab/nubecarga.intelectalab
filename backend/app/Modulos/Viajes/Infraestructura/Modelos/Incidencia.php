<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Viajes\Dominio\Responsable;
use App\Modulos\Viajes\Dominio\TipoDeIncidencia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Lo que pasó en ruta (doc 31). Quién la ve depende del viaje al que pertenece. */
class Incidencia extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'incidencia';

    protected $fillable = ['viaje_id', 'vehiculo_id', 'conductor_id', 'tipo', 'fecha_hora', 'ubicacion', 'descripcion', 'detuvo_el_viaje', 'retomo_en', 'registrada_por'];

    protected $attributes = ['estado' => 'ABIERTA', 'moneda' => 'PEN'];

    protected $casts = ['numero' => 'integer', 'tipo' => TipoDeIncidencia::class, 'responsable' => Responsable::class, 'fecha_hora' => 'immutable_datetime', 'retomo_en' => 'immutable_datetime',
        'detuvo_el_viaje' => 'boolean', 'costo_centimos' => 'integer', 'cerrada_en' => 'datetime'];

    public function nombre(): string
    {
        return TipoDeIncidencia::numero($this->numero);
    }

    public function sigueDetenida(): bool
    {
        return $this->detuvo_el_viaje && $this->retomo_en === null && $this->estado !== 'ANULADA';
    }

    public function sePuedeCambiar(): bool
    {
        return $this->estado !== 'CERRADA' && $this->estado !== 'ANULADA';
    }

    public function evidencias(): HasMany
    {
        return $this->hasMany(Evidencia::class)->orderBy('created_at')->orderBy('id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrada_por')->withTrashed();
    }

    public function conductor(): BelongsTo
    {
        return $this->belongsTo(Conductor::class)->withTrashed();
    }
}
