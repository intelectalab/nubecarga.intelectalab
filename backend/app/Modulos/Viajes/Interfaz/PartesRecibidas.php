<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Modulos\Guias\Dominio\MotivoDeTraslado;
use App\Modulos\Maestros\Dominio\DocumentoDeCliente;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Quién envía la carga, quién la recibe y en cuántos bultos: lo que la guía de remisión pide además de la orden. */
final class PartesRecibidas
{
    private const PARTES = ['remitente', 'destinatario'];

    public const NOMBRES = ['remitente_nombre' => 'el nombre de quien envía', 'destinatario_nombre' => 'el nombre de quien recibe', 'proveedor_nombre' => 'el nombre del proveedor'];

    public const MENSAJES = ['bultos.*' => 'Escriba cuántos bultos son, en números enteros hasta 100,000.'];

    public static function reglas(): array
    {
        $reglas = ['bultos' => ['nullable', 'integer', 'between:1,100000'], 'proveedor_tipo_documento' => ['nullable', 'required_with:proveedor_numero_documento,proveedor_nombre', Rule::enum(DocumentoDeCliente::class)],
            'proveedor_numero_documento' => ['nullable', 'string', 'max:20'], 'proveedor_nombre' => ['nullable', 'required_with:proveedor_numero_documento', 'string', 'max:200']];
        foreach (self::PARTES as $que) {
            $reglas += [
                $que => ['nullable', Rule::in(['CLIENTE', 'EMPRESA', 'OTRO'])],
                "{$que}_tipo_documento" => ['nullable', "required_if:{$que},OTRO", Rule::enum(DocumentoDeCliente::class)],
                "{$que}_numero_documento" => ['nullable', 'string', 'max:20'],
                "{$que}_nombre" => ['nullable', "required_if:{$que},OTRO", 'string', 'max:200'],
            ];
        }

        return $reglas;
    }

    /**
     * @param  array<string, mixed>  $datos  ya validados
     * @param  array<string, mixed>  $carga  lo que devuelve CargaRecibida::ordenar
     * @param  ?MotivoDeTraslado  $motivo  solo en carga propia
     */
    public static function ordenar(array $datos, array $carga, bool $cargaPropia = false, ?MotivoDeTraslado $motivo = null): array
    {
        if ($cargaPropia) {
            $datos['remitente'] = 'EMPRESA';
            $recibe = $datos['destinatario'] ?? null;
            $datos['destinatario'] = match ($motivo?->destinatario()) {
                'EMPRESA' => 'EMPRESA',
                'OTRO' => $recibe === 'EMPRESA' ? null : $recibe, // En una venta recibe el comprador.
                default => $recibe,
            };
        }
        // La empresa solo es parte de su propia carga, y ahí no hay cliente.
        foreach (self::PARTES as $que) {
            if (($datos[$que] ?? null) === ($cargaPropia ? 'CLIENTE' : 'EMPRESA')) {
                throw ValidationException::withMessages([$que => $cargaPropia ? 'La carga es de su empresa: no hay cliente. Elija quién la recibe.' : 'Su empresa lleva la carga del cliente. Elija al cliente o a otra persona.']);
            }
        }
        $partes = [];
        foreach (self::PARTES as $que) {
            $partes += [$que => $datos[$que] ?? ($que === 'remitente' ? 'CLIENTE' : null)] + self::identidad($datos, $que, ($datos[$que] ?? null) === 'OTRO');
        }
        $partes += self::identidad($datos, 'proveedor', $motivo === MotivoDeTraslado::Compra && trim(($datos['proveedor_numero_documento'] ?? '').($datos['proveedor_nombre'] ?? '')) !== '');
        // Si ya se declaró en paletas o bultos, no se pregunta dos veces.
        $seCuenta = in_array($carga['unidad_medida'], [UnidadDeMedida::Paleta->value, UnidadDeMedida::Bulto->value], true);

        return $partes + ['bultos' => $seCuenta ? (int) $carga['cantidad_declarada'] : (isset($datos['bultos']) ? (int) $datos['bultos'] : null)];
    }

    /** Documento y nombre de quien no es el cliente ni la empresa. Sin él, vacíos. */
    private static function identidad(array $datos, string $que, bool $lleva): array
    {
        $numero = $lleva ? trim($datos["{$que}_numero_documento"] ?? '') : '';
        if ($lleva && ($problema = DocumentoDeCliente::from($datos["{$que}_tipo_documento"])->problema($numero))) {
            throw ValidationException::withMessages(["{$que}_numero_documento" => $numero === '' ? 'Escriba el número de documento.' : $problema]);
        }

        return [
            "{$que}_tipo_documento" => $lleva ? $datos["{$que}_tipo_documento"] : null,
            "{$que}_numero_documento" => $lleva ? $numero : null,
            "{$que}_nombre" => $lleva ? preg_replace('/\s+/u', ' ', trim($datos["{$que}_nombre"])) : null,
        ];
    }
}
