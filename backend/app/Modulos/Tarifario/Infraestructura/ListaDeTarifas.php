<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Tarifario\Infraestructura\Modelos\Tarifa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Las tarifas son de toda la empresa: no se separan por sucursal. */
final class ListaDeTarifas
{
    public const ORDENES = [
        'ruta' => 'ruta.nombre', 'modelo' => 'tarifa.modelo', 'unidad' => 'tarifa.unidad', 'precio' => 'tarifa.precio_centimos',
        'desde' => 'tarifa.vigencia_desde', 'cliente' => 'cliente.razon_social', 'estado' => 'estado',
    ];

    public const ESTADOS = ['VIGENTE', 'PROGRAMADA', 'CERRADA', 'ANULADA'];

    public const AVISO_DIAS = 30;

    /** @param array{buscar?: ?string, para?: ?string, ruta?: ?string, unidad?: ?string, modelo?: ?string, estado?: ?string, fecha?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(array $filtros): Builder
    {
        $consulta = $this->todas()
            ->when($filtros['para'] ?? null, fn (Builder $c, string $para) => match ($para) {
                'GENERAL' => $c->whereNull('tarifa.cliente_id'),
                'CONVENIO' => $c->whereNotNull('tarifa.cliente_id'),
                default => $c->where('tarifa.cliente_id', $para),
            })
            ->when($filtros['ruta'] ?? null, fn (Builder $c, string $id) => $c->where('tarifa.ruta_id', $id))
            ->when($filtros['unidad'] ?? null, fn (Builder $c, string $unidad) => $c->where('tarifa.unidad', $unidad))
            ->when($filtros['modelo'] ?? null, fn (Builder $c, string $modelo) => $c->where('tarifa.modelo', $modelo));

        // Con una fecha se ve lo que regía ese día, sin importar cómo esté hoy.
        if ($fecha = $filtros['fecha'] ?? null) {
            $this->queRigen($consulta, $fecha);
        } elseif (($estado = $filtros['estado'] ?? null) !== 'TODAS') {
            $estado === null
                ? $consulta->whereNull('tarifa.anulada_en')->where(fn (Builder $c) => $c->whereNull('tarifa.vigencia_hasta')->orWhere('tarifa.vigencia_hasta', '>=', self::hoy()))
                : $consulta->whereRaw(self::ESTADO.' = ?', [self::hoy(), self::hoy(), $estado]);
        }

        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['ruta.nombre', "coalesce(cliente.razon_social, '')", "coalesce(cliente.numero_documento, '')", 'tarifa.unidad']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'ruta'], $filtros['direccion'] ?? 'asc', 'tarifa.id');

        return $consulta;
    }

    public function una(string $id): Tarifa
    {
        return $this->todas()->findOrFail($id);
    }

    /** @return list<Tarifa> todas las que hubo para lo mismo, de la más nueva a la más antigua */
    public function historial(Tarifa $tarifa): array
    {
        return $this->todas()->paraLoMismo($tarifa->only(Tarifa::CLAVE))->orderByDesc('tarifa.vigencia_desde')->orderByDesc('tarifa.id')->get()->all();
    }

    /** @return list<Tarifa> lo demás que rige hoy en la misma ruta y unidad: convenios, la general u otras cargas */
    public function otras(Tarifa $tarifa): array
    {
        return $this->queRigen($this->todas(), self::hoy())->where('tarifa.ruta_id', $tarifa->ruta_id)->where('tarifa.unidad', $tarifa->unidad)->whereKeyNot($tarifa->id)
            ->where(fn (Builder $c) => $c->whereRaw('tarifa.cliente_id IS DISTINCT FROM ?', [$tarifa->cliente_id])->orWhereRaw('tarifa.tipo_carga IS DISTINCT FROM ?', [$tarifa->tipo_carga]))
            ->orderByRaw('cliente.razon_social NULLS FIRST')->orderBy('tarifa.id')->get()->all();
    }

    /** @return array{generales: int, convenios: int, vencen: int, programadas: int, rutas: int, rutas_sin_tarifa: int} */
    public function resumen(): array
    {
        $hoy = self::hoy();
        $vigentes = fn () => $this->queRigen(Tarifa::query(), $hoy);
        $rutas = fn () => DB::table('ruta')->where('ruta.estado', 'ACTIVO')->whereNull('ruta.deleted_at');

        return [
            'generales' => $vigentes()->whereNull('cliente_id')->count(),
            'convenios' => $vigentes()->whereNotNull('cliente_id')->count(),
            'vencen' => $vigentes()->where('vigencia_hasta', '<=', now('America/Lima')->addDays(self::AVISO_DIAS)->toDateString())->whereRaw('NOT '.self::SIGUE)->count(),
            'programadas' => Tarifa::whereNull('anulada_en')->where('vigencia_desde', '>', $hoy)->count(),
            'rutas' => $rutas()->count(),
            'rutas_sin_tarifa' => $rutas()->whereNotExists(self::vigentesDeLaRuta())->count(),
        ];
    }

