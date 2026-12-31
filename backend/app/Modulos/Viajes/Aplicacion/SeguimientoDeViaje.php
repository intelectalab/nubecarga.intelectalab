<?php

namespace App\Modulos\Viajes\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Aplicacion\EventosDeGuia;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Dominio\Odometro;
use App\Modulos\Viajes\Dominio\Responsable;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Dominio\TipoDeIncidencia;
use App\Modulos\Viajes\Infraestructura\Disponibilidad;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Hito;
use App\Modulos\Viajes\Infraestructura\Modelos\Incidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use App\Modulos\Viajes\Infraestructura\Modelos\Tramo;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Lo que pasa con un viaje desde que sale: pasos, cambio de conductor, nueva hora de término y anulación (doc 07). */
final class SeguimientoDeViaje
{
    private const CHOCA = 'La unidad o el conductor ya tiene otro viaje en ese horario. Revise las órdenes de esas fechas y vuelva a intentar.';

    public function __construct(private readonly RevisionDeViaje $revision, private readonly Disponibilidad $disponibilidad, private readonly GestionDeIncidencias $incidencias, private readonly EventosDeGuia $eventos, private readonly Auditoria $auditoria) {}

    /**
     * Registra un paso o corrige el que ya estaba.
     *
     * @param  array{fecha: CarbonImmutable, ubicacion: ?string, observacion: ?string, odometro: ?int, guia_numero: ?string, guia_excepcion: ?string}  $datos  ya validados
     */
    public function registrar(string $id, TipoDeHito $tipo, array $datos, Request $request): void
    {
        $this->disponibilidad->sinCruces(function () use ($id, $tipo, $datos, $request): void {
            $actor = $request->user();
            $v = self::buscar($actor, $id);
            $hitos = Hito::where('viaje_id', $v->id)->get()->keyBy(fn (Hito $h) => $h->tipo->value);
            $anterior = $hitos->get($tipo->value);
            $this->exigirPaso($v, $tipo, $anterior === null);
            $this->exigirOrden($v, $tipo, $datos['fecha'], $hitos, $anterior === null);

            $antes = $anterior === null ? null : $this->foto($v, $anterior, $this->lectura($v, $tipo));
            if ($tipo === TipoDeHito::Salida) {
                $datos = $this->conSuGuia($v, $datos, $anterior === null);
                if (($datos['guia_numero'] === null) === ($datos['guia_excepcion'] === null)) {
                    throw new ErrorDeNegocio('FALTA_LA_GUIA', 'Escriba el número de la guía de remisión, o por qué sale sin ella.', 422, 'guia_numero');
                }
                if ($anterior === null) {
                    $this->exigirQuePuedaSalir($actor, $v, $datos['fecha']);
                }
                $v->forceFill(['guia_numero' => $datos['guia_numero'], 'guia_excepcion' => $datos['guia_excepcion']]);
            }
            if ($anterior === null && $tipo === TipoDeHito::Salida) {
                $v->forceFill(['estado' => EstadoDeViaje::EnRuta]);
            } elseif ($anterior === null && $tipo === TipoDeHito::Descargado) {
                $v->forceFill(['estado' => EstadoDeViaje::Descargado]);
            }
            $v->save();
            if ($v->esDeTercero()) {
                $datos['odometro'] = null; // Sus kilómetros no son de la flota propia.
            } else {
                $this->ajustarOcupacion($v, $tipo, $datos['fecha']);
            }
            if ($tipo->llevaOdometro() && ! $v->esDeTercero()) {
                $this->anotarOdometro($v, $tipo, $datos['odometro']);
            }
            $hito = $anterior ?? new Hito(['viaje_id' => $v->id, 'tipo' => $tipo]);
            $hito->fill(['fecha_hora' => $datos['fecha'], 'ubicacion' => $datos['ubicacion'], 'observacion' => $datos['observacion'], 'usuario_id' => $actor->id])->save();

            $foto = $this->foto($v, $hito, $datos['odometro']);
            if ($antes !== $foto) {
                $this->auditoria->registrar($antes === null ? 'REGISTRO_PASO' : 'MODIFICO', 'viaje', $v->id, $actor->id, $antes, $antes === null ? array_filter($foto, fn ($x) => $x !== null) : $foto, $request);
            }
        }, self::CHOCA);
    }

