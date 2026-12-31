<?php

namespace App\Modulos\Viajes\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Database\Eloquent\Builder;

/** Los transportistas son de toda la empresa; sus viajes se cuentan según lo que ve cada persona. */
final class ListaDeTerceros
{
    public const ORDENES = ['nombre' => 'razon_social', 'ruc' => 'ruc', 'viajes' => 'viajes', 'sin_comprobante' => 'sin_comprobante', 'estado' => 'estado'];

    /** @param array{buscar?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $suyos = fn () => Viaje::query()->visiblePara($actor)->whereColumn('viaje.tercero_id', 'tercero_transportista.id')->whereNotIn('viaje.estado', ['BORRADOR', 'ANULADO'])->selectRaw('count(*)');
        // Como tabla aparte, para ordenar también por lo contado.
        $consulta = TerceroTransportista::query()->fromSub(
            TerceroTransportista::query()->select('tercero_transportista.*')->selectSub($suyos(), 'viajes')->selectSub($suyos()->whereIn('viaje.estado', ['DESCARGADO', 'CERRADO'])->whereNull('viaje.comprobante_tercero'), 'sin_comprobante'),
            'tercero_transportista',
        )->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->where('estado', $estado));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['razon_social', 'ruc', "coalesce(contacto_nombre, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'id');

        return $consulta;
    }
}
