<?php

namespace App\Modulos\Viajes\Infraestructura;

use App\Modulos\Auditoria\Aplicacion\Relato;
use App\Modulos\Auditoria\Infraestructura\Evento;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Dominio\DocumentoRelacionado;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Dominio\RequisitosDelConductor;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Evidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\Hito;
use App\Modulos\Viajes\Infraestructura\Modelos\Incidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\Tramo;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Support\Facades\DB;

/** Todo lo que muestra la ficha sobre un viaje que ya se programó. Recibe un viaje que la persona puede ver. */
final class LecturaDeSeguimiento
{
    public function __construct(private readonly Relato $relato, private readonly ListaDeConductores $conductores) {}

    /** @param bool $veCosto si puede saber cuánto se le paga a un tercero */
    public function de(Viaje $v, bool $ocupa, bool $veCosto): array
    {
        $hitos = Hito::with('autor')->where('viaje_id', $v->id)->get()->keyBy(fn (Hito $h) => $h->tipo->value);
        $tramos = Tramo::where('viaje_id', $v->id)->get()->keyBy('orden');
        $incidencias = Incidencia::with(['autor', 'conductor', 'evidencias'])->where('viaje_id', $v->id)->orderByDesc('fecha_hora')->orderByDesc('numero')->get();
        $asignaciones = AsignacionDeViaje::where('viaje_id', $v->id)->orderBy('desde')->get();
        $lectura = fn (TipoDeHito $t) => match ($t) {
            TipoDeHito::Salida => $tramos->get(1)?->odometro_inicial, TipoDeHito::Descargado => $tramos->get(1)?->odometro_final, TipoDeHito::Regreso => $tramos->get(2)?->odometro_final, default => null,
        };

        $emitida = Guia::where('viaje_id', $v->id)->where('tipo', '<>', 'POR_EVENTO')->where('estado', '<>', 'ANULADA')->orderByDesc('fecha_emision')->orderByDesc('id')->first();

        return [
            'eventos_de_guia' => Guia::where('viaje_id', $v->id)->where('tipo', 'POR_EVENTO')->count(), 'sustento' => ['documentos' => array_map(fn (array $d) => $d + ['nombre' => DocumentoRelacionado::from($d['tipo'])->nombre()], $v->documentos_relacionados ?? []), 'remitente_sin_guia' => (bool) $v->remitente_sin_guia],
            'pasos' => array_map(fn (TipoDeHito $t) => [
                'tipo' => $t->value, 'nombre' => $t->nombre(), 'lleva_odometro' => $t->llevaOdometro() && ! $v->esDeTercero(),
                'hecho' => ($h = $hitos->get($t->value)) === null ? null : [
                    'fecha' => $h->fecha_hora->toIso8601String(), 'ubicacion' => $h->ubicacion, 'observacion' => $h->observacion, 'odometro' => $lectura($t), 'autor' => $h->autor->nombre,
                ],
            ], TipoDeHito::delViaje($v->vuelve_vacio)),
            'guia' => ['numero' => $v->guia_numero, 'excepcion' => $v->guia_excepcion, 'emitida' => $emitida === null ? null : ['numero' => $emitida->nombre(), 'estado' => $emitida->estado->value, 'prueba' => $emitida->prueba, 'vigente' => $emitida->estado->vigente()]],
            'kilometros' => $tramos->sortKeys()->filter(fn (Tramo $t) => $t->odometro_inicial !== null && $t->odometro_final !== null)->map(fn (Tramo $t) => [
                'vacio' => $t->estado_carga === 'VACIO', 'km' => $t->odometro_final - $t->odometro_inicial, 'confiable' => $t->incluir_en_indicadores,
            ])->values()->all(),
            'conductores' => $asignaciones->count() < 2 ? [] : $asignaciones->map(fn (AsignacionDeViaje $a) => ['nombre' => $this->conductores->buscar($a->conductor_id)->nombreCompleto(), 'desde' => $a->desde->toIso8601String()])->all(),
            'incidencias' => $incidencias->map($this->incidencia(...))->all(),
            'avisos' => $this->avisos($v, $tramos->get(1), $ocupa, $emitida),
            'anulacion' => $v->estado !== EstadoDeViaje::Anulado ? null : ['motivo' => $v->motivo_anulacion, 'fecha' => $v->anulado_en->toIso8601String(), 'autor' => DB::table('usuario')->where('id', $v->anulado_por)->value('nombre')],
            'historial' => $this->historial($v, $veCosto),
            'puede' => [
                'anotar_documentos' => ! $v->esDeTercero() && ! $emitida?->estado->vigente() && ($v->estado === EstadoDeViaje::Programado || EmisionDeGuias::emiteOtraEnCamino($v)),
                'salir' => $v->estado === EstadoDeViaje::Programado, 'anular' => $v->estado === EstadoDeViaje::Programado, 'registrar_pasos' => $v->estado->vaEnCamino() || $v->estado === EstadoDeViaje::Descargado,
                'cambiar_conductor' => $v->estado->vaEnCamino() && ! $v->esDeTercero(), 'cambiar_termino' => $ocupa, 'registrar_incidencia' => $v->estado->vaEnCamino() || $v->estado === EstadoDeViaje::Descargado,
                'anotar_tercero' => $v->esDeTercero() && ! in_array($v->estado, [EstadoDeViaje::Cerrado, EstadoDeViaje::Anulado], true),
            ],
        ];
    }

