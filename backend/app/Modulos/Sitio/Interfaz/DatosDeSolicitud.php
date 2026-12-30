<?php

namespace App\Modulos\Sitio\Interfaz;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Sitio\Dominio\Flota;
use App\Modulos\Sitio\Dominio\PlanDeInteres;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Los datos de quien pide una demostración, lleguen de la página o los registre el equipo. */
final class DatosDeSolicitud
{
    private const CAMPOS = ['nombre', 'empresa', 'ruc', 'telefono', 'email', 'flota', 'plan_interes', 'mensaje'];

    private const NOMBRES = ['nombre' => 'nombre y apellido', 'empresa' => 'empresa', 'telefono' => 'WhatsApp', 'email' => 'correo', 'flota' => 'unidades en flota', 'plan_interes' => 'plan de interés', 'mensaje' => 'qué necesita resolver'];

    /** @return array<string, string|null> */
    public static function recibir(Request $request, string $siNoAcepta): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'empresa' => ['required', 'string', 'max:200'],
            'ruc' => ['nullable', 'string', function (string $campo, mixed $valor, Closure $falla): void {
                if (! Ruc::esValido($valor)) {
                    $falla('Ese RUC no es válido. Revise sus 11 dígitos o deje el campo vacío.');
                }
            }],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s()-]{6,}$/'],
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'flota' => ['required', Rule::enum(Flota::class)],
            'plan_interes' => ['required', Rule::enum(PlanDeInteres::class)],
            'mensaje' => ['nullable', 'string', 'max:1000'],
            'acepta' => ['accepted'],
        ], ['acepta.accepted' => $siNoAcepta], self::NOMBRES);

        $limpios = [];
        foreach (self::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? null;
            $limpios[$campo] = $valor === null ? null : ($campo === 'mensaje' ? trim($valor) : preg_replace('/\s+/u', ' ', trim($valor)));
        }

        return $limpios;
    }
}
