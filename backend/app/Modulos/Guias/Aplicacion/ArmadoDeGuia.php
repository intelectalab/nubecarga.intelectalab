<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Modulos\Acceso\Infraestructura\Modelos\Tenant;
use App\Modulos\Guias\Dominio\RequisitosDeLaGuia;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ubigeo;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;

/** Arma la guía del transportista con lo que ya tiene la orden: la persona revisa, no escribe (doc 21). */
final class ArmadoDeGuia
{
    public function __construct(private readonly ListaDeConductores $conductores) {}

    /** @return array{contenido: array<string, mixed>, faltan: list<string>, avisos: list<string>, huella: string} */
    public function de(Viaje $v): array
    {
        $empresa = Tenant::findOrFail($v->tenant_id);
        $cliente = Cliente::withTrashed()->findOrFail($v->cliente_id);
        $vehiculo = Vehiculo::withTrashed()->findOrFail($v->vehiculo_id);
        $remolque = $v->remolque_id === null ? null : Remolque::withTrashed()->findOrFail($v->remolque_id);
        $conductor = $this->conductores->buscar($v->conductor_id);
        $parte = fn (string $que) => match ($v->{$que}) {
            'CLIENTE' => ['tipo_documento' => $cliente->tipo_documento, 'numero_documento' => $cliente->numero_documento, 'nombre' => $cliente->razon_social],
            'OTRO' => ['tipo_documento' => $v->{"{$que}_tipo_documento"}, 'numero_documento' => $v->{"{$que}_numero_documento"}, 'nombre' => $v->{"{$que}_nombre"}],
            default => null,
        };
        $lugar = fn (string $que) => ['direccion' => $v->{"{$que}_direccion"}, 'ubigeo' => $v->{"{$que}_ubigeo"}, 'distrito' => Ubigeo::findOrFail($v->{"{$que}_ubigeo"})->completo()];

        $contenido = [
            'orden' => $v->numero,
            'transportista' => ['ruc' => $empresa->ruc, 'nombre' => $empresa->razon_social],
            'remitente' => $parte('remitente'), 'destinatario' => $parte('destinatario'),
            'partida' => $lugar('origen'), 'llegada' => $lugar('destino'),
            'inicio' => $v->fecha_programada->utc()->toIso8601String(),
            'vehiculo' => ['placa' => Placa::mostrar($vehiculo->placa), 'carreta' => $remolque === null ? null : Placa::mostrar($remolque->placa), 'configuracion' => $v->configuracion],
            'conductor' => [
                'nombre' => $conductor->nombreCompleto(), 'tipo_documento' => $conductor->tipo_documento, 'numero_documento' => $conductor->numero_documento,
                'licencia' => $conductor->licencia_numero, 'categoria' => $conductor->licencia_categoria,
            ],
            'carga' => ['descripcion' => $v->descripcion_carga, 'peso_kg' => $v->peso_canonico_kg, 'bultos' => $v->bultos],
        ];

        return [
            'contenido' => $contenido,
            'faltan' => RequisitosDeLaGuia::faltan($contenido, $v->fecha_programada->setTimezone('America/Lima')->toDateString(), now('America/Lima')->toDateString()),
            'avisos' => RequisitosDeLaGuia::avisos($contenido),
            'huella' => hash('sha256', json_encode($contenido, JSON_THROW_ON_ERROR)),
        ];
    }
}
