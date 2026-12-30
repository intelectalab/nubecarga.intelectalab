<?php

namespace App\Modulos\Tarifario\Interfaz;

use App\Modulos\Tarifario\Aplicacion\GestionDeRecargos;
use App\Modulos\Tarifario\Dominio\FormaDeRecargo;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeRecargos;
use App\Modulos\Tarifario\Infraestructura\Modelos\Concepto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RecargoController extends ConceptoController
{
    /** Para el ejemplo: un flete de S/ 1,000 y tres horas. */
    private const FLETE = 100_000;

    private const HORAS = 3;

    public function __construct(GestionDeRecargos $gestion, ListaDeRecargos $lista, private readonly CatalogoDeTarifas $catalogo)
    {
        parent::__construct($gestion, $lista);
    }

    protected function valor(Model $r): array
    {
        return ['forma' => $r->forma->value, 'valor' => $r->valor()];
    }

    protected function reglas(Request $request): array
    {
        return [[
            'tipo' => ['required', 'string', Rule::in(array_keys($this->catalogo->recargos()))],
            'forma' => ['required', 'string', Rule::enum(FormaDeRecargo::class)],
            'precio_centimos' => ['bail', 'exclude_if:forma,PORCENTAJE', 'required', 'integer', 'between:1,100000000'],
            'porcentaje_centesimos' => ['bail', 'exclude_unless:forma,PORCENTAJE', 'required', 'integer', 'between:1,10000'],
        ], [
            'precio_centimos.*' => 'Escriba el precio en soles, entre 0.01 y 1,000,000.',
            'porcentaje_centesimos.*' => 'Escriba el porcentaje, entre 0.01 y 100.',
        ], ['tipo' => 'el recargo', 'forma' => 'cómo se cobra']];
    }

    protected function recibir(Request $request): array
    {
        $datos = parent::recibir($request) + ['precio_centimos' => null, 'porcentaje_centesimos' => null];

        return array_merge($datos, array_map(fn ($n) => $n === null ? null : (int) $n, ['precio_centimos' => $datos['precio_centimos'], 'porcentaje_centesimos' => $datos['porcentaje_centesimos']]));
    }

    protected function ejemplo(array $datos): array
    {
        $forma = FormaDeRecargo::from($datos['forma']);

        return ['cantidad' => $forma === FormaDeRecargo::Porcentaje ? self::FLETE : self::HORAS, 'monto' => $forma->monto($datos['precio_centimos'] ?? $datos['porcentaje_centesimos'], self::FLETE, self::HORAS)];
    }

    protected function excel(): array
    {
        return [
            'archivo' => 'recargos', 'titulo' => 'Recargos', 'uno' => 'recargo', 'varios' => 'recargos', 'nota' => 'Precios sin IGV.', 'entidad' => 'recargo',
            'columnas' => ['Recargo' => 34, 'Cómo se cobra' => 26, 'Precio en soles' => 18, 'Porcentaje del flete' => 22],
            'celdas' => fn (Concepto $c) => [$c->nombre, FormaDeRecargo::tryFrom((string) $c->forma)?->nombre(), $c->precio_centimos === null ? null : $c->precio_centimos / 100, $c->porcentaje_centesimos === null ? null : $c->porcentaje_centesimos / 100],
        ];
    }
}
