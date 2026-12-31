<?php

namespace App\Modulos\Viajes\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Cada consulta recibe a la persona: solo ve los de sus sucursales y los que registró. */
final class ListaDeViajes
{
    /** Lo que se lee en vez del cliente cuando la carga es de la empresa. */
    public const CLIENTE = "coalesce(cliente.razon_social, 'Carga propia')";

    /** En el filtro de clientes. */
    public const CARGA_PROPIA = 'CARGA_PROPIA';

    public const ORDENES = [
        'numero' => 'viaje.numero', 'cliente' => self::CLIENTE, 'ruta' => 'ruta.nombre', 'unidad' => 'vehiculo.placa', 'conductor' => "conductor.apellidos || ' ' || conductor.nombres",
        'carga' => 'viaje.peso_canonico_kg', 'flete' => 'viaje.subtotal_centimos', 'salida' => 'viaje.fecha_programada', 'estado' => 'viaje.estado', 'reciente' => 'viaje.created_at',
    ];

    /** @param array{buscar?: ?string, cliente?: ?string, unidad?: ?string, estado?: ?string, modalidad?: ?string, guia?: ?string, desde?: ?string, hasta?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(Usuario $actor, array $filtros): Builder
    {
        $consulta = $this->todos($actor)
            ->when($filtros['cliente'] ?? null, self::delCliente(...))
            ->when($filtros['unidad'] ?? null, fn (Builder $c, string $id) => $c->where('viaje.vehiculo_id', $id))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->where('viaje.estado', $estado))
            ->when($filtros['modalidad'] ?? null, fn (Builder $c, string $modalidad) => $c->where('viaje.modalidad_servicio', $modalidad))
            ->when($filtros['guia'] ?? null, fn (Builder $c, string $guia) => self::conGuia($c, $guia))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $dia) => $c->where('viaje.fecha_programada', '>=', CarbonImmutable::parse($dia, 'America/Lima')->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $dia) => $c->where('viaje.fecha_programada', '<', CarbonImmutable::parse($dia, 'America/Lima')->addDay()->utc()));
        $conGuion = fn (string $placa) => "left({$placa}, 3) || '-' || substr({$placa}, 4)";
        Lista::buscar($consulta, $filtros['buscar'] ?? null, [
            "coalesce(viaje.numero::text, 'Borrador')", self::CLIENTE, 'ruta.nombre', "conductor.nombres || ' ' || conductor.apellidos",
            'vehiculo.placa', $conGuion('vehiculo.placa'), 'remolque.placa', $conGuion('remolque.placa'), 'tercero.razon_social',
        ]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'reciente'], $filtros['direccion'] ?? 'desc', 'viaje.id');

        return $consulta;
    }

    public static function delCliente(Builder $c, string $cual): void
    {
        $cual === self::CARGA_PROPIA ? $c->where('viaje.carga_propia', true) : $c->where('viaje.cliente_id', $cual);
    }

    /** Lo mismo que dice la columna «Guía» de la lista. */
    private static function conGuia(Builder $c, string $guia): void
    {
        $con = fn () => Guia::select('viaje_id')->where('tipo', '<>', 'POR_EVENTO');
        $aceptada = $con()->where('estado', 'ACEPTADA');
        $c->whereNotNull('viaje.numero')->where('viaje.estado', '<>', 'ANULADO');
        if ($guia === 'CON_GUIA') {
            $c->where(fn (Builder $c) => $c->whereNotNull('viaje.guia_numero')->orWhereIn('viaje.id', $aceptada));

            return;
        }
        $c->whereNull('viaje.guia_numero')->whereNotIn('viaje.id', $aceptada);
        match ($guia) {
            'SIN_GUIA' => $c->whereNotNull('viaje.guia_excepcion'),
            'SIN_EMITIR' => $c->whereNull('viaje.guia_excepcion')->whereNotIn('viaje.id', $con()->where('estado', '<>', 'ANULADA')),
            default => $c->whereNull('viaje.guia_excepcion')->where(self::suGuia('estado'), '=', $guia),
        };
    }

    /** La última guía, del remitente o del transportista, que no se anuló. */
    private static function suGuia(string $dato): Builder
    {
        return Guia::selectRaw($dato)->whereColumn('guia_remision.viaje_id', 'viaje.id')->where('tipo', '<>', 'POR_EVENTO')->where('estado', '<>', 'ANULADA')->orderByDesc('fecha_emision')->orderByDesc('id')->limit(1);
    }

    public function uno(Usuario $actor, string $id): Viaje
    {
        return $this->todos($actor)->findOrFail($id);
    }

    public function todos(Usuario $actor): Builder
    {
        return Viaje::query()->visiblePara($actor)->select('viaje.*')
            ->selectRaw(self::CLIENTE.' AS cliente_nombre')->addSelect(['origen_local.nombre AS origen_local', 'destino_local.nombre AS destino_local', 'ruta.nombre AS ruta_nombre', 'vehiculo.placa AS vehiculo_placa', 'remolque.placa AS remolque_placa', 'sucursal.nombre AS sucursal_nombre',
                'solicitud_flete.numero AS solicitud_numero', 'cotizacion.numero AS cotizacion_numero', 'tipo_carga.nombre AS carga_nombre', 'autor.nombre AS autor', 'programador.nombre AS programador', 'tercero.razon_social AS tercero_nombre', 'tercero.contacto_nombre AS tercero_contacto', 'tercero.contacto_telefono AS tercero_telefono'])
            ->selectRaw("conductor.nombres || ' ' || conductor.apellidos AS conductor_nombre")
            ->selectRaw("origen.distrito || ', ' || origen.provincia || ', ' || origen.departamento AS origen_distrito, destino.distrito || ', ' || destino.provincia || ', ' || destino.departamento AS destino_distrito")
            ->addSelect(['guia_estado' => self::suGuia('estado'), 'guia_emitida' => self::suGuia("serie || '-' || numero")])
            ->leftJoin('cliente', 'cliente.id', '=', 'viaje.cliente_id')->join('ruta', 'ruta.id', '=', 'viaje.ruta_id')->join('tipo_carga', 'tipo_carga.codigo', '=', 'viaje.tipo_carga')
            ->join('ubigeo AS origen', 'origen.codigo', '=', 'viaje.origen_ubigeo')->join('ubigeo AS destino', 'destino.codigo', '=', 'viaje.destino_ubigeo')
            ->leftJoin('vehiculo', 'vehiculo.id', '=', 'viaje.vehiculo_id')->leftJoin('remolque', 'remolque.id', '=', 'viaje.remolque_id')->leftJoin('conductor', 'conductor.id', '=', 'viaje.conductor_id')
            ->leftJoin('tercero_transportista AS tercero', 'tercero.id', '=', 'viaje.tercero_id')
            ->leftJoin('sucursal AS origen_local', 'origen_local.id', '=', 'viaje.origen_sucursal_id')->leftJoin('sucursal AS destino_local', 'destino_local.id', '=', 'viaje.destino_sucursal_id')
            ->leftJoin('sucursal', 'sucursal.id', '=', 'viaje.sucursal_id')
            ->leftJoin('solicitud_flete', 'solicitud_flete.id', '=', 'viaje.solicitud_id')->leftJoin('cotizacion', 'cotizacion.id', '=', 'solicitud_flete.cotizacion_id')
            ->join('usuario AS autor', 'autor.id', '=', 'viaje.creado_por')->leftJoin('usuario AS programador', 'programador.id', '=', 'viaje.programado_por');
    }
}
