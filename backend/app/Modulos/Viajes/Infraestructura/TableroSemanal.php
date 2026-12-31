<?php

namespace App\Modulos\Viajes\Infraestructura;

use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Dominio\EstadoDeSolicitud;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Hito;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** La semana de la flota: cada unidad con sus viajes por día, lo que falta programar y lo que hay que atender (doc 21, pantalla 1). */
final class TableroSemanal
{
    /** Con cuántos días de anticipación se avisa de un documento. */
    private const DIAS_DE_AVISO = 30;

    private const POR_PROGRAMAR = 50;

    private const DE_LA_UNIDAD = [TipoDeDocumento::Soat, TipoDeDocumento::Citv, TipoDeDocumento::Habilitacion];

    public function __construct(private readonly ListaDeViajes $viajes, private readonly ListaDeSolicitudes $solicitudes, private readonly ListaDeConductores $conductores) {}

    /** @param CarbonImmutable $lunes a medianoche del Perú */
    public function de(Usuario $actor, CarbonImmutable $lunes): array
    {
        $fin = $lunes->addDays(7);
        $ahora = CarbonImmutable::now('America/Lima');
        $enCamino = [EstadoDeViaje::EnRuta->value, EstadoDeViaje::Incidencia->value];

        // Un viaje demorado sigue ocupando la unidad aunque su hora estimada ya pasó.
        $asignaciones = AsignacionDeViaje::query()->select('viaje_asignacion.*')->selectRaw('viaje.estado IN (?, ?) AS en_camino', $enCamino)
            ->join('viaje', 'viaje.id', '=', 'viaje_asignacion.viaje_id')->where('viaje_asignacion.activa', true)
            ->orderBy('viaje_asignacion.desde')->orderBy('viaje_asignacion.id')
            ->where('viaje_asignacion.desde', '<', $fin->utc())
            ->where(fn ($c) => $c->where('viaje_asignacion.hasta', '>', $lunes->utc())->when($ahora > $lunes, fn ($c) => $c->orWhereIn('viaje.estado', $enCamino)))->get();
        $asignaciones->each(function (AsignacionDeViaje $a) use ($ahora): void {
            $a->ocupa_hasta = $a->en_camino && $a->hasta < $ahora ? $ahora : $a->hasta;
        });
        // Si cambió de conductor hay dos asignaciones del mismo viaje: en el tablero es una sola barra.
        $barras = $asignaciones->filter(fn (AsignacionDeViaje $a) => $a->ocupa_hasta > $lunes)->groupBy('viaje_id');

        $suyos = $this->viajes->todos($actor)->whereIn('viaje.id', $barras->keys())->get()->keyBy('id');
        $deTerceros = $this->viajes->todos($actor)->where('viaje.modalidad_servicio', 'TERCERIZADO')->whereNotIn('viaje.estado', ['BORRADOR', 'ANULADO'])
            ->where('viaje.fecha_programada', '<', $fin->utc())
            ->where(fn ($c) => $c->where('viaje.fecha_fin_estimada', '>', $lunes->utc())->when($ahora > $lunes, fn ($c) => $c->orWhereIn('viaje.estado', $enCamino)))
            ->orderBy('viaje.fecha_programada')->get();
        // Como con las unidades propias: desde que salió de verdad y hasta que descargó, si fue antes de lo estimado.
        $pasos = Hito::whereIn('viaje_id', $deTerceros->pluck('id'))->whereIn('tipo', [TipoDeHito::Salida, TipoDeHito::Descargado])->get()->groupBy('viaje_id');
        $deTerceros->each(function (Viaje $v) use ($pasos, $ahora): void {
            $cuando = fn (TipoDeHito $t) => $pasos->get($v->id)?->first(fn (Hito $h) => $h->tipo === $t)?->fecha_hora;
            $v->ocupa_desde = $cuando(TipoDeHito::Salida) ?? $v->fecha_programada;
            $v->ocupa_hasta = $v->estado->vaEnCamino() ? max($v->fecha_fin_estimada, $ahora) : min($cuando(TipoDeHito::Descargado) ?? $v->fecha_fin_estimada, $v->fecha_fin_estimada);
        });
        $deTerceros = $deTerceros->filter(fn (Viaje $v) => $v->ocupa_hasta > $lunes);

        $porUnidad = $barras->map(fn (Collection $de, string $viaje) => $this->barra($suyos->get($viaje), $de->min('desde'), $de->max('ocupa_hasta'), $lunes, $ahora) + ['vehiculo_id' => $de->last()->vehiculo_id])->groupBy('vehiculo_id');
        $unidades = Vehiculo::withTrashed()->where(fn ($c) => $c->where(fn ($c) => $c->where('estado', 'ACTIVO')->whereNull('deleted_at'))->orWhereIn('id', $porUnidad->keys()))->orderBy('placa')->get();
        $documentos = DocumentoAdjunto::whereIn('entidad_id', $unidades->pluck('id'))->whereIn('tipo', self::DE_LA_UNIDAD)->whereNull('archivado_en')->get()->groupBy('entidad_id');
        $ocupados = fn (string $campo) => $asignaciones->filter(fn (AsignacionDeViaje $a) => $a->desde <= $ahora && $a->ocupa_hasta >= $ahora)->pluck($campo)->flip();
        $unidadesHoy = $ocupados('vehiculo_id');

        return [
            'semana' => $lunes->toDateString(), 'hoy' => $ahora->toDateString(),
            'unidades' => $unidades->map(fn (Vehiculo $u) => [
                'id' => $u->id, 'placa' => Placa::mostrar($u->placa), 'tipo' => $u->tipo, 'configuracion' => $u->configuracion, 'activa' => $u->estado === 'ACTIVO' && ! $u->trashed(),
                'avisos' => $this->documentosDe($documentos->get($u->id, collect()), $ahora),
                'viajes' => $porUnidad->get($u->id, collect())->map(fn (array $b) => array_diff_key($b, ['vehiculo_id' => 0]))->values()->all(),
            ])->all(),
            'terceros' => $deTerceros->groupBy('tercero_nombre')->sortKeys()->map(fn (Collection $de, string $nombre) => [
                'nombre' => $nombre, 'viajes' => $de->map(fn (Viaje $v) => $this->barra($v, $v->ocupa_desde, $v->ocupa_hasta, $lunes, $ahora))->values()->all(),
            ])->values()->all(),
            'remolques' => Remolque::where('estado', 'ACTIVO')->orderBy('placa')->get()->map(fn (Remolque $r) => ['id' => $r->id, 'placa' => Placa::mostrar($r->placa), 'configuracion' => $r->configuracion])->all(),
            'conductores' => $this->conductores->activos()->get()->map(fn (Conductor $c) => [
                'id' => $c->id, 'nombre' => $c->nombreCompleto(), 'licencia' => $c->licencia_categoria,
                'avisos' => array_values(array_filter([self::vencimiento('Licencia', $c->licencia_vence, $ahora), self::vencimiento('SCTR', $c->sctr_vence, $ahora)])),
            ])->all(),
            'por_programar' => $this->porProgramar($actor),
            // Cómo está la flota en este momento, sin importar la semana que se mire.
            'ahora' => $this->deHoy($actor, $ahora),
        ];
    }

