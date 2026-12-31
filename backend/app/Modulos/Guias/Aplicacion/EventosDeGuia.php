<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\TipoDeEvento;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ubigeo;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Infraestructura\Modelos\Hito;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** La guía por evento solo se emite en SUNAT con Clave SOL. Aquí se preparan sus datos, se avisa y se anota su número. */
final class EventosDeGuia
{
    public function __construct(private readonly ListaDeConductores $conductores, private readonly Auditoria $auditoria) {}

    /** La guía que ampara el viaje, o null. */
    public static function guiaDe(Viaje $v): ?string
    {
        $vigente = Guia::vigenteDe($v->id);

        return $vigente?->estado === EstadoDeGuia::Aceptada ? $vigente->nombre() : $v->guia_numero;
    }

    /** Dentro de la misma transacción que cambia al conductor. Sin guía no hay nada que complementar. */
    public function porCambioDeConductor(Viaje $v, string $conductorId, CarbonImmutable $cuando, ?string $lugar, Request $request): void
    {
        if (self::guiaDe($v) === null) {
            return;
        }
        $c = $this->conductores->buscar($conductorId);
        $this->preparar($v, TipoDeEvento::CambioDeConductor, $cuando, $lugar, ['conductor' => ['nombre' => $c->nombreCompleto(), 'tipo_documento' => $c->tipo_documento, 'numero_documento' => $c->numero_documento, 'licencia' => $c->licencia_numero]], $request);
    }

