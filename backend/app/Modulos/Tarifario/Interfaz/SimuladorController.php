<?php

namespace App\Modulos\Tarifario\Interfaz;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Aplicacion\SimuladorDeFlete;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeRecargos;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Los importes van en céntimos de sol. */
final class SimuladorController
{
    public function __construct(private readonly SimuladorDeFlete $simulador, private readonly CatalogoDeTarifas $catalogo, private readonly Permisos $permisos) {}

    /** Los recargos que se pueden marcar. Sin forma ni valor: todavía no tienen precio. */
    public function recargos(ListaDeRecargos $lista): JsonResponse
    {
        $vigentes = $lista->vigentes(ListaDeTarifas::hoy());

        return $this->datos(array_map(fn (object $t) => [
            'tipo' => $t->codigo, 'nombre' => $t->nombre, 'tipo_carga' => $t->tipo_carga,
            'forma' => ($vigentes[$t->codigo] ?? null)?->forma->value, 'valor' => ($vigentes[$t->codigo] ?? null)?->valor(),
        ], array_values($this->catalogo->recargos())));
    }

    public function simular(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'ruta_id' => ['required', 'uuid'],
            'cliente_id' => ['nullable', 'uuid'],
            'unidad' => ['required', 'string', Rule::in($this->catalogo->unidades())],
            'tipo_carga' => ['required', 'string', Rule::in(array_keys($this->catalogo->cargas()))],
            'cantidad' => ['nullable', 'integer', 'between:1,100000'],
            'precio_centimos' => ['nullable', 'integer', 'between:1,100000000'],
            'costo_km_centimos' => ['nullable', 'integer', 'between:1,100000'],
            'vuelve_vacio' => ['nullable', 'boolean'],
            'recargos' => ['nullable', 'array', 'max:20'],
            'recargos.*.tipo' => ['required', 'string', 'distinct', Rule::in(array_keys($this->catalogo->recargos()))],
            'recargos.*.horas' => ['nullable', 'integer', 'between:1,999'],
        ], [
            'cantidad.*' => 'Escriba una cantidad mayor que cero: hasta 100 toneladas, o hasta 100,000 paletas o bultos.',
            'precio_centimos.*' => 'Escriba el precio en soles, entre 0.01 y 1,000,000.',
            'costo_km_centimos.*' => 'Escriba el costo en soles, entre 0.01 y 1,000 por kilómetro.',
            'recargos.*.horas.*' => 'Escriba las horas en números enteros, entre 1 y 999.',
        ], ['ruta_id' => 'la ruta', 'cliente_id' => 'el cliente', 'unidad' => 'el tipo de unidad', 'tipo_carga' => 'el tipo de carga', 'recargos.*.tipo' => 'el recargo']);
        $ruta = Ruta::where('estado', 'ACTIVO')->find($datos['ruta_id']) ?? throw new ErrorDeNegocio('RUTA_NO_DISPONIBLE', 'Esa ruta no existe o está inactiva. Elija otra de la lista.', 422, 'ruta_id');
        $entero = fn (string $campo) => isset($datos[$campo]) ? (int) $datos[$campo] : null;
        $veCosto = $this->permisos->tiene($request->user(), Permiso::VerMargenes);

        return $this->datos($this->simulador->simular($ruta->id, $ruta->km_reales, [
            'unidad' => $datos['unidad'], 'tipo_carga' => $datos['tipo_carga'], 'cliente_id' => $datos['cliente_id'] ?? null,
            // En esta pantalla se escribe una sola cantidad, según cómo se cobra.
            'peso_kg' => $entero('cantidad'), 'cantidad' => $entero('cantidad'), 'precio_centimos' => $entero('precio_centimos'), 'costo_km_centimos' => $entero('costo_km_centimos'),
            'vuelve_vacio' => (bool) ($datos['vuelve_vacio'] ?? false),
            'recargos' => array_map(fn (array $r) => ['tipo' => $r['tipo'], 'horas' => isset($r['horas']) ? (int) $r['horas'] : null], array_values($datos['recargos'] ?? [])),
        ], $veCosto, ListaDeTarifas::hoy()) + ['km' => $ruta->km_reales]);
    }

    private function datos(array $datos): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []]);
    }
}
