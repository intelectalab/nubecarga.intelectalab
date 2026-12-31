<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Modulos\Maestros\Dominio\DocumentoDeCliente;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Quién envía la carga, quién la recibe y en cuántos bultos: lo que la guía de remisión pide además de la orden. */
final class PartesRecibidas
{
    private const PARTES = ['remitente', 'destinatario'];

    public const NOMBRES = ['remitente_nombre' => 'el nombre de quien envía', 'destinatario_nombre' => 'el nombre de quien recibe'];

    public const MENSAJES = ['bultos.*' => 'Escriba cuántos bultos son, en números enteros hasta 100,000.'];

    public static function reglas(): array
    {
        $reglas = ['bultos' => ['nullable', 'integer', 'between:1,100000']];
        foreach (self::PARTES as $que) {
            $reglas += [
                $que => ['nullable', Rule::in(['CLIENTE', 'OTRO'])],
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
     */
    public static function ordenar(array $datos, array $carga): array
    {
        $partes = [];
        foreach (self::PARTES as $que) {
            $otro = ($datos[$que] ?? null) === 'OTRO';
            $numero = $otro ? trim($datos["{$que}_numero_documento"] ?? '') : '';
            if ($otro && ($problema = DocumentoDeCliente::from($datos["{$que}_tipo_documento"])->problema($numero))) {
                throw ValidationException::withMessages(["{$que}_numero_documento" => $numero === '' ? 'Escriba el número de documento.' : $problema]);
            }
            $partes += [
                $que => $datos[$que] ?? ($que === 'remitente' ? 'CLIENTE' : null),
                "{$que}_tipo_documento" => $otro ? $datos["{$que}_tipo_documento"] : null,
                "{$que}_numero_documento" => $otro ? $numero : null,
                "{$que}_nombre" => $otro ? preg_replace('/\s+/u', ' ', trim($datos["{$que}_nombre"])) : null,
            ];
        }
        // Si ya se declaró en paletas o bultos, no se pregunta dos veces.
        $seCuenta = in_array($carga['unidad_medida'], [UnidadDeMedida::Paleta->value, UnidadDeMedida::Bulto->value], true);

        return $partes + ['bultos' => $seCuenta ? (int) $carga['cantidad_declarada'] : (isset($datos['bultos']) ? (int) $datos['bultos'] : null)];
    }
}
