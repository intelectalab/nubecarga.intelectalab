<?php

namespace App\Modulos\Maestros\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use Illuminate\Database\Eloquent\Builder;

/** Las rutas son de toda la empresa: no se separan por sucursal. */
final class ListaDeRutas
{
    public const ORDENES = [
        'nombre' => 'ruta.nombre', 'km' => 'ruta.km_reales', 'estado' => 'ruta.estado',
        'tramo' => 'tramo.destino',
        'origen' => "o.departamento || ' ' || o.provincia || ' ' || o.distrito", 'destino' => "d.departamento || ' ' || d.provincia || ' ' || d.distrito",
    ];

    public function __construct(private readonly TramosOficiales $tramos) {}

    /** @param array{buscar?: ?string, origen?: ?string, destino?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(array $filtros): Builder
    {
        $consulta = Ruta::query()->select('ruta.*')->with(['origen', 'destino'])
            ->join('ubigeo AS o', 'o.codigo', '=', 'ruta.origen_ubigeo')
            ->join('ubigeo AS d', 'd.codigo', '=', 'ruta.destino_ubigeo');
        ListaDeTarifas::contarPorRuta($consulta);
        $this->tramos->unir($consulta)
            ->when($filtros['origen'] ?? null, fn (Builder $c, string $codigo) => $c->where('ruta.origen_ubigeo', 'like', "{$codigo}%"))
            ->when($filtros['destino'] ?? null, fn (Builder $c, string $codigo) => $c->where('ruta.destino_ubigeo', 'like', "{$codigo}%"))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->where('ruta.estado', $estado));

        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['ruta.nombre', 'o.distrito', 'o.provincia', 'o.departamento', 'd.distrito', 'd.provincia', 'd.departamento']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'ruta.id');

        return $consulta;
    }

    public function una(string $id): Ruta
    {
        return $this->consulta([])->findOrFail($id);
    }

    /** @return array{activas: int, inactivas: int, con_tramo: int} las que tienen tramo se cuentan entre las activas */
    public function resumen(): array
    {
        $porEstado = Ruta::query()->toBase()->selectRaw('estado, count(*) AS cuantas')->groupBy('estado')->pluck('cuantas', 'estado');

        return ['activas' => (int) ($porEstado['ACTIVO'] ?? 0), 'inactivas' => (int) ($porEstado['INACTIVO'] ?? 0),
            'con_tramo' => $this->consulta(['estado' => 'ACTIVO'])->whereNotNull('tramo.id')->reorder()->count()];
    }
}
