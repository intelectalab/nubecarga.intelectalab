<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\Dia;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Aplicacion\SucursalesDeLaPersona;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Tarifario\Dominio\EstadoDeCotizacion;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Viajes\Aplicacion\GestionDeSolicitudes;
use App\Modulos\Viajes\Dominio\EstadoDeSolicitud;
use App\Modulos\Viajes\Infraestructura\ListaDeSolicitudes;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** El peso va en kilos y los importes en céntimos de sol, sin IGV. */
final class SolicitudController
{
    public function __construct(
        private readonly GestionDeSolicitudes $gestion, private readonly ListaDeSolicitudes $lista, private readonly CatalogoDeTarifas $catalogo, private readonly SucursalesDeLaPersona $sucursales,
    ) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);
        $visibles = null;

        return Lista::responder($this->lista->consulta($request->user(), $filtros), $filtros, function (SolicitudDeFlete $s) use ($request, &$visibles): array {
            $visibles ??= Viaje::query()->visiblePara($request->user())->whereNotNull('solicitud_id')->pluck('id', 'id');

            return $this->fila($s, isset($visibles[$s->viaje_id]));
        });
    }

    /** Para el filtro: solo los clientes de las que esta persona ve. */
    public function resumen(Request $request): JsonResponse
    {
        $suyas = fn () => SolicitudDeFlete::query()->visiblePara($request->user());

        return $this->datos([
            'pendientes' => $suyas()->where('estado', 'PENDIENTE')->count(),
            'clientes' => Cliente::withTrashed()->whereIn('id', $suyas()->select('solicitud_flete.cliente_id'))->orderBy('razon_social')->get(['id', 'razon_social'])->map->only(['id', 'razon_social'])->all(),
        ]);
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $s = $this->lista->una($request->user(), $id);
        $ve = $s->viaje_id !== null && Viaje::query()->visiblePara($request->user())->whereKey($s->viaje_id)->exists();

        return $this->datos($this->fila($s, $ve) + $s->only([...array_diff(SolicitudDeFlete::DATOS, ['fecha_requerida'])]) + [
            'cotizacion' => EstadoDeCotizacion::numero($s->cotizacion_numero), 'cotizacion_subtotal' => $s->cotizacion_subtotal === null ? null : (int) $s->cotizacion_subtotal,
            'origen_distrito' => $s->origen_distrito, 'destino_distrito' => $s->destino_distrito,
            'motivo_anulacion' => $s->motivo_anulacion, 'autor' => $s->autor, 'creada' => $s->created_at->toIso8601String(),
        ]);
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->respuestaCorta($this->gestion->guardar(null, $this->recibir($request), $request), 201);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        return $this->respuestaCorta($this->gestion->guardar($id, $this->recibir($request), $request), 200);
    }

    public function desdeCotizacion(Request $request): JsonResponse
    {
        $datos = $request->validate(['cotizacion_id' => ['required', 'uuid'], 'fecha_requerida' => $this->reglaDeFecha()], $this->mensajesDeFecha(), CargaRecibida::NOMBRES);

        return $this->respuestaCorta($this->gestion->desdeCotizacion($datos['cotizacion_id'], $datos['fecha_requerida'], $request), 201);
    }

    public function anular(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escriba por qué se anula.'], CargaRecibida::NOMBRES);
        $this->gestion->anular($id, trim($datos['motivo']), $request);

        return $this->datos((object) []);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $filas = $this->lista->consulta($actor, $this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'solicitud_flete', null, $actor->id, despues: ['filas' => $filas->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "solicitudes-{$hoy->format('Y-m-d')}.xlsx",
            'Solicitudes de flete',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($filas->count() === 1 ? '1 solicitud' : "{$filas->count()} solicitudes").'.',
            ['Solicitud' => 14, 'Cliente' => 38, 'Ruta' => 34, 'Se recoge en' => 44, 'Se entrega en' => 44, 'Carga' => 20, 'Descripción' => 34, 'Declarado' => 20, 'Peso (kg)' => 14, 'La necesita' => 14, 'Estado' => 16, 'Cotización' => 14, 'Sucursal' => 22, 'Registrada por' => 26],
            $filas->map(fn (SolicitudDeFlete $s) => [
                $s->nombre(), $s->cliente_nombre, $s->ruta_nombre, implode(', ', array_filter([$s->origen_direccion, $s->origen_distrito])), implode(', ', array_filter([$s->destino_direccion, $s->destino_distrito])),
                $s->carga_nombre, $s->descripcion_carga, CargaRecibida::escrita($s->cantidad_declarada, $s->unidad_medida), $s->peso_canonico_kg, new Dia(CarbonImmutable::parse($s->fecha_requerida)),
                new Marca($s->estado->nombre(), match ($s->estado) {
                    EstadoDeSolicitud::Pendiente => 'alerta', EstadoDeSolicitud::Atendida => 'ok', EstadoDeSolicitud::Anulada => 'neutro'
                }),
                EstadoDeCotizacion::numero($s->cotizacion_numero), $s->sucursal_nombre, $s->autor,
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeSolicitudes::ORDENES)) + [
            'cliente' => ['nullable', 'uuid'],
            'estado' => ['nullable', Rule::enum(EstadoDeSolicitud::class)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    private function recibir(Request $request): array
    {
        $datos = $request->validate(CargaRecibida::reglas($this->catalogo) + ['fecha_requerida' => $this->reglaDeFecha()], CargaRecibida::MENSAJES + $this->mensajesDeFecha(), CargaRecibida::NOMBRES);

        return CargaRecibida::ordenar($datos) + ['fecha_requerida' => $datos['fecha_requerida'], 'sucursal_id' => $this->sucursales->elegir($request->user(), $datos['sucursal_id'] ?? null, 'Elija la sucursal que atiende el pedido.')];
    }

    private function reglaDeFecha(): array
    {
        $hoy = now('America/Lima');

        return ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy->toDateString(), 'before_or_equal:'.$hoy->addYear()->toDateString()];
    }

    private function mensajesDeFecha(): array
    {
        return [
            'fecha_requerida.required' => 'Elija para cuándo lo necesita.', 'fecha_requerida.after_or_equal' => 'La fecha en que lo necesita no puede haber pasado.',
            'fecha_requerida.before_or_equal' => 'Elija una fecha dentro de un año.',
        ];
    }

    /** @param bool $veOrden si la orden es de otra sucursal, solo se sabe que existe */
    private function fila(SolicitudDeFlete $s, bool $veOrden): array
    {
        return [
            'id' => $s->id, 'numero' => $s->nombre(), 'estado' => $s->estado->value, 'cliente' => $s->cliente_nombre, 'ruta' => $s->ruta_nombre, 'carga' => $s->carga_nombre,
            'declarado' => CargaRecibida::escrita($s->cantidad_declarada, $s->unidad_medida), 'peso_kg' => $s->peso_canonico_kg, 'fecha_requerida' => $s->fecha_requerida,
            'atrasada' => $s->estado === EstadoDeSolicitud::Pendiente && $s->fecha_requerida < now('America/Lima')->toDateString(),
            'orden' => $veOrden ? ['id' => $s->viaje_id, 'numero' => $s->viaje_numero] : null, 'sucursal' => $s->sucursal_nombre,
        ];
    }

    private function respuestaCorta(SolicitudDeFlete $s, int $estado): JsonResponse
    {
        return $this->datos(['id' => $s->id, 'numero' => $s->nombre()], $estado);
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
