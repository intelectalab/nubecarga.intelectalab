<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\RespuestaDePrueba;
use App\Modulos\Guias\Infraestructura\EnviarGuia;
use App\Modulos\Guias\Infraestructura\GuardarArchivosDeGuia;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Emitir, enviar y anular guías (doc 12). Todo intento queda en Auditoría. */
final class EmisionDeGuias
{
    private const SIN_CONEXION = 'La emisión todavía no está conectada. Emita la guía en su sistema actual y escriba su número al registrar la salida.';

    public function __construct(private readonly ArmadoDeGuia $armado, private readonly EmisorDeGuias $emisor, private readonly Auditoria $auditoria) {}

    /** Por qué no se puede emitir ahora, o null. */
    public function impedimento(Viaje $v, ?Guia $vigente): ?string
    {
        return match (true) {
            $v->esDeTercero() => 'Este viaje lo hace un transportista contratado. Escriba el número de su guía al registrar la salida.',
            $v->estado === EstadoDeViaje::Borrador => 'La orden todavía es un borrador. Prográmela antes de emitir su guía.',
            $vigente !== null => $vigente->estado === EstadoDeGuia::Aceptada ? "La {$v->nombre()} ya tiene su guía {$vigente->nombre()}." : "La {$v->nombre()} ya tiene una guía en espera de respuesta.",
            $v->estado !== EstadoDeViaje::Programado => "La {$v->nombre()} está en «{$v->estado->nombre()}». La guía se emite antes de iniciar el traslado.",
            ! $this->emisor->disponible() => self::SIN_CONEXION,
            default => null,
        };
    }

    /**
     * @param  string  $clave  la misma clave devuelve la misma guía, sin emitir otra
     * @param  string  $huellaVista  de lo que la persona revisó: si la orden cambió, no se emite
     */
    public function emitir(string $viajeId, string $clave, string $huellaVista, ?RespuestaDePrueba $prueba, Request $request): Guia
    {
        $actor = $request->user();
        [$guia, $nueva] = DB::transaction(function () use ($viajeId, $clave, $huellaVista, $prueba, $actor, $request): array {
            $v = Viaje::query()->visiblePara($actor)->lockForUpdate()->findOrFail($viajeId);
            if ($repetida = Guia::where('clave', $clave)->first()) {
                return $repetida->viaje_id === $v->id ? [$repetida, false] : throw new ErrorDeNegocio('CLAVE_REPETIDA', 'Esa solicitud ya se usó para otra orden. Recargue la página y vuelva a intentar.', 409);
            }
            if ($impide = $this->impedimento($v, Guia::vigenteDe($v->id))) {
                throw new ErrorDeNegocio('NO_SE_PUEDE_EMITIR', $impide, 409);
            }
            $armada = $this->armado->de($v);
            if ($armada['faltan'] !== []) {
                throw new ErrorDeNegocio('FALTAN_DATOS', implode(' ', $armada['faltan']), 422);
            }
            if (! hash_equals($armada['huella'], $huellaVista)) {
                throw new ErrorDeNegocio('LA_ORDEN_CAMBIO', 'La orden cambió mientras la revisaba. Revise otra vez los datos antes de emitir.', 409);
            }
            $guia = new Guia;
            $guia->forceFill([
                'viaje_id' => $v->id, 'tipo' => 'TRANSPORTISTA', 'prueba' => $this->emisor->esDePrueba(), 'respuesta_de_prueba' => $this->emisor->esDePrueba() ? $prueba ?? RespuestaDePrueba::Acepta : null,
                'clave' => $clave, 'contenido' => $armada['contenido'], 'fecha_inicio_traslado' => $v->fecha_programada, 'fecha_emision' => now(), 'emitida_por' => $actor->id,
            ])->save();
            $this->auditoria->registrar('EMITIO_GUIA', 'guia_remision', $guia->id, $actor->id, despues: ['nombre' => $v->nombre()] + ($guia->prueba ? ['prueba' => true] : []), request: $request);

            return [$guia, true];
        });
        if ($nueva) {
            // La tarea en cola va primero: si este proceso se corta, la guía se envía igual.
            EnviarGuia::dispatch($guia->tenant_id, $guia->id)->delay(EnviarGuia::ESPERAS[0]);
            $this->intentar($guia->id);
        }

        return $guia->refresh();
    }

    /** Sin esperar al siguiente intento automático, que sigue programado. */
    public function reintentar(string $guiaId, Request $request): Guia
    {
        $guia = Guia::findOrFail($guiaId);
        $v = Viaje::query()->visiblePara($request->user())->findOrFail($guia->viaje_id);
        if ($guia->estado !== EstadoDeGuia::Pendiente) {
            throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La guía de la {$v->nombre()} ya tiene respuesta: está en «{$guia->estado->nombre()}».", 409);
        }
        if ($guia->prueba !== $this->emisor->esDePrueba()) {
            throw new ErrorDeNegocio('OTRO_EMISOR', $guia->prueba ? 'Es una guía de prueba y la emisión de prueba está apagada. Anúlela y emita otra.' : self::SIN_CONEXION, 409);
        }
        $this->auditoria->registrar('REINTENTO_GUIA', 'guia_remision', $guia->id, $request->user()->id, despues: ['nombre' => $v->nombre()], request: $request);
        $this->intentar($guia->id);

        return $guia->refresh();
    }

