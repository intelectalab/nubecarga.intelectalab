<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Tarifario\Infraestructura\Modelos\Concepto;
use App\Modulos\Tarifario\Infraestructura\Modelos\CostoKm;
use App\Modulos\Tarifario\Infraestructura\Modelos\Recargo;
use Illuminate\Database\Eloquent\Builder;

/** Una fila por recargo o por tipo de unidad, con lo que rige hoy y lo que viene. También los que aún no tienen precio. */
abstract class ListaDeConceptos
{
    public const ORDENES = ['nombre' => 'concepto.orden', 'precio' => 'actual.precio_centimos', 'desde' => 'actual.vigencia_desde', 'estado' => self::ESTADO];

    public const ESTADOS = ['VIGENTE', 'PROGRAMADA', 'CERRADA', 'SIN_PRECIO'];

    private const ESTADO = "coalesce(actual.estado, 'SIN_PRECIO')";

    /** @return class-string<Recargo|CostoKm> */
    abstract protected function modelo(): string;

    /** Código, nombre y orden de cada concepto. */
    abstract protected function conceptos(): mixed;

    /** @param array{buscar?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(array $filtros): Builder
    {
        $consulta = $this->todos()->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->whereRaw(self::ESTADO.' = ?', [$estado]));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['concepto.nombre']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'concepto.codigo');

        return $consulta;
    }

    public function uno(string $codigo): Concepto
    {
        return $this->todos()->where('concepto.codigo', $codigo)->firstOrFail();
    }

    /** @return list<Recargo|CostoKm> de lo más nuevo a lo más antiguo */
    public function historial(string $codigo): array
    {
        [$modelo, $hoy] = [$this->modelo(), ListaDeTarifas::hoy()];
        $tabla = (new $modelo)->getTable();

        return $modelo::paraLoMismo([$modelo::CLAVE[0] => $codigo])->select("{$tabla}.*")->selectRaw($modelo::sqlDeEstado().' AS estado', [$hoy, $hoy])
            ->addSelect('autor.nombre AS autor')->leftJoin('usuario AS autor', 'autor.id', '=', "{$tabla}.creada_por")
            ->orderByDesc("{$tabla}.vigencia_desde")->orderByDesc("{$tabla}.id")->get()->all();
    }

    /** @return array<string, Recargo|CostoKm> código => lo que rige ese día */
    public function vigentes(string $dia): array
    {
        return $this->modelo()::queRigen($dia)->get()->keyBy($this->modelo()::CLAVE[0])->all();
    }

    /** El registro que la fila ya trae, con su tipo. */
    public function comoRegistro(Concepto $fila): Recargo|CostoKm
    {
        return (new ($this->modelo()))->newFromBuilder($fila->getAttributes());
    }

    private function todos(): Builder
    {
        [$modelo, $hoy] = [$this->modelo(), ListaDeTarifas::hoy()];
        $tabla = (new $modelo)->getTable();
        $suyos = fn () => $modelo::query()->whereNull("{$tabla}.anulada_en")->whereColumn("{$tabla}.".$modelo::CLAVE[0], 'concepto.codigo');
        // Lo de hoy; si no hay, lo próximo; si no, lo último que rigió.
        $actual = $suyos()->select("{$tabla}.*")->selectRaw($modelo::sqlDeEstado().' AS estado', [$hoy, $hoy])->addSelect('autor.nombre AS autor')
            ->leftJoin('usuario AS autor', 'autor.id', '=', "{$tabla}.creada_por")
            ->orderByRaw("{$tabla}.vigencia_desde <= ? AND coalesce({$tabla}.vigencia_hasta >= ?, true) DESC, {$tabla}.vigencia_desde > ? DESC, abs({$tabla}.vigencia_desde - ?::date)", [$hoy, $hoy, $hoy, $hoy])->limit(1);
        $proximo = $suyos()->select("{$tabla}.vigencia_desde")->where("{$tabla}.vigencia_desde", '>', $hoy)->orderBy("{$tabla}.vigencia_desde")->limit(1);

        return Concepto::query()->fromSub($this->conceptos(), 'concepto')->leftJoinLateral($actual, 'actual')
            ->select(['concepto.codigo', 'concepto.nombre', 'actual.*'])->selectRaw(self::ESTADO.' AS estado')->selectSub($proximo, 'proximo_desde');
    }
}