    /** Un viaje de otra sucursal ocupa la unidad, pero no se cuenta cuál es. */
    private function barra(?Viaje $v, CarbonImmutable $desde, CarbonImmutable $hasta, CarbonImmutable $lunes, CarbonImmutable $ahora): array
    {
        $dia = fn (CarbonImmutable $m) => (int) $lunes->diffInDays($m->setTimezone('America/Lima')->startOfDay(), false);
        // Si termina justo a medianoche, ese día ya está libre.
        $barra = ['dia' => max(0, $dia($desde)), 'dias' => min(6, max($dia($desde), $dia($hasta->subSecond()))) - max(0, $dia($desde)) + 1, 'viaje' => null];
        if ($v === null) {
            return $barra;
        }
        $programado = $v->estado === EstadoDeViaje::Programado;
        $avisos = [];
        if ($programado && $v->guia_estado !== 'ACEPTADA' && $v->fecha_programada->setTimezone('America/Lima')->toDateString() <= $ahora->toDateString()) {
            $avisos[] = $v->fecha_programada < $ahora ? 'Debía salir y no tiene guía' : 'Sale hoy, sin guía';
        }
        if ($v->estado->vaEnCamino() && $v->fecha_fin_estimada < $ahora) {
            $avisos[] = 'Ya debía terminar';
        }
        if ($v->guia_excepcion !== null && $v->estado->vaEnCamino()) {
            $avisos[] = 'Salió sin guía';
        }
        if ($v->carga_util_nominal_kg !== null && $v->peso_canonico_kg > $v->carga_util_nominal_kg) {
            $avisos[] = 'Carga mayor que la norma';
        }
        if ($v->esDeTercero() === false && ($programado || $v->estado->vaEnCamino()) && ($problema = $this->delConductor($v, $ahora))) {
            $avisos[] = $problema;
        }

        return ['viaje' => [
            'id' => $v->id, 'numero' => $v->numero, 'estado' => $v->estado->value, 'cliente' => $v->cliente_nombre, 'ruta' => $v->ruta_nombre, 'carreta' => $v->remolque_placa ? Placa::mostrar($v->remolque_placa) : null,
            'conductor' => $v->conductor_nombre, 'vehiculo_id' => $v->vehiculo_id, 'remolque_id' => $v->remolque_id, 'conductor_id' => $v->conductor_id,
            'salida' => $v->fecha_programada->toIso8601String(), 'fin' => $v->fecha_fin_estimada->toIso8601String(), 'subtotal' => $v->subtotal_centimos, 'avisos' => $avisos, 'se_mueve' => $programado && ! $v->esDeTercero() && ! in_array($v->guia_estado, ['PENDIENTE_ENVIO', 'ACEPTADA'], true),
        ]] + $barra;
    }