    private function incidencia(Incidencia $i): array
    {
        return [
            'id' => $i->id, 'numero' => $i->nombre(), 'tipo' => $i->tipo->value, 'nombre' => $i->tipo->nombre(), 'estado' => $i->estado, 'fecha' => $i->fecha_hora->toIso8601String(), 'ubicacion' => $i->ubicacion, 'descripcion' => $i->descripcion,
            'detenida' => $i->sigueDetenida(), 'retomo' => $i->retomo_en?->toIso8601String(), 'minutos_detenido' => $i->retomo_en === null ? null : (int) $i->fecha_hora->diffInMinutes($i->retomo_en),
            'costo' => $i->costo_centimos, 'responsable' => $i->responsable?->nombre(), 'motivo_anulacion' => $i->motivo_anulacion, 'exige_foto' => $i->tipo->exigeFoto(), 'conductor' => $i->conductor?->nombreCompleto(), 'autor' => $i->autor->nombre,
            'evidencias' => $i->evidencias->map(fn (Evidencia $e) => ['id' => $e->id, 'tipo' => $e->tipo, 'nombre' => Evidencia::TIPOS[$e->tipo], 'archivo' => $e->nombre_archivo])->all(),
        ];
    }

    /** @return list<string> */
    private function avisos(Viaje $v, ?Tramo $ida, bool $ocupa, ?Guia $emitida): array
    {
        $avisos = [];
        if ($ocupa) {
            if ($v->fecha_fin_estimada < now()) {
                $avisos[] = 'Debía terminar el '.Disponibilidad::hora($v->fecha_fin_estimada).' y sigue sin terminar. Registre lo que falta o cambie la hora estimada.';
            }
        }
        if ($v->esDeTercero() && $v->estado === EstadoDeViaje::Descargado && $v->comprobante_tercero === null) {
            $avisos[] = 'El viaje ya descargó y falta anotar el comprobante del transportista.';
        }
        if ($ocupa && ! $v->esDeTercero()) {
            $c = $this->conductores->buscar($v->conductor_id);
            $dia = fn ($m) => $m->setTimezone('America/Lima')->toDateString();
            foreach (RequisitosDelConductor::problemas($c->licencia_vence, $c->sctr_vence, $dia(now()), max($dia(now()), $dia($v->fecha_fin_estimada))) as $problema) {
                $avisos[] = "{$c->nombreCompleto()}: ".lcfirst($problema).'.';
            }
        }
        foreach (Guia::where('viaje_id', $v->id)->where('tipo', 'POR_EVENTO')->where('estado', EstadoDeGuia::Borrador)->orderBy('fecha_inicio_traslado')->get() as $g) {
            $avisos[] = 'Falta la guía de remisión por evento ('.mb_strtolower($g->evento->nombre()).'). Se emite en SUNAT antes de seguir el traslado y aquí se anota su número.';
        }
        $baja = Guia::where('viaje_id', $v->id)->where('causa_anulacion', 'CAMBIO_DESTINATARIO')->orderByDesc('anulada_en')->first();
        if ($baja !== null) {
            if ($emitida?->estado !== EstadoDeGuia::Aceptada) {
                $avisos[] = "La guía {$baja->nombre()} se dio de baja porque cambió quién recibe. ".($emitida?->estado === EstadoDeGuia::Pendiente ? 'La nueva sigue en espera: todavía no ampara el traslado.' : 'Emita otra: sin ella la carga no puede seguir.');
            }
        } elseif ($v->guia_excepcion !== null) {
            $avisos[] = match ($emitida?->estado) {
                EstadoDeGuia::Aceptada => "Salió antes de que SUNAT aceptara la guía {$emitida->nombre()}; ya está aceptada. Motivo: {$v->guia_excepcion}",
                EstadoDeGuia::Pendiente => "Salió con la guía en espera: SUNAT todavía no la acepta y no ampara el traslado. Motivo: {$v->guia_excepcion}",
                EstadoDeGuia::Rechazada => "Salió con la guía en espera y después fue rechazada: el traslado no tiene guía. Motivo: {$v->guia_excepcion}",
                default => "Salió sin guía de remisión. Motivo: {$v->guia_excepcion}",
            };
        } elseif ($v->estado === EstadoDeViaje::Programado && $emitida?->estado === EstadoDeGuia::Rechazada) {
            $avisos[] = "La guía {$emitida->nombre()} fue rechazada. Revise el motivo, corrija la orden y emita otra.";
        }
        if ($ida?->motivo_exclusion === 'KM_FUERA_DE_RANGO') {
            $avisos[] = 'El odómetro marca '.number_format($ida->odometro_final - $ida->odometro_inicial).' km y la ruta tiene '.number_format($v->km).' km. Revise las lecturas: con esa diferencia el viaje no entra en los indicadores.';
        }
        $anterior = $this->odometroAnterior($v);
        if ($ida?->odometro_inicial !== null && $anterior !== null && $anterior !== $ida->odometro_inicial) {
            $avisos[] = 'La unidad terminó su viaje anterior con '.number_format($anterior).' km y este empezó con '.number_format($ida->odometro_inicial).' km.';
        }

        return $avisos;
    }