    /**
     * Si la guía se emitió desde aquí, su número lo pone el sistema. En espera no ampara el traslado: solo sale con un motivo.
     * Después de salir, lo que se anotó entonces se conserva; solo se corrige el motivo.
     */
    private function conSuGuia(Viaje $v, array $datos, bool $sale): array
    {
        $guia = Guia::vigenteDe($v->id);
        if ($guia === null) {
            return $datos;
        }
        if (! $sale) {
            return ['guia_numero' => $v->guia_numero, 'guia_excepcion' => $v->guia_numero === null ? $datos['guia_excepcion'] ?? $v->guia_excepcion : null] + $datos;
        }
        if ($guia->estado === EstadoDeGuia::Aceptada) {
            return ['guia_numero' => $guia->nombre(), 'guia_excepcion' => null] + $datos;
        }
        if ($datos['guia_excepcion'] === null) {
            throw new ErrorDeNegocio('GUIA_EN_ESPERA', 'La guía todavía no tiene respuesta de SUNAT. Espere a que la acepte o, si tiene permiso, registre por qué sale sin ella.', 409, 'guia_excepcion');
        }

        return ['guia_numero' => null] + $datos;
    }

    /** Se cierra la asignación de quien iba y se abre la de quien sigue. Queda como incidencia ya cerrada. */
    public function cambiarConductor(string $id, string $conductorId, CarbonImmutable $fecha, ?string $ubicacion, string $motivo, Responsable $responsable, Request $request): void
    {
        $this->disponibilidad->sinCruces(function () use ($id, $conductorId, $fecha, $ubicacion, $motivo, $responsable, $request): void {
            $actor = $request->user();
            $v = self::buscar($actor, $id);
            if (! $v->estado->vaEnCamino()) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} está en «{$v->estado->nombre()}». El conductor se cambia aquí solo mientras el viaje está en ruta.", 409);
            }
            if ($v->esDeTercero()) {
                throw new ErrorDeNegocio('ES_DE_TERCERO', 'El conductor lo pone el transportista contratado: no se cambia aquí.', 409);
            }
            $actual = $this->asignacion($v);
            if ($conductorId === $actual->conductor_id) {
                throw new ErrorDeNegocio('MISMO_CONDUCTOR', 'Esa persona ya lleva el viaje. Elija a quien la reemplaza.', 422, 'conductor_id');
            }
            self::exigirPasado($fecha);
            if ($fecha <= $actual->desde) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'El cambio debe ser después del '.Disponibilidad::hora($actual->desde).', cuando empezó quien lo lleva ahora.', 422, 'fecha');
            }
            $this->exigirDentroDelViaje($v, $fecha);
            $datos = ['conductor_id' => $conductorId] + $this->datosDe($v, $fecha);
            foreach ($this->revision->revisar($actor, $datos, $v->km, null, $v->id)['impedimentos'] as $i) {
                if ($i['campo'] === 'conductor_id') {
                    throw new ErrorDeNegocio('NO_PUEDE_CONDUCIR', $i['mensaje'], 422, 'conductor_id');
                }
            }
            $this->exigirQueHayaVuelto($actor, $v, ['conductor_id' => $conductorId]);

            $antes = ['nombre' => $v->nombre(), 'conductor' => self::persona($actual->conductor_id)];
            $hasta = $actual->hasta;
            $actual->update(['hasta' => $fecha]);
            AsignacionDeViaje::create(['viaje_id' => $v->id, 'vehiculo_id' => $actual->vehiculo_id, 'remolque_id' => $actual->remolque_id, 'conductor_id' => $conductorId, 'desde' => $fecha, 'hasta' => $hasta]);
            $v->fill(['conductor_id' => $conductorId])->save();
            $this->incidencias->crear(['viaje_id' => $v->id, 'vehiculo_id' => $actual->vehiculo_id, 'conductor_id' => $actual->conductor_id, 'tipo' => TipoDeIncidencia::CambioDeConductor, 'fecha_hora' => $fecha,
                'ubicacion' => $ubicacion, 'descripcion' => $motivo, 'detuvo_el_viaje' => false, 'registrada_por' => $actor->id],
                ['estado' => 'CERRADA', 'responsable' => $responsable, 'costo_centimos' => 0, 'cerrada_por' => $actor->id, 'cerrada_en' => now()]);
            $this->auditoria->registrar('CAMBIO_CONDUCTOR', 'viaje', $v->id, $actor->id, $antes,
                ['nombre' => $v->nombre(), 'conductor' => self::persona($conductorId), 'cuando' => Disponibilidad::hora($fecha), 'motivo' => $motivo], $request);
            $this->eventos->porCambioDeConductor($v, $conductorId, $fecha, $ubicacion, $request);
        }, 'Otra persona acaba de asignar a ese conductor en las mismas fechas. Elija a otro.');
    }

    /** Un viaje que se demora sigue ocupando la unidad y al conductor hasta la nueva hora. */
    public function cambiarTermino(string $id, CarbonImmutable $fin, Request $request): void
    {
        $this->disponibilidad->sinCruces(function () use ($id, $fin, $request): void {
            $actor = $request->user();
            $v = self::buscar($actor, $id);
            if (! $this->sigueOcupando($v)) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} está en «{$v->estado->nombre()}» y su hora de término no se cambia aquí.", 409);
            }
            if ($fin <= now()) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'La nueva hora estimada debe ser después de este momento.', 422, 'fin');
            }
            $a = $v->esDeTercero() ? null : $this->asignacion($v);
            $ocupados = $a === null ? [] : $this->disponibilidad->ocupados($actor, $a->desde, $fin, $v->id);
            foreach ($a === null ? [] : ['vehiculo_id' => 'La unidad', 'remolque_id' => 'La carreta', 'conductor_id' => 'El conductor'] as $campo => $que) {
                if ($a->{$campo} !== null && isset($ocupados[$campo][$a->{$campo}])) {
                    throw new ErrorDeNegocio('YA_OCUPADO', "{$que} tiene otro viaje {$ocupados[$campo][$a->{$campo}]}. Reprograme esa orden antes de alargar esta.", 409, 'fin');
                }
            }
            $antes = ['nombre' => $v->nombre(), 'fin' => Disponibilidad::hora($v->fecha_fin_estimada)];
            $v->fill(['fecha_fin_estimada' => $fin])->save();
            $a?->update(['hasta' => $fin]);
            $this->auditoria->registrar('MODIFICO', 'viaje', $v->id, $actor->id, $antes, ['nombre' => $v->nombre(), 'fin' => Disponibilidad::hora($fin)], $request);
        }, self::CHOCA);
    }

    /** Solo antes de salir. Conserva su número y sus datos; libera la unidad, al conductor y la solicitud. */
    public function anular(string $id, string $motivo, Request $request): void
    {
        $this->disponibilidad->sinCruces(function () use ($id, $motivo, $request): void {
            $actor = $request->user();
            $v = self::buscar($actor, $id);
            if ($v->estado !== EstadoDeViaje::Programado) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} está en «{$v->estado->nombre()}». Solo se anula una orden programada que todavía no sale.", 409);
            }
            EmisionDeGuias::exigirSinGuia($v, 'anular');
            $v->forceFill(['estado' => EstadoDeViaje::Anulado, 'motivo_anulacion' => $motivo, 'anulado_por' => $actor->id, 'anulado_en' => now()])->save();
            AsignacionDeViaje::where('viaje_id', $v->id)->update(['activa' => false]);
            if ($v->solicitud_id !== null) {
                SolicitudDeFlete::whereKey($v->solicitud_id)->where('estado', 'ATENDIDA')->update(['estado' => 'PENDIENTE']);
            }
            $this->auditoria->registrar('ANULO_VIAJE', 'viaje', $v->id, $actor->id, despues: ['nombre' => $v->nombre(), 'motivo' => $motivo], request: $request);
        }, self::CHOCA);
    }

    /** Todavía no terminó: en ruta, o descargado con el regreso pendiente. */
    public function sigueOcupando(Viaje $v): bool
    {
        return $v->estado->vaEnCamino() || ($v->estado === EstadoDeViaje::Descargado && $v->vuelve_vacio && ! Hito::where('viaje_id', $v->id)->where('tipo', TipoDeHito::Regreso)->exists());
    }

    /** Bloqueado, para que dos personas no lo cambien a la vez. */
    public static function buscar(Usuario $actor, string $id): Viaje
    {
        return Viaje::query()->visiblePara($actor)->lockForUpdate()->findOrFail($id);
    }

    public static function exigirPasado(CarbonImmutable $fecha, string $campo = 'fecha'): void
    {
        // Un minuto de margen: el reloj de la computadora puede ir adelantado.
        if ($fecha > now()->addMinute()) {
            throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'Esa hora todavía no llega. Registre cuándo ocurrió de verdad.', 422, $campo);
        }
    }

    private function exigirPaso(Viaje $v, TipoDeHito $tipo, bool $nuevo): void
    {
        $falla = fn (string $mensaje) => throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $mensaje, 409);
        if (in_array($v->estado, [EstadoDeViaje::Borrador, EstadoDeViaje::Cerrado, EstadoDeViaje::Anulado], true)) {
            $falla("La {$v->nombre()} está en «{$v->estado->nombre()}» y no admite registrar pasos.");
        }
        if ($tipo !== TipoDeHito::Salida && $v->estado === EstadoDeViaje::Programado) {
            $falla('Primero registre la salida.');
        }
        if ($nuevo && $tipo === TipoDeHito::Descargado && $v->estado === EstadoDeViaje::Incidencia) {
            $falla('Hay una incidencia con la unidad detenida. Registre primero cuándo retomó el viaje.');
        }
        if ($tipo === TipoDeHito::Regreso && (! $v->vuelve_vacio || $v->estado !== EstadoDeViaje::Descargado)) {
            $falla($v->vuelve_vacio ? 'Primero registre la descarga.' : 'Este viaje no incluye el regreso.');
        }
    }

    /** @param Collection<string, Hito> $hitos los ya registrados */
    private function exigirOrden(Viaje $v, TipoDeHito $tipo, CarbonImmutable $fecha, Collection $hitos, bool $nuevo): void
    {
        self::exigirPasado($fecha);
        foreach ($hitos as $h) {
            if ($h->tipo->lugar() < $tipo->lugar() && $fecha < $h->fecha_hora) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', "No puede ser antes de «{$h->tipo->nombre()}», que fue el ".Disponibilidad::hora($h->fecha_hora).'.', 422, 'fecha');
            }
            if ($h->tipo->lugar() > $tipo->lugar() && $fecha > $h->fecha_hora) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', "No puede ser después de «{$h->tipo->nombre()}», que fue el ".Disponibilidad::hora($h->fecha_hora).'.', 422, 'fecha');
            }
        }
        $suyas = Incidencia::where('viaje_id', $v->id)->where('estado', '<>', 'ANULADA')->orderBy('fecha_hora')->get();
        if ($tipo === TipoDeHito::Salida && ($primera = $suyas->first()) && $fecha > $primera->fecha_hora) {
            throw new ErrorDeNegocio('FECHA_NO_VALIDA', "La salida no puede ser después de la incidencia {$primera->nombre()}, del ".Disponibilidad::hora($primera->fecha_hora).'.', 422, 'fecha');
        }
        if ($nuevo && $tipo === TipoDeHito::Descargado && ($ultimo = $suyas->max('retomo_en')) && $fecha < $ultimo) {
            throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'La descarga no puede ser antes de que la unidad retomara el viaje, el '.Disponibilidad::hora($ultimo).'.', 422, 'fecha');
        }
    }

    /** Lo mismo que se revisó al programar: desde entonces pudo vencer o darse de baja algo. */
    private function exigirQuePuedaSalir(Usuario $actor, Viaje $v, CarbonImmutable $fecha): void
    {
        $this->exigirDentroDelViaje($v, $fecha);
        foreach ($this->revision->revisar($actor, $this->datosDe($v, $fecha), $v->km, null, $v->id)['impedimentos'] as $i) {
            if ($i['campo'] !== 'fecha_programada') {
                throw new ErrorDeNegocio('NO_PUEDE_SALIR', $i['mensaje'], 422, $i['campo']);
            }
        }
        $this->exigirQueHayaVuelto($actor, $v, $v->only(['vehiculo_id', 'remolque_id', 'conductor_id']));
    }

    /** Un viaje demorado puede seguir en la carretera aunque su hora estimada ya pasó. */
    private function exigirQueHayaVuelto(Usuario $actor, Viaje $v, array $quienes): void
    {
        foreach (array_filter($quienes) as $campo => $id) {
            if ($otro = $this->disponibilidad->enCamino($actor, $campo, $id, $v->id)) {
                $que = ['vehiculo_id' => 'La unidad', 'remolque_id' => 'La carreta', 'conductor_id' => 'El conductor'][$campo];
                throw new ErrorDeNegocio('SIGUE_EN_RUTA', "{$que} todavía figura en ruta {$otro}. Registre primero que ese viaje descargó.", 422, $campo);
            }
        }
    }

    private function exigirDentroDelViaje(Viaje $v, CarbonImmutable $fecha): void
    {
        if ($fecha >= $v->fecha_fin_estimada) {
            throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'El viaje debía terminar el '.Disponibilidad::hora($v->fecha_fin_estimada).'. Cambie primero esa hora estimada.', 422, 'fecha');
        }
    }

    /** La unidad y el conductor quedan ocupados desde que salen de verdad y libres apenas terminan. */
    private function ajustarOcupacion(Viaje $v, TipoDeHito $tipo, CarbonImmutable $fecha): void
    {
        if ($tipo === TipoDeHito::Salida) {
            $a = AsignacionDeViaje::where('viaje_id', $v->id)->orderBy('desde')->firstOrFail();
            if ($fecha >= $a->hasta) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'La salida debe ser antes del '.Disponibilidad::hora($a->hasta).', cuando termina o cambia de conductor.', 422, 'fecha');
            }
            $a->update(['desde' => $fecha]);
        }
        if ($tipo === TipoDeHito::Descargado || $tipo === TipoDeHito::Regreso) {
            $a = $this->asignacion($v);
            if ($fecha <= $a->desde) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'Debe ser después del '.Disponibilidad::hora($a->desde).', cuando el conductor empezó.', 422, 'fecha');
            }
            if ($tipo === TipoDeHito::Regreso || ! $v->vuelve_vacio) {
                $a->update(['hasta' => min($fecha, $v->fecha_fin_estimada)]);
            }
        }
    }

    private function anotarOdometro(Viaje $v, TipoDeHito $tipo, ?int $lectura): void
    {
        $ida = Tramo::firstOrNew(['viaje_id' => $v->id, 'orden' => 1], ['origen_ubigeo' => $v->origen_ubigeo, 'destino_ubigeo' => $v->destino_ubigeo, 'estado_carga' => 'CARGADO']);
        $vuelta = $v->vuelve_vacio ? Tramo::firstOrNew(['viaje_id' => $v->id, 'orden' => 2], ['origen_ubigeo' => $v->destino_ubigeo, 'destino_ubigeo' => $v->origen_ubigeo, 'estado_carga' => 'VACIO']) : null;
        match ($tipo) {
            TipoDeHito::Salida => $ida->odometro_inicial = $lectura,
            TipoDeHito::Descargado => $ida->odometro_final = $lectura,
            default => $vuelta->odometro_final = $lectura,
        };
        if ($tipo === TipoDeHito::Descargado && $vuelta) {
            $vuelta->odometro_inicial = $lectura;
        }
        foreach (array_filter([$ida, $vuelta]) as $t) {
            if (Odometro::imposible($t->odometro_inicial, $t->odometro_final)) {
                throw new ErrorDeNegocio('ODOMETRO_IMPOSIBLE', 'El odómetro final ('.number_format($t->odometro_final).' km) debe ser mayor que el inicial ('.number_format($t->odometro_inicial).' km). Revise si hay un dígito cambiado.', 422, 'odometro');
            }
            $t->forceFill(Odometro::evaluar($t->odometro_inicial, $t->odometro_final, $v->km) + ['fecha_evaluacion' => now(), 'version_reglas' => Odometro::VERSION])->save();
        }
    }

    private function lectura(Viaje $v, TipoDeHito $tipo): ?int
    {
        return match ($tipo) {
            TipoDeHito::Salida => Tramo::where('viaje_id', $v->id)->where('orden', 1)->value('odometro_inicial'),
            TipoDeHito::Descargado => Tramo::where('viaje_id', $v->id)->where('orden', 1)->value('odometro_final'),
            TipoDeHito::Regreso => Tramo::where('viaje_id', $v->id)->where('orden', 2)->value('odometro_final'),
            default => null,
        };
    }

    /** La vigente. */
    private function asignacion(Viaje $v): AsignacionDeViaje
    {
        return AsignacionDeViaje::where('viaje_id', $v->id)->orderByDesc('desde')->firstOrFail();
    }

    /** Para volver a revisarlo con otra fecha. El precio ya está fijado: no se vuelve a calcular. */
    private function datosDe(Viaje $v, CarbonImmutable $desde): array
    {
        return $v->paraRevisar(['fecha_programada' => $desde, 'precio_centimos' => $v->flete_centimos, 'recargos' => []]);
    }

    private function foto(Viaje $v, Hito $h, ?int $odometro): array
    {
        return ['nombre' => $v->nombre(), 'paso' => $h->tipo->nombre(), 'cuando' => Disponibilidad::hora($h->fecha_hora), 'lugar' => $h->ubicacion, 'odometro' => $odometro, 'observacion' => $h->observacion]
            + ($h->tipo === TipoDeHito::Salida ? ['guia' => $v->guia_numero, 'guia_excepcion' => $v->guia_excepcion] : []);
    }

    private static function persona(string $id): string
    {
        return Conductor::withTrashed()->findOrFail($id)->nombreCompleto();
    }
}
