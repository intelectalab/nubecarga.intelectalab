<?php

namespace App\Modulos\Viajes\Infraestructura;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Qué unidades y conductores ya están ocupados. Mira toda la empresa: la flota no se separa por sucursal. */
final class Disponibilidad
{
    /**
     * Por cada identificador ocupado, en qué. Un viaje de otra sucursal no se nombra.
     *
     * @return array{vehiculo_id: array<string, string>, remolque_id: array<string, string>, conductor_id: array<string, string>}
     */
    public function ocupados(Usuario $actor, CarbonImmutable $desde, CarbonImmutable $hasta, ?string $exceptoViaje): array
    {
        $cruces = AsignacionDeViaje::query()->where('activa', true)->where('desde', '<', $hasta)->where('hasta', '>', $desde)
            ->when($exceptoViaje, fn ($c, string $id) => $c->where('viaje_id', '<>', $id))->orderBy('desde')->get();
        $visibles = Viaje::query()->visiblePara($actor)->whereIn('viaje.id', $cruces->pluck('viaje_id'))->pluck('numero', 'id');
        $ocupados = ['vehiculo_id' => [], 'remolque_id' => [], 'conductor_id' => []];
        foreach ($cruces as $a) {
            $cuando = 'del '.self::hora($a->desde).' al '.self::hora($a->hasta);
            $en = isset($visibles[$a->viaje_id]) ? "en la orden {$visibles[$a->viaje_id]}, {$cuando}" : "en otra sucursal, {$cuando}";
            foreach (array_keys($ocupados) as $campo) {
                if ($a->{$campo} !== null) {
                    $ocupados[$campo][$a->{$campo}] ??= $en;
                }
            }
        }

        return $ocupados;
    }

    /** En qué otro viaje sigue en la carretera, o null. */
    public function enCamino(Usuario $actor, string $campo, string $id, string $exceptoViaje): ?string
    {
        $otro = Viaje::where($campo, $id)->whereIn('estado', [EstadoDeViaje::EnRuta, EstadoDeViaje::Incidencia])->whereKeyNot($exceptoViaje)->first();

        return $otro === null ? null : (Viaje::query()->visiblePara($actor)->whereKey($otro->id)->exists() ? "en la orden {$otro->numero}" : 'en una orden de otra sucursal');
    }

    /**
     * Todo o nada. La base avisa si dos viajes ocuparían a la misma unidad o conductor, aunque se guarden en el mismo instante.
     *
     * @template T
     *
     * @param  Closure(): T  $hacer
     * @return T
     */
    public function sinCruces(Closure $hacer, string $mensaje): mixed
    {
        try {
            return DB::transaction($hacer);
        } catch (QueryException $e) {
            throw $e->getCode() === '23P01' ? new ErrorDeNegocio('YA_OCUPADO', $mensaje, 409) : $e;
        }
    }

    /** Carga útil que fija la norma ese día para la combinación, o null si no figura (Anexo III). */
    public function cargaDeLaNorma(string $combinacion, string $dia): ?int
    {
        return DB::table('configuracion_vehicular AS c')->join('tarifario_referencial_mtc AS n', 'n.id', '=', 'c.tarifario_id')
            ->where('c.codigo', $combinacion)->where('n.anexo', 3)->where('n.estado', '<>', 'BORRADOR')->where('n.fecha_inicio_vigencia', '<=', $dia)
            ->where(fn ($c) => $c->whereNull('n.fecha_fin_vigencia')->orWhere('n.fecha_fin_vigencia', '>=', $dia))
            ->value('c.carga_util_nominal_kg');
    }

    public static function hora(CarbonImmutable $momento): string
    {
        return $momento->setTimezone('America/Lima')->format('d/m/Y H:i');
    }
}
