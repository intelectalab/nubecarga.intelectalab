<?php

namespace App\Modulos\Sitio\Interfaz;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Sitio\Aplicacion\RegistrarReclamacion;
use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ReclamacionController
{
    private const TELEFONO = ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s()-]{6,}$/'];

    public function registrar(Request $request, RegistrarReclamacion $registrar): JsonResponse
    {
        $menor = $request->boolean('menor');
        $request->merge(['documento_numero' => mb_strtoupper(preg_replace('/\s+/', '', (string) $request->input('documento_numero')))]);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(HojaDeReclamacion::TIPOS))],
            'nombre' => ['required', 'string', 'max:120'],
            'documento_tipo' => ['required', Rule::in(array_keys(HojaDeReclamacion::DOCUMENTOS))],
            'documento_numero' => ['required', 'string', $this->documento((string) $request->input('documento_tipo'))],
            'domicilio' => ['required', 'string', 'max:250'],
            'telefono' => self::TELEFONO,
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'menor' => ['required', 'boolean'],
            'apoderado_nombre' => [Rule::requiredIf($menor), 'nullable', 'string', 'max:120'],
            'apoderado_domicilio' => ['nullable', 'string', 'max:250'],
            'apoderado_telefono' => self::TELEFONO,
            'apoderado_email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'bien' => ['required', Rule::in(array_keys(HojaDeReclamacion::BIENES))],
            'descripcion' => ['required', 'string', 'max:500'],
            'monto_centimos' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'detalle' => ['required', 'string', 'max:3000'],
            'pedido' => ['required', 'string', 'max:1500'],
            'acepta' => ['accepted'],
        ], ['acepta.accepted' => 'Marque la casilla para registrar la hoja: reemplaza a su firma.', 'telefono.regex' => 'Escriba un teléfono válido o deje el campo vacío.'],
            ['documento_tipo' => 'tipo de documento', 'documento_numero' => 'número de documento', 'email' => 'correo', 'apoderado_nombre' => 'nombre de la madre, padre o apoderado', 'apoderado_email' => 'correo del apoderado', 'descripcion' => 'descripción', 'monto_centimos' => 'monto', 'detalle' => 'detalle', 'pedido' => 'pedido']);
        unset($datos['acepta']);
        $datos = array_map(fn (mixed $v) => is_string($v) ? trim($v) : $v, $datos) + ['telefono' => null, 'monto_centimos' => null];
        $datos['menor'] = $menor;
        foreach (['nombre', 'domicilio', 'telefono', 'email'] as $campo) {
            $datos["apoderado_{$campo}"] = $menor ? ($datos["apoderado_{$campo}"] ?? null) : null;
        }

        // Un robot recibe la misma respuesta, sin número y sin que se guarde nada.
        if (($request->validate(['sitio_web' => ['nullable', 'string']])['sitio_web'] ?? null) !== null) {
            return new JsonResponse(['data' => (object) [], 'meta' => (object) []], 201);
        }

        return new JsonResponse(['data' => $registrar->ejecutar($datos, $request->ip()), 'meta' => (object) []], 201);
    }

    private function documento(string $tipo): Closure
    {
        return function (string $campo, mixed $valor, Closure $falla) use ($tipo): void {
            $error = match (true) {
                ! is_string($valor) => 'Escriba el número de documento.',
                $tipo === 'DNI' => preg_match('/^\d{8}$/', $valor) ? null : 'El DNI tiene 8 dígitos.',
                $tipo === 'RUC' => Ruc::esValido($valor) ? null : 'Ese RUC no es válido. Revise sus 11 dígitos.',
                default => preg_match('/^[A-Z0-9-]{5,15}$/', $valor) ? null : 'Escriba entre 5 y 15 letras o números.',
            };
            if ($error !== null) {
                $falla($error);
            }
        };
    }
}
