<?php

namespace App\Modulos\Tarifario\Interfaz;

use App\Modulos\Tarifario\Aplicacion\GestionDeCostos;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeCostos;
use App\Modulos\Tarifario\Infraestructura\Modelos\Concepto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CostoKmController extends ConceptoController
{
    private const KM = 100; // para el ejemplo

    public function __construct(GestionDeCostos $gestion, ListaDeCostos $lista, private readonly CatalogoDeTarifas $catalogo)
    {
        parent::__construct($gestion, $lista);
    }

    protected function valor(Model $r): array
    {
        return ['forma' => 'KILOMETRO', 'valor' => $r->precio_centimos];
    }

    protected function reglas(Request $request): array
    {
        return [[
            'unidad' => ['required', 'string', Rule::in($this->catalogo->unidades())],
            'precio_centimos' => ['bail', 'required', 'integer', 'between:1,100000'],
        ], ['precio_centimos.*' => 'Escriba el costo en soles, entre 0.01 y 1,000 por kilómetro.'], ['unidad' => 'el tipo de unidad']];
    }

    protected function recibir(Request $request): array
    {
        $datos = parent::recibir($request);

        return ['precio_centimos' => (int) $datos['precio_centimos']] + $datos;
    }

    protected function ejemplo(array $datos): array
    {
        return ['cantidad' => self::KM, 'monto' => $datos['precio_centimos'] * self::KM];
    }

    protected function excel(): array
    {
        return [
            'archivo' => 'costo-por-km', 'titulo' => 'Costo por kilómetro', 'uno' => 'tipo de unidad', 'varios' => 'tipos de unidad', 'nota' => 'Costo completo de recorrer un kilómetro.', 'entidad' => 'costo_km',
            'columnas' => ['Unidad' => 16, 'Soles por km' => 18],
            'celdas' => fn (Concepto $c) => [$c->nombre, $c->precio_centimos === null ? null : $c->precio_centimos / 100],
        ];
    }
}
