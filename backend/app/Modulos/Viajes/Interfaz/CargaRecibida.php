<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use Illuminate\Validation\Rule;

/** Lo que comparten la solicitud y la orden: qué se lleva, de dónde y a dónde. */
final class CargaRecibida
{
    public const NOMBRES = [
        'cliente_id' => 'el cliente', 'ruta_id' => 'la ruta', 'tipo_carga' => 'el tipo de carga', 'descripcion_carga' => 'la descripción de la carga', 'unidad_medida' => 'cómo se declara la carga', 'sucursal_id' => 'la sucursal',
        'origen_ubigeo' => 'el distrito de recojo', 'origen_direccion' => 'la dirección de recojo', 'destino_ubigeo' => 'el distrito de entrega', 'destino_direccion' => 'la dirección de entrega',
        'fecha_requerida' => 'la fecha', 'motivo' => 'el motivo', 'recargos.*.tipo' => 'el recargo',
    ];

    public const MENSAJES = [
        'cantidad_declarada.*' => 'Escriba una cantidad mayor que cero, hasta 100,000 y con tres decimales como máximo.',
        'peso_canonico_kg.*' => 'Escriba el peso en toneladas, hasta 100.',
        'origen_ubigeo.*' => 'Elija el distrito donde se recoge.',
        'destino_ubigeo.*' => 'Elija el distrito donde se entrega.',
    ];

    public static function reglas(CatalogoDeTarifas $catalogo): array
    {
        return [
            'sucursal_id' => ['nullable', 'uuid'],
            'cliente_id' => ['required', 'uuid'],
            'ruta_id' => ['required', 'uuid'],
            'origen_ubigeo' => ['bail', 'required', 'string', 'regex:/^\d{6}$/D', 'exists:ubigeo,codigo'],
            'origen_direccion' => ['nullable', 'string', 'max:250'],
            'destino_ubigeo' => ['bail', 'required', 'string', 'regex:/^\d{6}$/D', 'exists:ubigeo,codigo'],
            'destino_direccion' => ['nullable', 'string', 'max:250'],
            'tipo_carga' => ['required', 'string', Rule::in(array_keys($catalogo->cargas()))],
            'descripcion_carga' => ['nullable', 'string', 'max:300'],
            'cantidad_declarada' => ['bail', 'nullable', 'numeric', 'gt:0', 'max:100000', 'decimal:0,3'],
            'unidad_medida' => ['nullable', 'required_with:cantidad_declarada', 'string', Rule::enum(UnidadDeMedida::class)],
            'peso_canonico_kg' => ['nullable', 'integer', 'between:1,100000'],
        ];
    }

    /** @param array<string, mixed> $datos ya validados */
    public static function ordenar(array $datos): array
    {
        $texto = fn (string $campo) => trim($datos[$campo] ?? '') ?: null;
        $cantidad = isset($datos['cantidad_declarada']) ? (float) $datos['cantidad_declarada'] : null;
        $medida = $cantidad === null ? null : UnidadDeMedida::from($datos['unidad_medida']);
        if ($medida && ! $medida->admiteDecimales() && floor($cantidad) !== $cantidad) {
            throw new ErrorDeNegocio('CANTIDAD_CON_DECIMALES', "Escriba un número entero: se cuenta en {$medida->nombre()}.", 422, 'cantidad_declarada');
        }
        $peso = isset($datos['peso_canonico_kg']) ? (int) $datos['peso_canonico_kg'] : null;
        $kilos = $medida ? $medida->kilos($cantidad, $peso) : $peso;
        if ($kilos !== null && ($kilos < 1 || $kilos > 100000)) {
            throw new ErrorDeNegocio('PESO_FUERA_DE_RANGO', 'El peso debe estar entre 1 kg y 100 toneladas.', 422, 'cantidad_declarada');
        }

        return [
            'cliente_id' => $datos['cliente_id'], 'ruta_id' => $datos['ruta_id'], 'origen_ubigeo' => $datos['origen_ubigeo'], 'origen_direccion' => $texto('origen_direccion'),
            'destino_ubigeo' => $datos['destino_ubigeo'], 'destino_direccion' => $texto('destino_direccion'), 'tipo_carga' => $datos['tipo_carga'], 'descripcion_carga' => $texto('descripcion_carga'),
            'cantidad_declarada' => $cantidad, 'unidad_medida' => $medida?->value, 'peso_canonico_kg' => $kilos,
        ];
    }

    /** «20 paletas», «28.5 toneladas». */
    public static function escrita(?float $cantidad, ?string $medida): ?string
    {
        return $cantidad === null ? null : rtrim(rtrim(number_format($cantidad, 3), '0'), '.').' '.mb_strtolower(UnidadDeMedida::from($medida)->nombre());
    }
}
