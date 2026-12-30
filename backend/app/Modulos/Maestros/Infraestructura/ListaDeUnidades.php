<?php

namespace App\Modulos\Maestros\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Illuminate\Database\Eloquent\Builder;

/** Vehículos y carretas en una sola lista. Son de toda la empresa: los documentos no los separan por sucursal. */
final class ListaDeUnidades
{
    public const ORDENES = ['placa' => 'placa', 'tipo' => 'tipo', 'configuracion' => 'configuracion', 'carga_util' => 'carga_util_kg', 'anio' => 'anio', 'estado' => 'estado'];

    private const COLUMNAS = ['id', 'tenant_id', 'placa', 'tipo', 'configuracion', 'carga_util_kg', 'marca', 'modelo', 'anio', 'propio', 'estado', 'created_at', 'deleted_at'];

    /** @param array{buscar?: ?string, tipo?: ?string, configuracion?: ?string, carroceria?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(array $filtros): Builder
    {
        $consulta = $this->todas()
            ->when($filtros['tipo'] ?? null, fn (Builder $c, string $v) => $c->where('tipo', $v))
            ->when($filtros['configuracion'] ?? null, fn (Builder $c, string $v) => $c->where('configuracion', $v))
            ->when($filtros['carroceria'] ?? null, fn (Builder $c, string $v) => $c->where('carroceria', $v))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $v) => $c->where('estado', $v));

        // La placa se encuentra con guion o sin él.
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['placa', "left(placa, 3) || '-' || substr(placa, 4)", "coalesce(marca, '') || ' ' || coalesce(modelo, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'placa'], $filtros['direccion'] ?? 'asc', 'id');

        return $consulta;
    }

    /** @return array{tractos: int, camiones: int, carretas: int, inactivas: int, por_carroceria: array<string, int>} */
    public function resumen(): array
    {
        $grupos = $this->todas()->toBase()->selectRaw('tipo, carroceria, estado, count(*) AS cuantas')->groupBy('tipo', 'carroceria', 'estado')->get();
        $activas = $grupos->where('estado', 'ACTIVO');
        $de = fn (string $tipo) => (int) $activas->where('tipo', $tipo)->sum('cuantas');

        return [
            'tractos' => $de('TRACTO'), 'camiones' => $de('CAMION'), 'carretas' => $de('CARRETA'),
            'inactivas' => (int) $grupos->where('estado', 'INACTIVO')->sum('cuantas'),
            'por_carroceria' => $activas->where('tipo', 'CARRETA')->sortByDesc('cuantas')->mapWithKeys(fn (object $g) => [$g->carroceria => (int) $g->cuantas])->all(),
        ];
    }

    /** Se llama «vehiculo» por fuera para que el filtro por empresa se aplique también al conjunto. */
    private function todas(): Builder
    {
        $carretas = Remolque::query()->select([...self::COLUMNAS, 'carroceria'])->toBase();
        $vehiculos = Vehiculo::query()->select(self::COLUMNAS)->selectRaw('NULL::varchar AS carroceria')->toBase();

        return Vehiculo::query()->fromSub($vehiculos->unionAll($carretas), 'vehiculo');
    }
}