    /** Agrega a una lista de rutas cuántas tarifas vigentes tiene cada una. */
    public static function contarPorRuta(Builder $rutas): Builder
    {
        return $rutas->selectSub(self::vigentesDeLaRuta()->selectRaw('count(*)'), 'tarifas');
    }

    private static function vigentesDeLaRuta(): \Illuminate\Database\Query\Builder
    {
        return DB::table('tarifa')->whereColumn('tarifa.ruta_id', 'ruta.id')->whereColumn('tarifa.tenant_id', 'ruta.tenant_id')
            ->whereNull('tarifa.anulada_en')->whereNull('tarifa.deleted_at')->where('tarifa.vigencia_desde', '<=', self::hoy())
            ->where(fn ($c) => $c->whereNull('tarifa.vigencia_hasta')->orWhere('tarifa.vigencia_hasta', '>=', self::hoy()));
    }

    /** El estado sale de las fechas: nadie lo escribe ni hay que actualizarlo cada día. */
    private const ESTADO = "CASE WHEN tarifa.anulada_en IS NOT NULL THEN 'ANULADA' WHEN tarifa.vigencia_desde > ? THEN 'PROGRAMADA' WHEN tarifa.vigencia_hasta < ? THEN 'CERRADA' ELSE 'VIGENTE' END";

    /** Hay otra que continúa al terminar esta. */
    private const SIGUE = <<<'SQL'
        EXISTS (SELECT 1 FROM tarifa s WHERE s.tenant_id = tarifa.tenant_id AND s.ruta_id = tarifa.ruta_id AND s.cliente_id IS NOT DISTINCT FROM tarifa.cliente_id
            AND s.unidad = tarifa.unidad AND s.tipo_carga IS NOT DISTINCT FROM tarifa.tipo_carga AND s.vigencia_desde = tarifa.vigencia_hasta + 1 AND s.anulada_en IS NULL AND s.deleted_at IS NULL)
        SQL;

    private function todas(): Builder
    {
        return Tarifa::query()->select('tarifa.*')
            ->selectRaw(self::ESTADO.' AS estado', [self::hoy(), self::hoy()])
            ->selectRaw(self::SIGUE.' AS sigue')
            ->addSelect(['ruta.nombre AS ruta_nombre', 'ruta.km_reales AS ruta_km', 'ruta.estado AS ruta_estado', 'cliente.razon_social AS cliente_nombre', 'cliente.estado AS cliente_estado', 'autor.nombre AS autor'])
            ->join('ruta', 'ruta.id', '=', 'tarifa.ruta_id')
            ->leftJoin('cliente', 'cliente.id', '=', 'tarifa.cliente_id')
            ->leftJoin('usuario AS autor', 'autor.id', '=', 'tarifa.creada_por');
    }

    private function queRigen(Builder $consulta, string $dia): Builder
    {
        return $consulta->whereNull('tarifa.anulada_en')->where('tarifa.vigencia_desde', '<=', $dia)
            ->where(fn (Builder $c) => $c->whereNull('tarifa.vigencia_hasta')->orWhere('tarifa.vigencia_hasta', '>=', $dia));
    }

    /**
     * La que se cobra ese día: primero el convenio del cliente y después la general; en cada una, la de esa carga antes que la de cualquier carga.
     */
    public function queSeCobra(string $rutaId, string $unidad, string $tipoCarga, ?string $clienteId, string $dia): ?Tarifa
    {
        return $this->queRigen($this->todas(), $dia)->where('tarifa.ruta_id', $rutaId)->where('tarifa.unidad', $unidad)
            ->where(fn (Builder $c) => $c->whereNull('tarifa.tipo_carga')->orWhere('tarifa.tipo_carga', $tipoCarga))
            ->where(fn (Builder $c) => $c->whereNull('tarifa.cliente_id')->when($clienteId, fn (Builder $c) => $c->orWhere('tarifa.cliente_id', $clienteId)))
            ->orderByRaw('tarifa.cliente_id IS NULL, tarifa.tipo_carga IS NULL')->first();
    }

    public static function hoy(): string
    {
        return now('America/Lima')->toDateString();
    }
}
