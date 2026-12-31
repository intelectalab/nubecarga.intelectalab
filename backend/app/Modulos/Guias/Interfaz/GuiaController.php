<?php

namespace App\Modulos\Guias\Interfaz;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Guias\Aplicacion\ArmadoDeGuia;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Aplicacion\EventosDeGuia;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\RespuestaDePrueba;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use App\Modulos\Viajes\Aplicacion\RevisionDeViaje;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use App\Modulos\Viajes\Interfaz\PartesRecibidas;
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
        [$eventos, $guias] = Guia::with(['autor', 'quienAnulo'])->where('viaje_id', $v->id)->orderByDesc('fecha_emision')->orderByDesc('id')->get()->partition(fn (Guia $g) => $g->tipo === 'POR_EVENTO');
        $vigente = $guias->first(fn (Guia $g) => $g->estado->vigente());
        $impide = $this->emision->impedimento($v, $vigente);
        $armada = $vigente === null && ! $v->esDeTercero() && ($v->estado === EstadoDeViaje::Programado || EmisionDeGuias::emiteOtraEnCamino($v)) ? $armado->de($v) : null;

        return $this->datos([
            'orden' => $v->numero, 'impedimento' => $impide, 'de_prueba' => $this->emisor->esDePrueba(),
            'contenido' => $vigente?->contenido ?? $armada['contenido'] ?? $guias->first()?->contenido,
            'faltan' => $armada['faltan'] ?? [], 'avisos' => $armada['avisos'] ?? [], 'huella' => $armada['huella'] ?? null,
            'baja' => $vigente === null ? null : $this->emision->baja($v, $vigente),
            'destino' => $v->only(['destinatario', 'destinatario_tipo_documento', 'destinatario_numero_documento', 'destinatario_nombre', 'destino_ubigeo', 'destino_direccion']),
            'registro_mtc' => DatosDocumento::value('registro_mtc'),
            'guias' => $guias->values()->map($this->guia(...))->all(), 'eventos' => $eventos->values()->map($this->evento(...))->all(),
            'admite_eventos' => $v->estado->vaEnCamino() && ! $v->esDeTercero() && EventosDeGuia::guiaDe($v) !== null,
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
        $partes = array_filter(PartesRecibidas::reglas(), fn (string $campo) => str_starts_with($campo, 'destinatario'), ARRAY_FILTER_USE_KEY);
        $d = $request->validate([
            'motivo' => ['required', 'string', 'max:300'], 'fecha' => ['nullable', 'date_format:Y-m-d\TH:i'], ...$partes,
            'destino_ubigeo' => ['nullable', 'required_with:destinatario', 'string', 'size:6', Rule::exists('ubigeo', 'codigo')->whereNull('vigente_hasta')], 'destino_direccion' => ['nullable', 'required_with:destinatario', 'string', 'max:250'],
        ], ['motivo.required' => 'Escriba por qué se anula.', 'fecha.*' => 'Elija el día y la hora de la baja.', 'destino_ubigeo.*' => 'Elija el distrito donde se entrega.', 'destino_direccion.required_with' => 'Escriba la dirección donde se entrega.'],
            ['motivo' => 'el motivo', 'destino_direccion' => 'la dirección'] + PartesRecibidas::NOMBRES);
        $destino = isset($d['destinatario'])
            ? array_filter(PartesRecibidas::ordenar($d, ['unidad_medida' => null]), fn (string $campo) => str_starts_with($campo, 'destinatario'), ARRAY_FILTER_USE_KEY) + ['destino_ubigeo' => $d['destino_ubigeo'], 'destino_direccion' => trim($d['destino_direccion'])]
            : null;
        $this->emision->anular($id, $d['motivo'], RevisionDeViaje::momento($d['fecha'] ?? null), $destino, $request);

        return $this->datos((object) []);
    }

    private function guia(Guia $g): array
    {
        return [
            'id' => $g->id, 'numero' => $g->nombre(), 'estado' => $g->estado->value, 'prueba' => $g->prueba, 'emitida' => $g->fecha_emision->toIso8601String(), 'autor' => $g->autor->nombre,
            'intentos' => $g->intentos, 'ultimo_intento' => $g->ultimo_intento_en?->toIso8601String(), 'respondida' => $g->respondida_en?->toIso8601String(),
            'rechazo' => $g->estado === EstadoDeGuia::Rechazada ? ['codigo' => $g->codigo_respuesta_sunat, 'mensaje' => $g->mensaje_sunat] : null,
            'anulacion' => $g->estado === EstadoDeGuia::Anulada ? ['motivo' => $g->motivo_anulacion, 'fecha' => ($g->baja_en ?? $g->anulada_en)->toIso8601String(), 'autor' => $g->quienAnulo->nombre] : null,
        ];
    }

    private function evento(Guia $g): array
    {
        return [
            'id' => $g->id, 'evento' => $g->evento->value, 'nombre' => $g->evento->nombre(), 'estado' => $g->estado->value, 'numero' => $g->nombre(), 'prueba' => $g->prueba, 'contenido' => $g->contenido, 'autor' => $g->autor->nombre,
            'emitida' => $g->estado === EstadoDeGuia::Aceptada ? $g->fecha_emision->toIso8601String() : null, 'no_corresponde' => $g->estado === EstadoDeGuia::Anulada ? $g->motivo_anulacion : null,
        ];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
