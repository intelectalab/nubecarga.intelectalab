<?php

namespace App\Modulos\Guias\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\ListaDeViajes;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Cada consulta recibe a la persona: solo ve las guías de los viajes que ve. */
final class ListaDeGuias
{
    public const ORDENES = [
        'documento' => "serie || lpad(guia_remision.numero::text, 8, '0')", 'orden' => 'viaje.numero', 'cliente' => ListaDeViajes::CLIENTE, 'unidad' => 'vehiculo.placa',
        'emitida' => 'guia_remision.fecha_emision', 'estado' => 'guia_remision.estado',
    ];

    private const ALERTAS = 50;

    public function __construct(private readonly ListaDeViajes $viajes, private readonly EmisorDeGuias $emisor) {}

    /** @param array{buscar?: ?string, tipo?: ?string, estado?: ?string, cliente?: ?string, unidad?: ?string, desde?: ?string, hasta?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $consulta = $this->suyas($actor)->select('guia_remision.*')
            ->selectRaw(ListaDeViajes::CLIENTE.' AS cliente_nombre')->addSelect(['viaje.numero AS orden_numero', 'ruta.nombre AS ruta_nombre', 'vehiculo.placa AS vehiculo_placa', 'remolque.placa AS remolque_placa', 'autor.nombre AS autor_nombre'])
            ->join('viaje', 'viaje.id', '=', 'guia_remision.viaje_id')->leftJoin('cliente', 'cliente.id', '=', 'viaje.cliente_id')->join('ruta', 'ruta.id', '=', 'viaje.ruta_id')
            ->leftJoin('vehiculo', 'vehiculo.id', '=', 'viaje.vehiculo_id')->leftJoin('remolque', 'remolque.id', '=', 'viaje.remolque_id')->join('usuario AS autor', 'autor.id', '=', 'guia_remision.emitida_por')
            ->when($filtros['tipo'] ?? null, fn (Builder $c, string $tipo) => $c->where('guia_remision.tipo', $tipo))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->where('guia_remision.estado', $estado))
            ->when($filtros['cliente'] ?? null, ListaDeViajes::delCliente(...))
            ->when($filtros['unidad'] ?? null, fn (Builder $c, string $id) => $c->where('viaje.vehiculo_id', $id))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $dia) => $c->where('guia_remision.fecha_emision', '>=', CarbonImmutable::parse($dia, 'America/Lima')->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $dia) => $c->where('guia_remision.fecha_emision', '<', CarbonImmutable::parse($dia, 'America/Lima')->addDay()->utc()));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, [
            "guia_remision.serie || '-' || guia_remision.numero", 'viaje.numero::text', ListaDeViajes::CLIENTE, 'vehiculo.placa', "left(vehiculo.placa, 3) || '-' || substr(vehiculo.placa, 4)",
        ]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'emitida'], $filtros['direccion'] ?? 'desc', 'guia_remision.id');

        return $consulta;
    }

    public function suyas(Usuario $actor): Builder
    {
        return Guia::query()->whereIn('guia_remision.viaje_id', Viaje::query()->visiblePara($actor)->select('viaje.id'));
    }

    /** Las cifras de arriba. Las de prueba y las de verdad no se suman entre sí. */
    public function cifras(Usuario $actor): array
    {
        $hoy = CarbonImmutable::now('America/Lima');
        $guias = fn (EstadoDeGuia $estado) => $this->suyas($actor)->where('tipo', '<>', 'POR_EVENTO')->where('prueba', $this->emisor->esDePrueba())->where('estado', $estado);

        return [
            'aceptadas' => $guias(EstadoDeGuia::Aceptada)->where('fecha_emision', '>=', $hoy->startOfMonth()->utc())->count(),
            'sin_emitir' => $this->porSalir($actor)->whereNotIn('viaje.id', Guia::select('viaje_id')->where('tipo', '<>', 'POR_EVENTO')->where('estado', EstadoDeGuia::Pendiente))->count(),
            'en_espera' => $guias(EstadoDeGuia::Pendiente)->count(),
            'rechazadas' => $guias(EstadoDeGuia::Rechazada)->where('fecha_emision', '>=', $hoy->subDays(30)->utc())->count(),
        ];
    }

