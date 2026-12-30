<?php

namespace App\Modulos\Maestros\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/** Conductores con la licencia y el SCTR que tienen en uso. Son de toda la empresa: no se separan por sucursal. */
final class ListaDeConductores
{
    public const ORDENES = [
        'nombre' => "conductor.apellidos || ' ' || conductor.nombres", 'documento' => 'conductor.numero_documento',
        'categoria' => 'licencia.categoria', 'licencia' => 'licencia.fecha_vencimiento', 'sctr' => 'sctr.fecha_vencimiento',
    ];

    /** Lo mismo que Habilitacion::problemas() === [], para filtrar en la base. */
    private const HABILITADO = '(coalesce(licencia.fecha_vencimiento >= ?, false) AND coalesce(sctr.fecha_vencimiento >= ?, false))';

    /** @param array{buscar?: ?string, categoria?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(array $filtros): Builder
    {
        $hoy = $this->hoy();
        $consulta = $this->conDocumentos()
            ->when($filtros['categoria'] ?? null, fn (Builder $c, string $v) => $c->where('licencia.categoria', $v))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $v) => match ($v) {
                'INACTIVO' => $c->where('conductor.estado', 'INACTIVO'),
                'HABILITADO' => $c->where('conductor.estado', 'ACTIVO')->whereRaw(self::HABILITADO, [$hoy, $hoy]),
                default => $c->where('conductor.estado', 'ACTIVO')->whereRaw('NOT '.self::HABILITADO, [$hoy, $hoy]),
            });

        Lista::buscar($consulta, $filtros['buscar'] ?? null, [
            "conductor.nombres || ' ' || conductor.apellidos", "conductor.apellidos || ' ' || conductor.nombres", 'conductor.numero_documento',
            "coalesce(licencia.numero, '')", "coalesce(conductor.telefono, '')",
        ]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'conductor.id');

        return $consulta;
    }

    public function buscar(string $id): Conductor
    {
        return $this->conDocumentos()->where('conductor.id', $id)->firstOrFail();
    }

    /** Todos los activos por apellido, para marcar a varios. */
    public function activos(): Builder
    {
        $consulta = $this->conDocumentos()->where('conductor.estado', 'ACTIVO');
        Lista::ordenar($consulta, self::ORDENES['nombre'], 'asc', 'conductor.id');

        return $consulta;
    }

    /** @return array{activos: int, inactivos: int, habilitados: int, con_sctr: int, licencias_por_vencer: int} */
    public function resumen(): array
    {
        $hoy = $this->hoy();
        $activos = fn () => $this->conDocumentos()->where('conductor.estado', 'ACTIVO');

        return [
            'activos' => $activos()->count(),
            'inactivos' => Conductor::where('estado', 'INACTIVO')->count(),
            'habilitados' => $activos()->whereRaw(self::HABILITADO, [$hoy, $hoy])->count(),
            'con_sctr' => $activos()->where('sctr.fecha_vencimiento', '>=', $hoy)->count(),
            'licencias_por_vencer' => $activos()->whereBetween('licencia.fecha_vencimiento', [$hoy, now('America/Lima')->addDays(30)->toDateString()])->count(),
        ];
    }

    private function conDocumentos(): Builder
    {
        $unir = fn (string $alias, string $tipo) => fn (JoinClause $j) => $j->on("{$alias}.conductor_id", '=', 'conductor.id')->on("{$alias}.tenant_id", '=', 'conductor.tenant_id')
            ->where("{$alias}.tipo", $tipo)->whereNull("{$alias}.archivado_en")->whereNull("{$alias}.deleted_at");

        return Conductor::query()->select('conductor.*')
            ->selectRaw('licencia.numero AS licencia_numero, licencia.categoria AS licencia_categoria, licencia.fecha_vencimiento AS licencia_vence, sctr.fecha_vencimiento AS sctr_vence')
            ->leftJoin('documento_adjunto AS licencia', $unir('licencia', 'LICENCIA'))
            ->leftJoin('documento_adjunto AS sctr', $unir('sctr', 'SCTR'));
    }

    private function hoy(): string
    {
        return now('America/Lima')->toDateString();
    }
}
