<?php

namespace App\Modulos\Guias\Interfaz;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Guias\Aplicacion\ArmadoDeGuia;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\RespuestaDePrueba;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class GuiaController
{
    public function __construct(private readonly EmisionDeGuias $emision, private readonly EmisorDeGuias $emisor) {}

    /** Lo que se emitiría, o lo que ya se emitió, con lo que falta y las anteriores. */
    public function ver(Request $request, string $id, ArmadoDeGuia $armado): JsonResponse
    {
        $v = Viaje::query()->visiblePara($request->user())->findOrFail($id);
        $guias = Guia::with(['autor', 'quienAnulo'])->where('viaje_id', $v->id)->orderByDesc('fecha_emision')->orderByDesc('id')->get();
        $vigente = $guias->first(fn (Guia $g) => $g->estado->vigente());
        $impide = $this->emision->impedimento($v, $vigente);
        $armada = $vigente === null && ! $v->esDeTercero() && $v->estado === EstadoDeViaje::Programado ? $armado->de($v) : null;

        return $this->datos([
            'orden' => $v->numero, 'impedimento' => $impide, 'de_prueba' => $this->emisor->esDePrueba(),
            'contenido' => $vigente?->contenido ?? $armada['contenido'] ?? $guias->first()?->contenido,
            'faltan' => $armada['faltan'] ?? [], 'avisos' => $armada['avisos'] ?? [], 'huella' => $armada['huella'] ?? null,
            'se_anula' => $vigente !== null && $vigente->prueba && $v->estado === EstadoDeViaje::Programado,
            'guias' => $guias->map($this->guia(...))->all(),
        ]);
    }

    public function emitir(Request $request, string $id): JsonResponse
    {
        $clave = (string) $request->header('Idempotency-Key');
        if (! Str::isUuid($clave)) {
            throw new ErrorDeNegocio('FALTA_LA_CLAVE', 'No se pudo identificar la solicitud. Recargue la página y vuelva a intentar.', 422);
        }
        $d = $request->validate(['huella' => ['required', 'string', 'size:64'], 'respuesta_de_prueba' => ['nullable', Rule::enum(RespuestaDePrueba::class)]], ['*' => 'Recargue la página y vuelva a intentar.']);
        $guia = $this->emision->emitir($id, Str::lower($clave), $d['huella'], RespuestaDePrueba::tryFrom($d['respuesta_de_prueba'] ?? ''), $request);

        return $this->datos($this->guia($guia), 201);
    }

    public function anular(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escriba por qué se anula.'], ['motivo' => 'el motivo']);
        $this->emision->anular($id, $d['motivo'], $request);

        return $this->datos((object) []);
    }

    private function guia(Guia $g): array
    {
        return [
            'id' => $g->id, 'numero' => $g->nombre(), 'estado' => $g->estado->value, 'prueba' => $g->prueba, 'emitida' => $g->fecha_emision->toIso8601String(), 'autor' => $g->autor->nombre,
            'intentos' => $g->intentos, 'ultimo_intento' => $g->ultimo_intento_en?->toIso8601String(), 'respondida' => $g->respondida_en?->toIso8601String(),
            'rechazo' => $g->estado === EstadoDeGuia::Rechazada ? ['codigo' => $g->codigo_respuesta_sunat, 'mensaje' => $g->mensaje_sunat] : null,
            'anulacion' => $g->estado === EstadoDeGuia::Anulada ? ['motivo' => $g->motivo_anulacion, 'fecha' => $g->anulada_en->toIso8601String(), 'autor' => $g->quienAnulo->nombre] : null,
        ];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
