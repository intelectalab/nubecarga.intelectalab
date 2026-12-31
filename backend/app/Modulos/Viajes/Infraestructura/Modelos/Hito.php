<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Un paso del viaje, con su hora real. */
class Hito extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'viaje_hito';

    protected $fillable = ['viaje_id', 'tipo', 'fecha_hora', 'ubicacion', 'observacion', 'usuario_id'];

    protected $casts = ['tipo' => TipoDeHito::class, 'fecha_hora' => 'immutable_datetime'];

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }
}