    /** Un intento de envío, o de saber qué resolvió SUNAT. Devuelve si hay que volver a intentar. */
    public function intentar(string $guiaId): bool
    {
        return DB::transaction(function () use ($guiaId): bool {
            $guia = Guia::lockForUpdate()->findOrFail($guiaId);
            // Una guía de prueba que quedó en espera nunca se envía al emisor de verdad.
            if ($guia->estado !== EstadoDeGuia::Pendiente || $guia->prueba !== $this->emisor->esDePrueba()) {
                return false;
            }
            $guia->forceFill(['intentos' => $guia->intentos + 1, 'ultimo_intento_en' => now()]);
            $orden = Viaje::findOrFail($guia->viaje_id)->nombre();
            try {
                $r = $guia->emisor_id === null ? $this->emisor->emitir($guia) : $this->emisor->consultar($guia);
            } catch (EmisorNoResponde) {
                $guia->save();
                $this->auditoria->registrar('GUIA_SIN_RESPUESTA', 'guia_remision', $guia->id, null, despues: ['nombre' => $orden, 'intento' => $guia->intentos]);

                return true;
            }
            $guia->forceFill(['emisor_id' => $r->emisorId, 'serie' => $r->serie, 'numero' => $r->numero]);
            if ($r->estado === EstadoDeGuia::Pendiente) {
                $guia->save();

                return true;
            }
            $guia->forceFill(['estado' => $r->estado, 'respondida_en' => now(), 'codigo_respuesta_sunat' => $r->codigo, 'mensaje_sunat' => mb_substr((string) $r->mensaje, 0, 1000)])->save();
            $aceptada = $r->estado === EstadoDeGuia::Aceptada;
            if ($aceptada) {
                GuardarArchivosDeGuia::dispatch($guia->tenant_id, $guia->id)->afterCommit();
            }
            $this->auditoria->registrar($aceptada ? 'GUIA_ACEPTADA' : 'GUIA_RECHAZADA', 'guia_remision', $guia->id, null,
                despues: ['nombre' => $orden, 'guia' => $guia->nombre()] + ($aceptada ? [] : ['respuesta' => "{$r->codigo}: ".rtrim((string) $r->mensaje, '. ')]));

            return false;
        });
    }

    /** Por ahora, solo las de prueba: para anular una de verdad hay que avisarle a SUNAT, y eso va con la conexión. */
    public function anular(string $guiaId, string $motivo, Request $request): void
    {
        DB::transaction(function () use ($guiaId, $motivo, $request): void {
            $actor = $request->user();
            $viajeId = Guia::findOrFail($guiaId)->viaje_id;
            // Primero el viaje, como al emitir y al salir: así dos personas no se bloquean entre sí.
            $v = Viaje::query()->visiblePara($actor)->lockForUpdate()->findOrFail($viajeId);
            $guia = Guia::lockForUpdate()->findOrFail($guiaId);
            if (! $guia->prueba) {
                throw new ErrorDeNegocio('AUN_NO_SE_ANULA', 'Anular una guía emitida ante SUNAT todavía no está disponible en NubeCarga.', 409);
            }
            if (! $guia->estado->vigente()) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La guía está en «{$guia->estado->nombre()}» y no se anula.", 409);
            }
            if ($v->estado !== EstadoDeViaje::Programado) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} ya salió: su guía no se anula.", 409);
            }
            $guia->forceFill(['estado' => EstadoDeGuia::Anulada, 'motivo_anulacion' => $motivo, 'anulada_por' => $actor->id, 'anulada_en' => now()])->save();
            $this->auditoria->registrar('ANULO_GUIA', 'guia_remision', $guia->id, $actor->id, despues: ['nombre' => $v->nombre(), 'guia' => $guia->nombre() ?? 'sin número', 'motivo' => $motivo], request: $request);
        });
    }

    /** Con una guía en espera o aceptada, la orden no puede decir otra cosa. */
    public static function exigirSinGuia(Viaje $v, string $que): void
    {
        if ($v->numero !== null && ($guia = Guia::vigenteDe($v->id))) {
            throw new ErrorDeNegocio('TIENE_GUIA', "La {$v->nombre()} tiene ".($guia->estado === EstadoDeGuia::Aceptada ? "la guía {$guia->nombre()}" : 'una guía en espera de respuesta')." y no se puede {$que}. Anule primero la guía.", 409);
        }
    }
}