    private function delConductor(Viaje $v, CarbonImmutable $ahora): ?string
    {
        $c = ($this->porId ??= $this->conductores->activos()->get()->keyBy('id'))->get($v->conductor_id);
        $limite = max($ahora->toDateString(), $v->fecha_fin_estimada->setTimezone('America/Lima')->toDateString());

        return match (true) {
            $c === null => 'Conductor inactivo',
            $c->licencia_vence === null || $c->licencia_vence < $limite => 'Licencia vence en el viaje',
            $c->sctr_vence === null || $c->sctr_vence < $limite => 'SCTR vence en el viaje',
            default => null,
        };
    }

    /** @var Collection<string, Conductor>|null */
    private ?Collection $porId = null;

    /** @return list<array{texto: string, vencido: bool}> */
    private function documentosDe(Collection $enUso, CarbonImmutable $ahora): array
    {
        $corto = ['SOAT' => 'SOAT', 'CITV' => 'Revisión técnica', 'HABILITACION' => 'Habilitación MTC'];

        return array_values(array_filter(array_map(
            fn (TipoDeDocumento $t) => self::vencimiento($corto[$t->value], $enUso->first(fn (DocumentoAdjunto $d) => $d->tipo === $t)?->fecha_vencimiento?->toDateString(), $ahora),
            self::DE_LA_UNIDAD,
        )));
    }

    /** @return array{texto: string, vencido: bool}|null null si no hay nada que atender */
    private static function vencimiento(string $que, ?string $vence, CarbonImmutable $ahora): ?array
    {
        $dia = $vence === null ? '' : implode('/', array_reverse(explode('-', $vence)));

        return match (true) {
            $vence === null => ['texto' => "{$que}: sin registrar", 'vencido' => true],
            $vence < $ahora->toDateString() => ['texto' => "{$que} venció {$dia}", 'vencido' => true],
            $vence <= $ahora->addDays(self::DIAS_DE_AVISO)->toDateString() => ['texto' => "{$que} vence {$dia}", 'vencido' => false],
            default => null,
        };
    }

    /** Solicitudes pendientes y borradores, lo más urgente primero. */
    private function porProgramar(Usuario $actor): array
    {
        $solicitudes = $this->solicitudes->consulta($actor, ['estado' => EstadoDeSolicitud::Pendiente->value, 'orden' => 'fecha', 'direccion' => 'asc']);
        $borradores = $this->viajes->consulta($actor, ['estado' => EstadoDeViaje::Borrador->value, 'orden' => 'salida', 'direccion' => 'asc']);

        return [
            'total' => (clone $solicitudes)->count() + (clone $borradores)->count(),
            'lista' => $solicitudes->limit(self::POR_PROGRAMAR)->get()->toBase()->map(fn ($s) => [
                'tipo' => 'SOLICITUD', 'id' => $s->id, 'nombre' => $s->nombre(), 'cliente' => $s->cliente_nombre, 'ruta' => $s->ruta_nombre, 'peso_kg' => $s->peso_canonico_kg, 'fecha' => $s->fecha_requerida,
            ])->concat($borradores->limit(self::POR_PROGRAMAR)->get()->toBase()->map(fn (Viaje $v) => [
                'tipo' => 'BORRADOR', 'id' => $v->id, 'nombre' => 'Borrador', 'cliente' => $v->cliente_nombre, 'ruta' => $v->ruta_nombre, 'peso_kg' => $v->peso_canonico_kg, 'fecha' => $v->fecha_programada?->setTimezone('America/Lima')->toDateString(),
            ]))->sortBy(fn (array $x) => $x['fecha'] ?? '9999')->take(self::POR_PROGRAMAR)->values()->all(),
        ];
    }

    private function deHoy(Usuario $actor, CarbonImmutable $ahora): array
    {
        $ocupadas = AsignacionDeViaje::query()->join('viaje', 'viaje.id', '=', 'viaje_asignacion.viaje_id')->where('viaje_asignacion.activa', true)
            ->where('viaje_asignacion.desde', '<', $ahora->endOfDay()->utc())
            ->where(fn ($c) => $c->where('viaje_asignacion.hasta', '>', $ahora->utc())->orWhereIn('viaje.estado', [EstadoDeViaje::EnRuta, EstadoDeViaje::Incidencia]))->select('viaje_asignacion.vehiculo_id');
        $hoySalen = fn () => Viaje::query()->visiblePara($actor)->whereNotIn('viaje.estado', ['BORRADOR', 'ANULADO'])->where('viaje.fecha_programada', '>=', $ahora->startOfDay()->utc())->where('viaje.fecha_programada', '<', $ahora->addDay()->startOfDay()->utc());

        return [
            'unidades' => Vehiculo::where('estado', 'ACTIVO')->count(), 'libres' => Vehiculo::where('estado', 'ACTIVO')->whereNotIn('id', $ocupadas)->count(),
            'salen' => $hoySalen()->count(), 'salen_sin_guia' => $hoySalen()->whereNull('viaje.guia_numero')->whereNotIn('viaje.id', Guia::select('viaje_id')->where('estado', 'ACEPTADA'))->count(),
        ];
    }
}
