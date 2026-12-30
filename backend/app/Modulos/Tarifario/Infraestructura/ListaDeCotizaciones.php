<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Tarifario\Dominio\EstadoDeCotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Cada consulta recibe a la persona: solo ve las de sus sucursales y las suyas. */
final class ListaDeCotizaciones
{
    public const ORDENES = [
        'numero' => 'cotizacion.numero', 'cliente' => 'cliente.razon_social', 'ruta' => 'ruta.nombre', 'monto' => 'cotizacion.subtotal_centimos',
        'emitida' => 'cotizacion.emitida_en', 'vence' => 'cotizacion.valida_hasta', 'estado' => 'vista', 'reciente' => 'cotizacion.created_at',
    ];

    /** @param array{buscar?: ?string, cliente?: ?string, unidad?: ?string, estado?: ?string, desde?: ?string, hasta?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $hoy = ListaDeTarifas::hoy();
        $consulta = $this->todas($actor)
            ->when($filtros['cliente'] ?? null, fn (Builder $c, string $id) => $c->where('cotizacion.cliente_id', $id))
            ->when($filtros['unidad'] ?? null, fn (Builder $c, string $unidad) => $c->where('cotizacion.unidad', $unidad))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => match ($estado) {
                'POR_VENCER' => $c->where('cotizacion.estado', 'EMITIDA')->whereBetween('cotizacion.valida_hasta', [$hoy, self::avisoHasta()]),
                default => $c->whereRaw(Cotizacion::SQL_DE_VISTA.' = ?', [$hoy, $estado]),
            })
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $dia) => $c->where('cotizacion.emitida_en', '>=', CarbonImmutable::parse($dia, 'America/Lima')->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $dia) => $c->where('cotizacion.emitida_en', '<', CarbonImmutable::parse($dia, 'America/Lima')->addDay()->utc()));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ["coalesce('COT-' || lpad(cotizacion.numero::text, greatest(4, length(cotizacion.numero::text)), '0'), 'Borrador')", 'cliente.razon_social', 'cliente.numero_documento', 'ruta.nombre']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'reciente'], $filtros['direccion'] ?? 'desc', 'cotizacion.id');

        return $consulta;
    }

    public function una(Usuario $actor, string $id): Cotizacion
    {
        return $this->todas($actor)->findOrFail($id);
    }

    /** @return array{esperan: array{cuantas: int, monto: int}, por_vencer: int, aceptadas: array{cuantas: int, monto: int}, respondidas: int} montos en céntimos, sin IGV */
    public function resumen(Usuario $actor): array
    {
        $hoy = ListaDeTarifas::hoy();
        $mes = now('America/Lima')->startOfMonth()->utc();
        $r = Cotizacion::query()->visiblePara($actor)->toBase()->selectRaw(<<<'SQL'
            count(*) FILTER (WHERE estado = 'EMITIDA' AND valida_hasta >= ?) AS esperan,
            coalesce(sum(subtotal_centimos) FILTER (WHERE estado = 'EMITIDA' AND valida_hasta >= ?), 0) AS esperan_monto,
            count(*) FILTER (WHERE estado = 'EMITIDA' AND valida_hasta BETWEEN ? AND ?) AS por_vencer,
            count(*) FILTER (WHERE estado = 'ACEPTADA' AND respondida_en >= ?) AS aceptadas,
            coalesce(sum(subtotal_centimos) FILTER (WHERE estado = 'ACEPTADA' AND respondida_en >= ?), 0) AS aceptadas_monto,
            count(*) FILTER (WHERE estado IN ('ACEPTADA', 'RECHAZADA') AND respondida_en >= ?) AS respondidas
            SQL, [$hoy, $hoy, $hoy, self::avisoHasta(), $mes, $mes, $mes])->first();

        return [
            'esperan' => ['cuantas' => (int) $r->esperan, 'monto' => (int) $r->esperan_monto],
            'por_vencer' => (int) $r->por_vencer,
            'aceptadas' => ['cuantas' => (int) $r->aceptadas, 'monto' => (int) $r->aceptadas_monto],
            'respondidas' => (int) $r->respondidas,
        ];
    }

    private static function avisoHasta(): string
    {
        return now('America/Lima')->addDays(EstadoDeCotizacion::AVISO_DIAS)->toDateString();
    }

    private function todas(Usuario $actor): Builder
    {
        return Cotizacion::query()->visiblePara($actor)->select('cotizacion.*')
            ->selectRaw(Cotizacion::SQL_DE_VISTA.' AS vista', [ListaDeTarifas::hoy()])
            ->addSelect(['cliente.razon_social AS cliente_nombre', 'cliente.contacto_email AS cliente_correo', 'ruta.nombre AS ruta_nombre', 'sucursal.nombre AS sucursal_nombre', 'autor.nombre AS autor', 'emisor.nombre AS emisor', 'quien.nombre AS respondio'])
            ->join('cliente', 'cliente.id', '=', 'cotizacion.cliente_id')->join('ruta', 'ruta.id', '=', 'cotizacion.ruta_id')
            ->leftJoin('sucursal', 'sucursal.id', '=', 'cotizacion.sucursal_id')
            ->join('usuario AS autor', 'autor.id', '=', 'cotizacion.creada_por')->leftJoin('usuario AS emisor', 'emisor.id', '=', 'cotizacion.emitida_por')
            ->leftJoin('usuario AS quien', 'quien.id', '=', 'cotizacion.respondida_por');
    }
}