    /** La última lectura de la misma unidad antes de esta salida. */
    private function odometroAnterior(Viaje $v): ?int
    {
        $salida = fn (string $viaje) => Hito::select('fecha_hora')->whereColumn('viaje_hito.viaje_id', $viaje)->where('tipo', TipoDeHito::Salida);
        $esta = Hito::where('viaje_id', $v->id)->where('tipo', TipoDeHito::Salida)->value('fecha_hora');

        return $esta === null || $v->esDeTercero() ? null : Tramo::join('viaje', 'viaje.id', '=', 'viaje_tramo.viaje_id')->where('viaje.vehiculo_id', $v->vehiculo_id)->where('viaje.id', '<>', $v->id)
            ->whereNotNull('viaje_tramo.odometro_final')->where($salida('viaje.id'), '<', $esta)
            ->orderByDesc($salida('viaje.id'))->orderByDesc('viaje_tramo.orden')->value('viaje_tramo.odometro_final');
    }

    /** Lo último primero. Quién abrió un archivo queda solo en Auditoría. */
    private function historial(Viaje $v, bool $veCosto): array
    {
        return Evento::with('usuario')->where(fn ($c) => $c->where(fn ($c) => $c->where('entidad', 'viaje')->where('entidad_id', $v->id))
            ->orWhere(fn ($c) => $c->where('entidad', 'guia_remision')->whereIn('entidad_id', Guia::where('viaje_id', $v->id)->select('id'))))
            ->whereNotIn('accion', ['ABRIO_EVIDENCIA', 'GUIA_SIN_RESPUESTA', 'DESCARGO_GUIA'])->orderByDesc('fecha_hora')->orderByDesc('id')->limit(100)->get()
            ->map(function (Evento $e) use ($veCosto): array {
                // En la ficha ya se sabe de qué orden se habla.
                foreach (['valores_antes', 'valores_despues'] as $lado) {
                    $e->{$lado} = $e->{$lado} === null ? null : array_diff_key($e->{$lado}, ['nombre' => 0] + ($veCosto ? [] : ['costo_tercero' => 0]));
                }
                $r = $this->relato->contar($e);

                return ['id' => $r['id'], 'fecha' => $r['fecha'], 'usuario' => $r['usuario'], 'accion' => $r['accion'], 'antes' => $r['antes'], 'despues' => $r['despues']];
            })->all();
    }
}
