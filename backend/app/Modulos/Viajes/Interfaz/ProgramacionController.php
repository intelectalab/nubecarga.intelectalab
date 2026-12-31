<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Modulos\Viajes\Aplicacion\GestionDeViajes;
use App\Modulos\Viajes\Aplicacion\RevisionDeViaje;
use App\Modulos\Viajes\Infraestructura\TableroSemanal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** El tablero de la semana y mover en él las órdenes que todavía no salen. */
final class ProgramacionController
{
    public function __construct(private readonly GestionDeViajes $gestion) {}

    public function semana(Request $request, TableroSemanal $tablero): JsonResponse
    {
        $d = $request->validate(['semana' => ['nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:+2 years']], ['semana.*' => 'Elija una semana de los próximos dos años.']);
        $dia = isset($d['semana']) ? CarbonImmutable::createFromFormat('!Y-m-d', $d['semana'], 'America/Lima') : CarbonImmutable::now('America/Lima');

        return $this->datos($tablero->de($request->user(), $dia->startOfWeek(CarbonImmutable::MONDAY)));
    }

    /** Qué pasaría al moverla, sin guardar nada. */
    public function revisar(Request $request, string $id): JsonResponse
    {
        [$v, $r] = $this->gestion->revisarCambio($request->user(), $id, $this->recibir($request));

        return $this->datos([
            'fin' => $r['fin']->toIso8601String(), 'configuracion' => $r['configuracion'], 'impedimentos' => $r['impedimentos'], 'avisos' => $r['avisos'], 'no_disponibles' => array_map(fn (array $x) => (object) $x, $r['no_disponibles']),
            'subtotal' => $r['precio']['subtotal'], 'subtotal_actual' => $v->subtotal_centimos, 'falta' => $r['precio']['falta'],
        ]);
    }

    public function mover(Request $request, string $id): JsonResponse
    {
        $visto = $request->validate(['subtotal_centimos' => ['nullable', 'integer']])['subtotal_centimos'] ?? null;
        $this->gestion->mover($id, $this->recibir($request), $visto === null ? null : (int) $visto, $request);

        return $this->datos((object) []);
    }

    private function recibir(Request $request): array
    {
        $d = $request->validate([
            'salida' => ['required', SeguimientoController::FECHA, 'before:+2 years'], 'vehiculo_id' => ['required', 'uuid'], 'remolque_id' => ['nullable', 'uuid'], 'conductor_id' => ['required', 'uuid'],
        ], ['salida.*' => 'Elija el día y la hora de salida, dentro de los próximos dos años.', 'vehiculo_id.*' => 'Elija la unidad.', 'remolque_id.*' => 'Elija la carreta de la lista.', 'conductor_id.*' => 'Elija el conductor.']);

        return ['fecha_programada' => RevisionDeViaje::momento($d['salida']), 'vehiculo_id' => $d['vehiculo_id'], 'remolque_id' => $d['remolque_id'] ?? null, 'conductor_id' => $d['conductor_id']];
    }

    private function datos(array|object $datos): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []]);
    }
}
