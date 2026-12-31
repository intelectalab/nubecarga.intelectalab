<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Tenant;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Guias\Dominio\DocumentoRelacionado;
use App\Modulos\Guias\Dominio\MotivoDeTraslado;
use App\Modulos\Guias\Dominio\RequisitosDeLaGuia;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ubigeo;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;

/** Arma la guía con lo que ya tiene la orden: la persona revisa, no escribe (doc 21). La del transportista, o la del remitente si la carga es de la empresa. */
final class ArmadoDeGuia
{
    public function __construct(private readonly ListaDeConductores $conductores) {}

    /** @return array{tipo: string, contenido: array<string, mixed>, faltan: list<string>, avisos: list<string>, huella: string} */
    public function de(Viaje $v): array
    {
        $empresa = Tenant::findOrFail($v->tenant_id);
        $cliente = $v->carga_propia ? null : Cliente::withTrashed()->findOrFail($v->cliente_id);
        $vehiculo = Vehiculo::withTrashed()->findOrFail($v->vehiculo_id);
        $remolque = $v->remolque_id === null ? null : Remolque::withTrashed()->findOrFail($v->remolque_id);
        $conductor = $this->conductores->buscar($v->conductor_id);
        $parte = fn (string $que) => match ($v->{$que}) {
            'CLIENTE' => ['tipo_documento' => $cliente->tipo_documento, 'numero_documento' => $cliente->numero_documento, 'nombre' => $cliente->razon_social],
            'EMPRESA' => ['tipo_documento' => 'RUC', 'numero_documento' => $empresa->ruc, 'nombre' => $empresa->razon_social],
            'OTRO' => ['tipo_documento' => $v->{"{$que}_tipo_documento"}, 'numero_documento' => $v->{"{$que}_numero_documento"}, 'nombre' => $v->{"{$que}_nombre"}],
            default => null,
        };
        $lugar = fn (string $que) => ['direccion' => $v->{"{$que}_direccion"}, 'ubigeo' => $v->{"{$que}_ubigeo"}, 'distrito' => Ubigeo::findOrFail($v->{"{$que}_ubigeo"})->completo()]
            + ($v->motivo_traslado === MotivoDeTraslado::EntreLocales ? ['local' => ($local = $v->{"{$que}_sucursal_id"} === null ? null : Sucursal::withTrashed()->findOrFail($v->{"{$que}_sucursal_id"}))?->nombre, 'codigo' => $local?->codigo_sunat] : []);

        // Ya en camino es otra guía para seguir el traslado: empieza ahora, no cuando salió.
        $enCamino = $v->estado->vaEnCamino();
        $inicio = ($enCamino ? now() : $v->fecha_programada)->utc()->toIso8601String();

        $contenido = [
            'orden' => $v->numero,
            ...($v->carga_propia ? ['motivo' => $v->motivo_traslado === null ? null : ['codigo' => $v->motivo_traslado->value, 'nombre' => $v->motivo_traslado->nombre(), 'detalle' => $v->motivo_detalle],
                'proveedor' => $v->proveedor_nombre === null ? null : ['tipo_documento' => $v->proveedor_tipo_documento, 'numero_documento' => $v->proveedor_numero_documento, 'nombre' => $v->proveedor_nombre]] : []),
            // En transporte privado no hay transportista: la empresa lleva lo suyo.
            'transportista' => $v->carga_propia ? null : ['ruc' => $empresa->ruc, 'nombre' => $empresa->razon_social, 'registro_mtc' => DatosDocumento::value('registro_mtc')],
            'remitente' => $parte('remitente'), 'destinatario' => $parte('destinatario'),
            'pagador' => $cliente === null || $v->remitente === 'CLIENTE' ? null : ['tipo_documento' => $cliente->tipo_documento, 'numero_documento' => $cliente->numero_documento, 'nombre' => $cliente->razon_social],
            'documentos' => array_map(fn (array $d) => ['tipo' => $d['tipo'], 'nombre' => DocumentoRelacionado::from($d['tipo'])->nombre(), 'numero' => $d['numero']], $v->documentos_relacionados ?? []),
            'remitente_sin_guia' => (bool) $v->remitente_sin_guia,
            'partida' => $lugar('origen'), 'llegada' => $lugar('destino'),
            'inicio' => $inicio,
            'vehiculo' => self::unidad($vehiculo, $remolque, $v->carga_propia) + ['configuracion' => $v->configuracion],
            'conductor' => [
                'nombre' => $conductor->nombreCompleto(), 'tipo_documento' => $conductor->tipo_documento, 'numero_documento' => $conductor->numero_documento,
                'licencia' => $conductor->licencia_numero, 'categoria' => $conductor->licencia_categoria,
            ],
            'carga' => ['descripcion' => $v->descripcion_carga, 'peso_kg' => $v->peso_canonico_kg, 'bultos' => $v->bultos],
        ];

        return [
            'tipo' => $v->tipoDeGuia(), 'contenido' => $contenido,
            'faltan' => RequisitosDeLaGuia::faltan($contenido, $enCamino ? null : $v->fecha_programada->setTimezone('America/Lima')->toDateString(), now('America/Lima')->toDateString()),
            'avisos' => RequisitosDeLaGuia::avisos($contenido),
            'huella' => hash('sha256', json_encode(($enCamino ? ['inicio' => null] : []) + $contenido, JSON_THROW_ON_ERROR)),
        ];
    }

    /** Placas y habilitaciones del MTC, que se leen de los documentos de cada unidad. Con carga propia no van: son del transporte para terceros. */
    public static function unidad(Vehiculo $vehiculo, ?Remolque $remolque, bool $cargaPropia): array
    {
        if ($cargaPropia) {
            return ['placa' => Placa::mostrar($vehiculo->placa), 'carreta' => $remolque === null ? null : Placa::mostrar($remolque->placa)];
        }
        $habilitacion = fn (string $entidad, string $id) => DocumentoAdjunto::where('entidad', $entidad)->where('entidad_id', $id)->where('tipo', 'HABILITACION')->whereNull('archivado_en')->orderByDesc('id')->value('numero');

        return [
            'placa' => Placa::mostrar($vehiculo->placa), 'habilitacion' => $habilitacion('vehiculo', $vehiculo->id),
            'carreta' => $remolque === null ? null : Placa::mostrar($remolque->placa), 'habilitacion_carreta' => $remolque === null ? null : $habilitacion('remolque', $remolque->id),
        ];
    }
}
