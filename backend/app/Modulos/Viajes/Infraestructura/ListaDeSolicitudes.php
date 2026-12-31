<?php

namespace App\Modulos\Viajes\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/** Cada consulta recibe a la persona: solo ve las de sus sucursales y las que registró. */
final class ListaDeSolicitudes
{
    public const ORDENES = [
        'numero' => 'solicitud_flete.numero', 'cliente' => 'cliente.razon_social', 'ruta' => 'ruta.nombre', 'carga' => 'solicitud_flete.peso_canonico_kg',
        'fecha' => 'solicitud_flete.fecha_requerida', 'estado' => 'solicitud_flete.estado',
    ];

    /** @param array{buscar?: ?string, cliente?: ?string, estado?: ?string, desde?: ?string, hasta?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $consulta = $this->todas($actor)
            ->when($filtros['cliente'] ?? null, fn (Builder $c, string $id) => $c->where('solicitud_flete.cliente_id', $id))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->where('solicitud_flete.estado', $estado))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $dia) => $c->where('solicitud_flete.fecha_requerida', '>=', $dia))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $dia) => $c->where('solicitud_flete.fecha_requerida', '<=', $dia));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ["'SF-' || lpad(solicitud_flete.numero::text, greatest(4, length(solicitud_flete.numero::text)), '0')", 'cliente.razon_social', 'ruta.nombre', "coalesce(solicitud_flete.descripcion_carga, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'numero'], $filtros['direccion'] ?? 'desc', 'solicitud_flete.id');

        return $consulta;
    }

    public function una(Usuario $actor, string $id): SolicitudDeFlete
    {
        return $this->todas($actor)->findOrFail($id);
    }

    private function todas(Usuario $actor): Builder
    {
        return SolicitudDeFlete::query()->visiblePara($actor)->select('solicitud_flete.*')
            ->addSelect(['cliente.razon_social AS cliente_nombre', 'ruta.nombre AS ruta_nombre', 'sucursal.nombre AS sucursal_nombre', 'tipo_carga.nombre AS carga_nombre', 'autor.nombre AS autor',
                'cotizacion.numero AS cotizacion_numero', 'cotizacion.subtotal_centimos AS cotizacion_subtotal', 'viaje.id AS viaje_id', 'viaje.numero AS viaje_numero'])
            ->selectRaw("origen.distrito || ', ' || origen.provincia || ', ' || origen.departamento AS origen_distrito, destino.distrito || ', ' || destino.provincia || ', ' || destino.departamento AS destino_distrito")
            ->join('cliente', 'cliente.id', '=', 'solicitud_flete.cliente_id')->join('ruta', 'ruta.id', '=', 'solicitud_flete.ruta_id')->join('tipo_carga', 'tipo_carga.codigo', '=', 'solicitud_flete.tipo_carga')
            ->join('ubigeo AS origen', 'origen.codigo', '=', 'solicitud_flete.origen_ubigeo')->join('ubigeo AS destino', 'destino.codigo', '=', 'solicitud_flete.destino_ubigeo')
            ->leftJoin('sucursal', 'sucursal.id', '=', 'solicitud_flete.sucursal_id')->leftJoin('cotizacion', 'cotizacion.id', '=', 'solicitud_flete.cotizacion_id')
            ->leftJoin('viaje', fn (JoinClause $j) => $j->on('viaje.solicitud_id', '=', 'solicitud_flete.id')->on('viaje.tenant_id', '=', 'solicitud_flete.tenant_id')->whereNull('viaje.deleted_at')->where('viaje.estado', '<>', 'ANULADO'))
            ->join('usuario AS autor', 'autor.id', '=', 'solicitud_flete.creada_por');
    }
}
