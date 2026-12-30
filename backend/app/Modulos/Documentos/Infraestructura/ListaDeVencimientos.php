<?php

namespace App\Modulos\Documentos\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Documentos\Dominio\EstadoDeVencimiento;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/** Lo que vence, en un solo lugar (doc 41). Solo documentos en uso de unidades y conductores activos. */
final class ListaDeVencimientos
{
    private const TITULAR = "coalesce(vehiculo.placa, remolque.placa, conductor.apellidos || ' ' || conductor.nombres)";

    private const ENTIDADES = ['VEHICULO' => 'vehiculo', 'CARRETA' => 'remolque', 'CONDUCTOR' => 'conductor'];

    public const ORDENES = [
        'vence' => 'documento_adjunto.fecha_vencimiento', 'documento' => 'documento_adjunto.tipo',
        'placa' => self::TITULAR, 'numero' => 'documento_adjunto.numero',
    ];

    /**
     * @param  list<string>  $origenes  los que la persona puede ver
     * @param  array{buscar?: ?string, origen?: ?string, tipo?: ?string, plazo?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string}  $filtros
     */
    public function consulta(array $origenes, array $filtros): Builder
    {
        $consulta = $this->vigentes($origenes)->select('documento_adjunto.*')
            ->selectRaw('coalesce(vehiculo.placa, remolque.placa) AS placa, coalesce(vehiculo.tipo, remolque.tipo) AS tipo_de_unidad, conductor.nombres || \' \' || conductor.apellidos AS conductor')
            ->when($filtros['origen'] ?? null, fn (Builder $c, string $v) => $c->where('documento_adjunto.entidad', self::ENTIDADES[$v]))
            ->when($filtros['tipo'] ?? null, fn (Builder $c, string $v) => $c->where('documento_adjunto.tipo', $v))
            ->when($filtros['plazo'] ?? null, fn (Builder $c, string $v) => $this->entre($c, 0, (int) $v))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $v) => $this->entre($c, ...EstadoDeVencimiento::from($v)->dias()));

        // «soat» encuentra por el nombre que se ve, no por el código guardado.
        $nombres = 'CASE documento_adjunto.tipo '.implode(' ', array_map(fn (TipoDeDocumento $t) => "WHEN '{$t->value}' THEN '{$t->nombre()}'", TipoDeDocumento::cases())).' END';
        $placa = 'coalesce(vehiculo.placa, remolque.placa)';
        Lista::buscar($consulta, $filtros['buscar'] ?? null, [$placa, "left({$placa}, 3) || '-' || substr({$placa}, 4)", 'documento_adjunto.numero', $nombres." || ' ' || coalesce(documento_adjunto.categoria, '')", "conductor.nombres || ' ' || conductor.apellidos", self::TITULAR]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'vence'], $filtros['direccion'] ?? 'asc', 'documento_adjunto.id');

        return $consulta;
    }

    /**
     * @param  list<string>  $origenes
     * @return array{vencidos: int, en_7_dias: int, en_30_dias: int}
     */
    public function resumen(array $origenes): array
    {
        return [
            'vencidos' => $this->entre($this->vigentes($origenes), ...EstadoDeVencimiento::Vencido->dias())->count(),
            'en_7_dias' => $this->entre($this->vigentes($origenes), 0, 7)->count(),
            'en_30_dias' => $this->entre($this->vigentes($origenes), 0, 30)->count(),
        ];
    }

    /** @param list<string> $origenes */
    private function vigentes(array $origenes): Builder
    {
        $unir = fn (string $tabla) => fn (JoinClause $j) => $j->on("{$tabla}.id", '=', "documento_adjunto.{$tabla}_id")->on("{$tabla}.tenant_id", '=', 'documento_adjunto.tenant_id');

        return DocumentoAdjunto::query()
            ->leftJoin('vehiculo', $unir('vehiculo'))->leftJoin('remolque', $unir('remolque'))->leftJoin('conductor', $unir('conductor'))
            ->whereIn('documento_adjunto.entidad', array_map(fn (string $o) => self::ENTIDADES[$o], $origenes))
            ->whereNull('documento_adjunto.archivado_en')->whereNotNull('documento_adjunto.fecha_vencimiento')
            ->whereRaw("coalesce(vehiculo.estado, remolque.estado, conductor.estado) = 'ACTIVO'")
            ->whereRaw('coalesce(vehiculo.deleted_at, remolque.deleted_at, conductor.deleted_at) IS NULL');
    }

    private function entre(Builder $consulta, ?int $desde, ?int $hasta): Builder
    {
        $dia = fn (int $dias) => now('America/Lima')->addDays($dias)->toDateString();

        return $consulta
            ->when($desde !== null, fn (Builder $c) => $c->where('documento_adjunto.fecha_vencimiento', '>=', $dia($desde)))
            ->when($hasta !== null, fn (Builder $c) => $c->where('documento_adjunto.fecha_vencimiento', '<=', $dia($hasta)));
    }
}