    /** @param array{lugar: string, vehiculo_id: ?string, remolque_id: ?string, ubigeo: ?string, direccion: ?string} $datos ya validados */
    public function registrarCambio(string $viajeId, TipoDeEvento $evento, CarbonImmutable $cuando, array $datos, Request $request): Guia
    {
        return DB::transaction(function () use ($viajeId, $evento, $cuando, $datos, $request): Guia {
            $v = Viaje::query()->visiblePara($request->user())->lockForUpdate()->findOrFail($viajeId);
            if (! $v->estado->vaEnCamino() || $v->esDeTercero()) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $v->esDeTercero() ? 'La guía la emite el transportista contratado.' : "La {$v->nombre()} está en «{$v->estado->nombre()}». La guía por evento es para lo que pasa en camino.", 409);
            }
            if (self::guiaDe($v) === null) {
                throw new ErrorDeNegocio('SIN_GUIA', "La {$v->nombre()} no tiene una guía aceptada que complementar.", 409);
            }
            if ($cuando > now()->addMinute()) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'La fecha no puede ser después de este momento.', 422, 'fecha');
            }
            if ($cuando < Hito::where('viaje_id', $v->id)->where('tipo', TipoDeHito::Salida)->firstOrFail()->fecha_hora->startOfMinute()) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'Debe ser después de que el viaje salió.', 422, 'fecha');
            }
            if (Guia::where('viaje_id', $v->id)->where('evento', $evento)->where('estado', EstadoDeGuia::Borrador)->where('fecha_inicio_traslado', $cuando)->exists()) {
                throw new ErrorDeNegocio('YA_REGISTRADO', 'Ese cambio ya está registrado y espera el número de su guía.', 409);
            }

            return $this->preparar($v, $evento, $cuando, $datos['lugar'], $evento === TipoDeEvento::CambioDeUnidad ? ['vehiculo' => $this->unidad($v, $datos)] : ['llegada' => [
                'direccion' => $datos['direccion'], 'ubigeo' => $datos['ubigeo'], 'distrito' => Ubigeo::findOrFail($datos['ubigeo'])->completo(),
            ]], $request);
        });
    }

    /** Anota el número que dio SUNAT, o corrige uno mal escrito. */
    public function anotarNumero(string $guiaId, string $serie, int $numero, CarbonImmutable $emitida, Request $request): void
    {
        $this->conEvento($guiaId, $request, function (Guia $g, Viaje $v) use ($serie, $numero, $emitida, $request): void {
            $corrige = $g->estado === EstadoDeGuia::Aceptada;
            if ($g->estado !== EstadoDeGuia::Borrador && ! $corrige) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', 'Ese cambio se marcó como que no corresponde y ya no lleva número.', 409);
            }
            if ($emitida > now()->addMinute()) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'La fecha no puede ser después de este momento.', 422, 'fecha');
            }
            if ($emitida < $g->fecha_inicio_traslado->startOfMinute()) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'La guía por evento se emite después de lo que pasó.', 422, 'fecha');
            }
            if (Guia::where('tipo', 'POR_EVENTO')->where('serie', $serie)->where('numero', $numero)->whereKeyNot($g->id)->exists()) {
                throw new ErrorDeNegocio('NUMERO_REPETIDO', "La guía {$serie}-{$numero} ya está anotada en otro cambio.", 422, 'numero');
            }
            $antes = $corrige ? ['nombre' => $v->nombre(), 'guia' => $g->nombre()] : null;
            $g->forceFill(['estado' => EstadoDeGuia::Aceptada, 'serie' => $serie, 'numero' => $numero, 'fecha_emision' => $emitida, 'respondida_en' => now(), 'emitida_por' => $request->user()->id])->save();
            $this->auditoria->registrar($corrige ? 'MODIFICO' : 'ANOTO_GUIA_EVENTO', 'guia_remision', $g->id, $request->user()->id, $antes, ['nombre' => $v->nombre(), 'guia' => $g->nombre()] + ($corrige ? [] : ['evento' => $g->evento->nombre()]), $request);
        });
    }

    /** Por ejemplo, si la causa fue del propio transportista: SUNAT solo la prevé para lo que no se le puede atribuir. */
    public function noCorresponde(string $guiaId, string $motivo, Request $request): void
    {
        $this->conEvento($guiaId, $request, function (Guia $g, Viaje $v) use ($motivo, $request): void {
            if ($g->estado !== EstadoDeGuia::Borrador) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $g->estado === EstadoDeGuia::Aceptada ? "La guía {$g->nombre()} ya se emitió, y SUNAT no permite dar de baja una guía por evento." : 'Ese cambio ya se marcó como que no corresponde.', 409);
            }
            $g->forceFill(['estado' => EstadoDeGuia::Anulada, 'motivo_anulacion' => $motivo, 'anulada_por' => $request->user()->id, 'anulada_en' => now()])->save();
            $this->auditoria->registrar('DESCARTO_GUIA_EVENTO', 'guia_remision', $g->id, $request->user()->id, despues: ['nombre' => $v->nombre(), 'evento' => $g->evento->nombre(), 'motivo' => $motivo], request: $request);
        });
    }

    private function conEvento(string $guiaId, Request $request, callable $hacer): void
    {
        DB::transaction(function () use ($guiaId, $request, $hacer): void {
            $v = Viaje::query()->visiblePara($request->user())->lockForUpdate()->findOrFail(Guia::where('tipo', 'POR_EVENTO')->findOrFail($guiaId)->viaje_id);
            $hacer(Guia::lockForUpdate()->findOrFail($guiaId), $v);
        });
    }

    private function preparar(Viaje $v, TipoDeEvento $evento, CarbonImmutable $cuando, ?string $lugar, array $cambio, Request $request): Guia
    {
        $g = new Guia;
        $g->forceFill([
            'viaje_id' => $v->id, 'tipo' => 'POR_EVENTO', 'evento' => $evento, 'estado' => EstadoDeGuia::Borrador, 'prueba' => (bool) Guia::vigenteDe($v->id)?->prueba, 'clave' => (string) Str::uuid(),
            'contenido' => ['orden' => $v->numero, 'guia' => self::guiaDe($v), 'cuando' => $cuando->utc()->toIso8601String(), 'reinicio' => $lugar] + $cambio,
            'fecha_inicio_traslado' => $cuando, 'fecha_emision' => now(), 'emitida_por' => $request->user()->id,
        ])->save();
        $this->auditoria->registrar('PIDE_GUIA_EVENTO', 'guia_remision', $g->id, $request->user()->id, despues: ['nombre' => $v->nombre(), 'evento' => $evento->nombre(), 'guia' => self::guiaDe($v)], request: $request);

        return $g;
    }

    private function unidad(Viaje $v, array $datos): array
    {
        $vehiculo = Vehiculo::where('estado', 'ACTIVO')->find($datos['vehiculo_id']) ?? throw new ErrorDeNegocio('NO_EXISTE', 'Esa unidad ya no está disponible. Elija otra de la lista.', 422, 'vehiculo_id');
        $remolque = $datos['remolque_id'] === null ? null : (Remolque::where('estado', 'ACTIVO')->find($datos['remolque_id']) ?? throw new ErrorDeNegocio('NO_EXISTE', 'Esa carreta ya no está disponible. Elija otra de la lista.', 422, 'remolque_id'));
        if ($vehiculo->id === $v->vehiculo_id && $remolque?->id === $v->remolque_id) {
            throw new ErrorDeNegocio('MISMA_UNIDAD', 'Es la misma unidad que ya lleva la carga. Elija a cuál se pasó.', 422, 'vehiculo_id');
        }

        return ArmadoDeGuia::unidad($vehiculo, $remolque, $v->carga_propia);
    }
}
