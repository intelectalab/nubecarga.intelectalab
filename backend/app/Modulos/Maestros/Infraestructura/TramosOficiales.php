<?php

namespace App\Modulos\Maestros\Infraestructura;

use App\Modulos\Maestros\Dominio\TramoOficial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Support\Facades\DB;

/**
 * Tabla oficial de tramos del MTC. Siempre se consulta por fecha: cada norma trae la suya (doc 47).
 * Entre una norma y otra, el tramo es el mismo si coinciden la carretera y el destino.
 */
final class TramosOficiales
{
    /** @return array{norma: ?array{nombre: string, desde: string}, origenes: list<string>, tramos: list<array>} */
    public function vigentes(): array
    {
        $filas = $this->enFecha($this->hoy())->orderBy('t.destino')->orderBy('t.km_virtual_acumulado')->get();

        return [
            'norma' => $filas->isEmpty() ? null : ['nombre' => $filas[0]->norma, 'desde' => $filas[0]->desde],
            'origenes' => TramoOficial::ORIGENES,
            'tramos' => $filas->map(fn (object $t) => ['id' => $t->id, 'destino' => $t->destino, 'carretera' => $t->carretera, 'km_virtual' => (float) $t->km_virtual_acumulado, 'valor_tm' => $t->valor_tm_centimos, 'moneda' => $t->moneda])->all(),
        ];
    }

    public function rige(string $id): bool
    {
        return $this->enFecha($this->hoy())->where('t.id', $id)->exists();
    }

    public function nombre(string $id): ?string
    {
        $tramo = DB::table('tramo_anexo_ii')->where('id', $id)->first(['destino', 'carretera']);

        return $tramo === null ? null : TramoOficial::nombre($tramo->destino, $tramo->carretera);
    }

    /** Agrega a las rutas su tramo con los valores de hoy, aunque se haya elegido con la norma de otro año. */
    public function unir(Builder $rutas): Builder
    {
        return $rutas
            ->leftJoin('tramo_anexo_ii AS elegido', 'elegido.id', '=', 'ruta.tramo_anexo_ii_id')
            ->leftJoinSub($this->enFecha($this->hoy()), 'tramo', fn ($j) => $j->on('tramo.carretera', '=', 'elegido.carretera')->on('tramo.destino', '=', 'elegido.destino'))
            ->addSelect([
                'elegido.destino AS tramo_elegido', 'tramo.id AS tramo_id', 'tramo.destino AS tramo_destino', 'tramo.carretera AS tramo_carretera',
                'tramo.km_virtual_acumulado AS tramo_km_virtual', 'tramo.valor_tm_centimos AS tramo_valor_tm', 'tramo.moneda AS tramo_moneda',
                'tramo.norma AS tramo_norma', 'tramo.desde AS tramo_desde',
            ]);
    }

    private function enFecha(string $dia): Consulta
    {
        return DB::table('tramo_anexo_ii AS t')
            ->join('tarifario_referencial_mtc AS n', 'n.id', '=', 't.tarifario_id')
            ->where('n.anexo', 2)->where('n.estado', '<>', 'BORRADOR')
            ->where('n.fecha_inicio_vigencia', '<=', $dia)
            ->where(fn (Consulta $c) => $c->whereNull('n.fecha_fin_vigencia')->orWhere('n.fecha_fin_vigencia', '>=', $dia))
            ->select(['t.id', 't.destino', 't.carretera', 't.km_virtual_acumulado', 't.valor_tm_centimos', 't.moneda', 'n.norma_sustento AS norma', 'n.fecha_inicio_vigencia AS desde']);
    }

    private function hoy(): string
    {
        return now('America/Lima')->toDateString();
    }
}
