<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Viajes\Dominio\EstadoDeSolicitud;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** El pedido de un cliente antes de programarse (doc 07). */
class SolicitudDeFlete extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'solicitud_flete';

    /** Lo que se escribe. El número, el estado y la cotización se ponen aparte. */
    public const DATOS = ['sucursal_id', 'cliente_id', 'ruta_id', 'origen_ubigeo', 'origen_direccion', 'destino_ubigeo', 'destino_direccion', 'tipo_carga', 'descripcion_carga', 'cantidad_declarada', 'unidad_medida', 'peso_canonico_kg', 'fecha_requerida'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'PENDIENTE'];

    protected $casts = ['numero' => 'integer', 'estado' => EstadoDeSolicitud::class, 'cantidad_declarada' => 'float', 'peso_canonico_kg' => 'integer'];

    public function nombre(): string
    {
        return EstadoDeSolicitud::numero($this->numero);
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class);
    }

    /** Quien está limitado a sucursales ve las de esas y las que registró (doc 17). */
    #[Scope]
    protected function visiblePara(Builder $consulta, Usuario $actor): void
    {
        if (! $actor->todas_las_sucursales) {
            $consulta->where(fn (Builder $c) => $c->where('solicitud_flete.creada_por', $actor->id)->orWhereIn('solicitud_flete.sucursal_id', $actor->sucursales()->pluck('sucursal.id')));
        }
    }
}
