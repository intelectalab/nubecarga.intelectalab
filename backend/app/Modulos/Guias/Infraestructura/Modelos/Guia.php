<?php

namespace App\Modulos\Guias\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\RespuestaDePrueba;
use App\Modulos\Guias\Dominio\TipoDeEvento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una guía de remisión enviada a emitir. Lo enviado no cambia y nunca se borra: la base también lo impide. */
class Guia extends Model
{
    use ConUlid, PerteneceATenant;

    protected $table = 'guia_remision';

    protected $attributes = ['estado' => 'PENDIENTE_ENVIO', 'intentos' => 0];

    protected $casts = [
        'estado' => EstadoDeGuia::class, 'evento' => TipoDeEvento::class, 'baja_en' => 'immutable_datetime', 'prueba' => 'boolean', 'respuesta_de_prueba' => RespuestaDePrueba::class, 'contenido' => 'array', 'numero' => 'integer', 'intentos' => 'integer',
        'fecha_inicio_traslado' => 'immutable_datetime', 'fecha_emision' => 'immutable_datetime', 'ultimo_intento_en' => 'immutable_datetime', 'respondida_en' => 'immutable_datetime', 'anulada_en' => 'immutable_datetime',
    ];

    /** «T001-4812», o null si el emisor todavía no le puso número. */
    public function nombre(): ?string
    {
        return $this->serie === null ? null : "{$this->serie}-{$this->numero}";
    }

    /** La del remitente o del transportista que está en espera o aceptada, o null. */
    public static function vigenteDe(string $viajeId): ?self
    {
        return self::where('viaje_id', $viajeId)->where('tipo', '<>', 'POR_EVENTO')->whereIn('estado', [EstadoDeGuia::Pendiente, EstadoDeGuia::Aceptada])->first();
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'emitida_por')->withTrashed();
    }

    public function quienAnulo(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'anulada_por')->withTrashed();
    }
}