    /**
     * Lo más urgente primero: las guías por evento que faltan y, un viaje por fila, lo que ya va en camino sin guía aceptada, lo que sale hoy, lo rechazado y lo que lleva mucho en espera.
     *
     * @return array{total: int, lista: list<array<string, mixed>>}
     */
    public function porAtender(Usuario $actor): array
    {
        $tarde = now()->subMinutes(config('guias.minutos_de_alerta'));
        $enCamino = [EstadoDeViaje::EnRuta, EstadoDeViaje::Incidencia];
        $consulta = $this->sinAceptar($this->viajes->todos($actor))->where(fn (Builder $c) => $c
            ->whereIn('viaje.estado', $enCamino)
            ->orWhere(fn (Builder $c) => $c->where('viaje.estado', EstadoDeViaje::Programado)->where('viaje.modalidad_servicio', 'PROPIO')->where(fn (Builder $c) => $c
                ->where('viaje.fecha_programada', '<', $this->finDelDia())
                ->orWhere(fn (Builder $c) => $c->whereIn('viaje.id', Guia::select('viaje_id')->where('tipo', '<>', 'POR_EVENTO')->where('estado', EstadoDeGuia::Rechazada))->whereNotIn('viaje.id', Guia::select('viaje_id')->where('tipo', '<>', 'POR_EVENTO')->where('estado', EstadoDeGuia::Pendiente)))
                ->orWhereIn('viaje.id', Guia::select('viaje_id')->where('tipo', '<>', 'POR_EVENTO')->where('estado', EstadoDeGuia::Pendiente)->where('fecha_emision', '<', $tarde)))));

        $eventos = $this->suyas($actor)->where('guia_remision.estado', EstadoDeGuia::Borrador)->join('viaje', 'viaje.id', '=', 'guia_remision.viaje_id')->leftJoin('cliente', 'cliente.id', '=', 'viaje.cliente_id')->join('ruta', 'ruta.id', '=', 'viaje.ruta_id')
            ->select(['guia_remision.*', 'viaje.numero AS orden_numero', 'viaje.fecha_programada AS salida', 'ruta.nombre AS ruta_nombre'])->selectRaw(ListaDeViajes::CLIENTE.' AS cliente_nombre');

        return [
            'total' => (clone $consulta)->count() + (clone $eventos)->count(),
            'lista' => [...$eventos->orderBy('fecha_inicio_traslado')->orderBy('guia_remision.id')->limit(self::ALERTAS)->get()->toBase()->map(fn (Guia $g) => [
                'id' => $g->id, 'viaje_id' => $g->viaje_id, 'orden' => $g->orden_numero, 'cliente' => $g->cliente_nombre, 'ruta' => $g->ruta_nombre, 'salida' => CarbonImmutable::parse($g->salida)->utc()->toIso8601String(), 'es_de_tercero' => false,
                'grave' => true, 'motivo' => 'Falta la guía por evento: '.mb_strtolower($g->evento->nombre()),
            ])->all(), ...$consulta->orderByRaw("viaje.estado = 'PROGRAMADO'")->orderBy('viaje.fecha_programada')->orderBy('viaje.id')->limit(self::ALERTAS)->get()->toBase()->map(fn (Viaje $v) => [
                'id' => $v->id, 'viaje_id' => $v->id, 'orden' => $v->numero, 'cliente' => $v->cliente_nombre, 'ruta' => $v->ruta_nombre, 'salida' => $v->fecha_programada->toIso8601String(), 'es_de_tercero' => $v->esDeTercero(),
                'grave' => $v->estado->vaEnCamino() || $v->fecha_programada < now(), 'motivo' => $this->motivo($v),
            ])->all()],
        ];
    }

    private function motivo(Viaje $v): string
    {
        $guia = match ($v->guia_estado) {
            'PENDIENTE_ENVIO' => 'su guía sigue en espera de respuesta', 'RECHAZADA' => 'su guía fue rechazada', default => null
        };

        return match (true) {
            $v->estado->vaEnCamino() => $guia === null ? 'Va en camino sin guía' : "Va en camino y {$guia}",
            $v->fecha_programada < now() => $guia === null ? 'Debía salir y no tiene guía' : "Debía salir y {$guia}",
            $v->fecha_programada < $this->finDelDia() => $guia === null ? 'Sale hoy y no tiene guía' : "Sale hoy y {$guia}",
            default => ucfirst((string) $guia),
        };
    }

    /** Órdenes con flota propia que salen hoy, o que ya debían salir, y no tienen guía aceptada. */
    private function porSalir(Usuario $actor): Builder
    {
        return $this->sinAceptar(Viaje::query()->visiblePara($actor))->where('viaje.estado', EstadoDeViaje::Programado)->where('viaje.modalidad_servicio', 'PROPIO')->where('viaje.fecha_programada', '<', $this->finDelDia());
    }

    private function sinAceptar(Builder $viajes): Builder
    {
        return $viajes->whereNull('viaje.guia_numero')->whereNotIn('viaje.id', Guia::select('viaje_id')->where('tipo', '<>', 'POR_EVENTO')->where('estado', EstadoDeGuia::Aceptada));
    }

    private function finDelDia(): CarbonImmutable
    {
        return CarbonImmutable::now('America/Lima')->addDay()->startOfDay()->utc();
    }
}
