<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Tarifario\Dominio\EstadoDeCotizacion;
use App\Modulos\Tarifario\Dominio\MotivoDeRechazo;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Precio ofrecido a un cliente. Emitida ya no cambia: la base tampoco lo permite. */
class Cotizacion extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'cotizacion';

    /** Lo que elige la persona. La cuenta, el número y el estado se ponen aparte. */
    public const DATOS = ['sucursal_id', 'cliente_id', 'ruta_id', 'unidad', 'tipo_carga', 'peso_kg', 'cantidad', 'detalle_carga', 'vuelve_vacio', 'condiciones', 'valida_hasta', 'motivo_bajo_costo'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'BORRADOR', 'moneda' => 'PEN'];

    protected $casts = [
        'numero' => 'integer', 'peso_kg' => 'integer', 'cantidad' => 'integer', 'km' => 'integer', 'vuelve_vacio' => 'boolean', 'recargos' => 'array', 'documento' => 'array',
        'flete_centimos' => 'integer', 'subtotal_centimos' => 'integer', 'porcentaje_igv' => 'integer', 'igv_centimos' => 'integer', 'total_centimos' => 'integer', 'costo_centimos' => 'integer',
        'emitida_en' => 'datetime', 'enviada_en' => 'datetime', 'respondida_en' => 'datetime', 'motivo_rechazo' => MotivoDeRechazo::class,
    ];

    public function vista(): EstadoDeCotizacion
    {
        return match (true) {
            $this->estado !== 'EMITIDA' => EstadoDeCotizacion::from($this->estado),
            $this->valida_hasta < ListaDeTarifas::hoy() => EstadoDeCotizacion::Vencida,
            default => $this->enviada_en === null ? EstadoDeCotizacion::Emitida : EstadoDeCotizacion::Enviada,
        };
    }

    /** Lo mismo que vista(), para filtrar y ordenar. Lleva el día de hoy una vez. */
    public const SQL_DE_VISTA = "CASE WHEN cotizacion.estado <> 'EMITIDA' THEN cotizacion.estado WHEN cotizacion.valida_hasta < ? THEN 'VENCIDA' WHEN cotizacion.enviada_en IS NULL THEN 'EMITIDA' ELSE 'ENVIADA' END";

    public function nombre(): string
    {
        return EstadoDeCotizacion::numero($this->numero) ?? 'Borrador';
    }

    /** Quien está limitado a sucursales ve las de esas y las que hizo (doc 17). */
    #[Scope]
    protected function visiblePara(Builder $consulta, Usuario $actor): void
    {
        if (! $actor->todas_las_sucursales) {
            $consulta->where(fn (Builder $c) => $c->where('cotizacion.creada_por', $actor->id)->orWhereIn('cotizacion.sucursal_id', $actor->sucursales()->pluck('sucursal.id')));
        }
    }
}
