<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Aplicacion\SucursalesDeLaPersona;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Dominio\MotivoDeTraslado;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Tarifario\Dominio\EstadoDeCotizacion;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeRecargos;
use App\Modulos\Viajes\Aplicacion\GestionDeViajes;
use App\Modulos\Viajes\Aplicacion\RevisionDeViaje;
use App\Modulos\Viajes\Dominio\EstadoDeSolicitud;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Dominio\MargenConTercero;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use App\Modulos\Viajes\Infraestructura\ListaDeViajes;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** El peso va en kilos y los importes en céntimos de sol, sin IGV. */
final class ViajeController
{
    public function __construct(
        private readonly GestionDeViajes $gestion, private readonly RevisionDeViaje $revision, private readonly ListaDeViajes $lista, private readonly CatalogoDeTarifas $catalogo,
        private readonly ListaDeRecargos $recargos, private readonly SucursalesDeLaPersona $sucursales, private readonly Permisos $permisos,
    ) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($request->user(), $filtros), $filtros, $this->fila(...));
    }

    /** Para los filtros: solo los clientes y unidades de los viajes que esta persona ve. */
    public function resumen(Request $request): JsonResponse
    {
        $suyos = fn () => Viaje::query()->visiblePara($request->user());

        return $this->datos([
            'clientes' => Cliente::withTrashed()->whereIn('id', $suyos()->select('viaje.cliente_id'))->orderBy('razon_social')->get(['id', 'razon_social'])->map->only(['id', 'razon_social'])->all(),
            'unidades' => Vehiculo::withTrashed()->whereIn('id', $suyos()->whereNotNull('viaje.vehiculo_id')->select('viaje.vehiculo_id'))->orderBy('placa')->get(['id', 'placa'])->map(fn (Vehiculo $v) => ['id' => $v->id, 'placa' => Placa::mostrar($v->placa)])->all(),
            'hay_carga_propia' => $suyos()->where('viaje.carga_propia', true)->exists(),
        ]);
    }

    /** Lo que hace falta para llenar una solicitud o una orden. */
    public function opciones(Request $request, ListaDeConductores $conductores): JsonResponse
    {
        $vigentes = $this->recargos->vigentes(now('America/Lima')->toDateString());
        $unidad = fn (Vehiculo|Remolque $u) => ['id' => $u->id, 'placa' => Placa::mostrar($u->placa), 'tipo' => $u->tipo, 'configuracion' => $u->configuracion, 'carga_util_kg' => $u->carga_util_kg];

        return $this->datos([
            'clientes' => Cliente::where('estado', 'ACTIVO')->orderBy('razon_social')->get(['id', 'razon_social'])->map->only(['id', 'razon_social'])->all(),
            'rutas' => Ruta::with(['origen', 'destino'])->where('estado', 'ACTIVO')->orderBy('nombre')->get()->map(fn (Ruta $r) => $r->only(['id', 'nombre', 'km_reales', 'origen_ubigeo', 'destino_ubigeo']) + ['origen' => $r->origen->completo(), 'destino' => $r->destino->completo()])->all(),
            'cargas' => array_map(fn (string $codigo, string $nombre) => ['codigo' => $codigo, 'nombre' => $nombre], array_keys($this->catalogo->cargas()), $this->catalogo->cargas()),
            'medidas' => array_map(fn (UnidadDeMedida $m) => ['codigo' => $m->value, 'nombre' => $m->nombre(), 'es_peso' => $m->esPeso()], UnidadDeMedida::cases()),
            'vehiculos' => Vehiculo::where('estado', 'ACTIVO')->orderBy('placa')->get()->map($unidad)->all(),
            'remolques' => Remolque::where('estado', 'ACTIVO')->orderBy('placa')->get()->map($unidad)->all(),
            'conductores' => $conductores->activos()->get()->map(fn (Conductor $c) => ['id' => $c->id, 'nombre' => $c->nombreCompleto(), 'licencia' => $c->licencia_categoria])->all(),
            'terceros' => TerceroTransportista::where('estado', 'ACTIVO')->orderBy('razon_social')->get()->map->only(['id', 'razon_social'])->all(),
            'unidades_tercero' => $this->catalogo->unidades(),
            'recargos' => array_values(array_map(fn (object $t) => ['tipo' => $t->codigo, 'nombre' => $t->nombre, 'tipo_carga' => $t->tipo_carga, 'forma' => ($vigentes[$t->codigo] ?? null)?->forma->value, 'valor' => ($vigentes[$t->codigo] ?? null)?->valor()], $this->catalogo->recargos())),
            'sucursales' => $this->sucursales->de($request->user())->map->only(['id', 'nombre'])->all(),
            // Entre locales se mueve carga a cualquiera de la empresa, aunque la persona esté limitada a los suyos.
            'locales' => Sucursal::orderBy('nombre')->get()->map->only(['id', 'nombre', 'direccion', 'codigo_sunat'])->all(),
            'motivos' => array_map(fn (MotivoDeTraslado $m) => ['codigo' => $m->value, 'nombre' => $m->nombre(), 'destinatario' => $m->destinatario()], MotivoDeTraslado::cases()),
            'sucursal_obligatoria' => ! $request->user()->todas_las_sucursales,
        ]);
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $v = $this->lista->uno($request->user(), $id);
        [$veCosto, $veMargen] = [$this->veCosto($request->user()), $this->permisos->tiene($request->user(), Permiso::VerMargenes)];

        return $this->datos($this->fila($v) + $v->only(array_diff(Viaje::DATOS, ['fecha_programada', 'fecha_fin_estimada', 'costo_tercero_centimos'])) + [
            'tercero_contacto' => implode(', ', array_filter([$v->tercero_contacto, $v->tercero_telefono])) ?: null, 'comprobante_tercero' => $v->comprobante_tercero,
            'costo_tercero' => $veCosto ? $v->costo_tercero_centimos : null, 'margen_tercero' => $veMargen && $v->esDeTercero() ? MargenConTercero::de($v->subtotal_centimos, $v->costo_tercero_centimos) : null,
            'motivo' => $v->motivo(), 'origen_local' => $v->origen_local, 'destino_local' => $v->destino_local,
            'solicitud_id' => $v->solicitud_id, 'solicitud' => $v->solicitud_numero === null ? null : EstadoDeSolicitud::numero($v->solicitud_numero), 'cotizacion' => EstadoDeCotizacion::numero($v->cotizacion_numero),
            'km' => $v->km, 'configuracion' => $v->configuracion, 'carga_util_kg' => $v->carga_util_kg, 'carga_util_norma_kg' => $v->carga_util_nominal_kg,
            'origen_distrito' => $v->origen_distrito, 'destino_distrito' => $v->destino_distrito,
            'fin' => $v->fecha_fin_estimada?->toIso8601String(), 'sucursal' => $v->sucursal_nombre,
            'origen_precio' => $v->origen_precio, 'precio_manual' => $v->origen_precio === 'MANUAL' ? $v->flete_centimos : null, 'solo_flete' => $v->flete_centimos, 'recargos' => $v->recargos,
            'se_edita' => $v->estado->seEdita(), 'autor' => $v->autor, 'creada' => $v->created_at->toIso8601String(), 'programador' => $v->programador, 'programada' => $v->programado_en?->toIso8601String(),
        ]);
    }

    /** Qué falta, qué se avisa y cuánto se cobra, mientras se llena. */
    public function revisar(Request $request): JsonResponse
    {
        $actor = $request->user();
        $ids = $request->validate(['viaje_id' => ['nullable', 'uuid'], 'solicitud_id' => ['nullable', 'uuid']]);
        $viaje = isset($ids['viaje_id']) ? Viaje::query()->visiblePara($actor)->findOrFail($ids['viaje_id']) : null;
        $solicitud = match (true) {
            $viaje !== null => $viaje->solicitud,
            isset($ids['solicitud_id']) => SolicitudDeFlete::query()->visiblePara($actor)->findOrFail($ids['solicitud_id']),
            default => null,
        };
        $datos = GestionDeViajes::conSolicitud($this->recibir($request), $solicitud);
        $ruta = Ruta::find($datos['ruta_id']) ?? throw new ErrorDeNegocio('RUTA_NO_DISPONIBLE', 'Esa ruta ya no existe. Elija otra de la lista.', 422, 'ruta_id');
        $r = $this->revision->revisar($actor, $datos, $ruta->km_reales, $solicitud?->cotizacion, $viaje?->id);
        if ($r['precio']['simulacion'] && ! $this->permisos->tiene($actor, Permiso::VerMargenes)) {
            $r['precio']['simulacion']['costo'] = null;
        }
        if (! $this->permisos->tiene($actor, Permiso::VerMargenes)) {
            $r['precio']['margen_tercero'] = null;
        }

        return $this->datos([
            'configuracion' => $r['configuracion'], 'carga_util_kg' => $r['combinacion']?->cargaUtilKg, 'carga_util_norma_kg' => $r['carga_norma'],
            'impedimentos' => $r['impedimentos'], 'avisos' => $r['avisos'], 'no_disponibles' => array_map(fn (array $x) => (object) $x, $r['no_disponibles']), 'precio' => $r['precio'],
        ]);
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->guardar($request, null);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        return $this->guardar($request, $id);
    }

    public function descartar(Request $request, string $id): JsonResponse
    {
        $this->gestion->descartar($id, $request);

        return $this->datos((object) []);
    }

    private function guardar(Request $request, ?string $id): JsonResponse
    {
        $extra = $request->validate(['programar' => ['required', 'boolean'], 'subtotal_centimos' => ['nullable', 'integer'], 'solicitud_id' => ['nullable', 'uuid']]);
        $datos = $this->recibir($request) + ['sucursal_id' => $this->sucursales->elegir($request->user(), $request->string('sucursal_id')->toString() ?: null, 'Elija la sucursal que programa el viaje.')];
        $v = $this->gestion->guardar($id, $datos, $extra['solicitud_id'] ?? null, (bool) $extra['programar'], isset($extra['subtotal_centimos']) ? (int) $extra['subtotal_centimos'] : null, $request);

        return $this->datos(['id' => $v->id, 'numero' => $v->numero], $id === null ? 201 : 200);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $filas = $this->lista->consulta($actor, $this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'viaje', null, $actor->id, despues: ['filas' => $filas->count()], request: $request);
        $hoy = now('America/Lima');
        $veCosto = $this->veCosto($actor);
        $hora = fn ($m) => $m?->setTimezone('America/Lima')->format('d/m/Y H:i');

        return LibroExcel::descargar(
            "ordenes-de-viaje-{$hoy->format('Y-m-d')}.xlsx",
            'Órdenes de viaje',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($filas->count() === 1 ? '1 orden' : "{$filas->count()} órdenes").'. Importes en soles, sin IGV.',
            ['Orden' => 12, 'Cliente' => 38, 'Ruta' => 34, 'Unidad' => 14, 'Carreta' => 14, 'Configuración' => 16, 'Conductor' => 30, 'Transportista' => 34, ...($veCosto ? ['Se le paga' => 16] : []), 'Comprobante' => 16, 'Carga' => 20, 'Declarado' => 20, 'Peso (kg)' => 14, 'Flete' => 16, 'Salida' => 20, 'Fin estimado' => 20, 'Guía' => 14, 'Estado' => 16, 'Sucursal' => 22],
            $filas->map(fn (Viaje $v) => [
                $v->numero ?? 'Borrador', $v->cliente_nombre, $v->ruta_nombre, $v->vehiculo_placa ? Placa::mostrar($v->vehiculo_placa) : null, $v->remolque_placa ? Placa::mostrar($v->remolque_placa) : null, $v->configuracion,
                $v->conductor_nombre, $v->tercero_nombre, ...($veCosto ? [$v->costo_tercero_centimos === null ? null : $v->costo_tercero_centimos / 100] : []), $v->comprobante_tercero, $v->carga_nombre, CargaRecibida::escrita($v->cantidad_declarada, $v->unidad_medida), $v->peso_canonico_kg, $v->subtotal_centimos === null ? null : $v->subtotal_centimos / 100,
                $hora($v->fecha_programada), $hora($v->fecha_fin_estimada), self::guia($v),
                new Marca($v->estado->nombre(), match ($v->estado) {
                    EstadoDeViaje::Descargado, EstadoDeViaje::Cerrado => 'ok', EstadoDeViaje::Incidencia => 'alerta', EstadoDeViaje::Anulado => 'critico', default => 'neutro'
                }),
                $v->sucursal_nombre,
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeViajes::ORDENES)) + [
            'cliente' => ['nullable', $request->query('cliente') === ListaDeViajes::CARGA_PROPIA ? 'string' : 'uuid'],
            'unidad' => ['nullable', 'uuid'],
            'estado' => ['nullable', Rule::enum(EstadoDeViaje::class)],
            'modalidad' => ['nullable', Rule::in(['PROPIO', 'TERCERIZADO'])],
            'guia' => ['nullable', Rule::in(['CON_GUIA', 'PENDIENTE_ENVIO', 'RECHAZADA', 'SIN_EMITIR', 'SIN_GUIA'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    /** Lo que falta llega vacío: un borrador se guarda a medias y al programar se exige completo. */
    private function recibir(Request $request): array
    {
        $datos = $request->validate(['cliente_id' => ['nullable', 'exclude_if:carga_propia,true', 'required', 'uuid']] + CargaRecibida::reglas($this->catalogo) + [
            'carga_propia' => ['nullable', 'boolean'],
            'motivo_traslado' => ['nullable', Rule::enum(MotivoDeTraslado::class)],
            'motivo_detalle' => ['nullable', 'string', 'max:100'],
            'origen_sucursal_id' => ['nullable', 'uuid'],
            'destino_sucursal_id' => ['nullable', 'uuid', 'different:origen_sucursal_id'],
            'vuelve_vacio' => ['nullable', 'boolean'],
            'salida' => ['nullable', 'date_format:Y-m-d\TH:i', 'before:+2 years'],
            'fin' => ['nullable', 'date_format:Y-m-d\TH:i', 'before:+3 years'],
            'vehiculo_id' => ['nullable', 'uuid'],
            'remolque_id' => ['nullable', 'uuid'],
            'conductor_id' => ['nullable', 'uuid'],
            'modalidad_servicio' => ['nullable', Rule::in(['PROPIO', 'TERCERIZADO'])],
            'tercero_id' => ['nullable', 'uuid'],
            'unidad_tercero' => ['nullable', 'string', Rule::in($this->catalogo->unidades())],
            'costo_tercero_centimos' => ['nullable', ...TerceroController::COSTO],
            'precio_centimos' => ['nullable', 'integer', 'between:1,100000000'],
            'recargos' => ['nullable', 'array', 'max:20'],
            'recargos.*.tipo' => ['required', 'string', 'distinct', Rule::in(array_keys($this->catalogo->recargos()))],
            'recargos.*.horas' => ['nullable', 'integer', 'between:1,999'],
        ] + PartesRecibidas::reglas(), CargaRecibida::MENSAJES + PartesRecibidas::MENSAJES + [
            'salida.*' => 'Elija el día y la hora de salida, dentro de los próximos dos años.',
            'fin.*' => 'Elija el día y la hora en que termina.',
            'motivo_traslado.*' => 'Elija el motivo de la lista.',
            'destino_sucursal_id.different' => 'Elija otro local: es el mismo del que sale.',
            'unidad_tercero.*' => 'Elija el tipo de unidad de la lista.',
            'costo_tercero_centimos.*' => TerceroController::COSTO_MAL,
            'precio_centimos.*' => 'Escriba el precio en soles, entre 0.01 y 1,000,000.',
            'recargos.*.horas.*' => 'Escriba las horas en números enteros, entre 1 y 999.',
        ], CargaRecibida::NOMBRES + PartesRecibidas::NOMBRES + ['motivo_detalle' => 'el motivo']);

        // Lo que no es de su modalidad se deja vacío, aunque la pantalla lo haya enviado.
        $esPropia = (bool) ($datos['carga_propia'] ?? false);
        $motivo = $esPropia ? MotivoDeTraslado::tryFrom($datos['motivo_traslado'] ?? '') : null;
        $local = fn (string $campo) => $motivo === MotivoDeTraslado::EntreLocales ? $datos[$campo] ?? null : null;
        $esDeTercero = ! $esPropia && ($datos['modalidad_servicio'] ?? 'PROPIO') === 'TERCERIZADO';
        $propio = fn (string $campo) => $esDeTercero ? null : $datos[$campo] ?? null;
        $ajeno = fn (string $campo) => $esDeTercero ? $datos[$campo] ?? null : null;

        $carga = CargaRecibida::ordenar(['cliente_id' => $esPropia ? null : $datos['cliente_id']] + $datos);

        return $carga + PartesRecibidas::ordenar($datos, $carga, $esPropia, $motivo) + [
            'carga_propia' => $esPropia, 'motivo_traslado' => $motivo, 'motivo_detalle' => $motivo === MotivoDeTraslado::Otros ? trim($datos['motivo_detalle'] ?? '') ?: null : null,
            'origen_sucursal_id' => $local('origen_sucursal_id'), 'destino_sucursal_id' => $local('destino_sucursal_id'),
            'modalidad_servicio' => $esDeTercero ? 'TERCERIZADO' : 'PROPIO', 'tercero_id' => $ajeno('tercero_id'), 'unidad_tercero' => $ajeno('unidad_tercero'),
            'costo_tercero_centimos' => ($costo = $ajeno('costo_tercero_centimos')) === null ? null : (int) $costo,
            'vuelve_vacio' => (bool) $propio('vuelve_vacio'),
            'fecha_programada' => RevisionDeViaje::momento($datos['salida'] ?? null), 'fecha_fin_estimada' => RevisionDeViaje::momento($datos['fin'] ?? null),
            'vehiculo_id' => $propio('vehiculo_id'), 'remolque_id' => $propio('remolque_id'), 'conductor_id' => $propio('conductor_id'),
            'precio_centimos' => ! $esPropia && isset($datos['precio_centimos']) ? (int) $datos['precio_centimos'] : null,
            'recargos' => array_map(fn (array $r) => ['tipo' => $r['tipo'], 'horas' => isset($r['horas']) ? (int) $r['horas'] : null], array_values($esPropia ? [] : $datos['recargos'] ?? [])),
        ];
    }

    private function fila(Viaje $v): array
    {
        return [
            'id' => $v->id, 'numero' => $v->numero, 'estado' => $v->estado->value, 'cliente' => $v->cliente_nombre, 'ruta' => $v->ruta_nombre,
            'unidad' => $v->vehiculo_placa ? Placa::mostrar($v->vehiculo_placa) : null, 'carreta' => $v->remolque_placa ? Placa::mostrar($v->remolque_placa) : null, 'conductor' => $v->conductor_nombre, 'tercero' => $v->tercero_nombre, 'es_de_tercero' => $v->esDeTercero(),
            'carga' => $v->carga_nombre, 'declarado' => CargaRecibida::escrita($v->cantidad_declarada, $v->unidad_medida), 'peso_kg' => $v->peso_canonico_kg, 'subtotal' => $v->subtotal_centimos,
            'guia' => self::guia($v), 'salida' => $v->fecha_programada?->toIso8601String(), 'fuera_de_tarifario' => $v->origen_precio === 'MANUAL',
        ];
    }

    /** Cuánto se le paga a un tercero lo sabe quien lo pacta y quien ve márgenes. */
    private function veCosto(Usuario $actor): bool
    {
        return $this->permisos->tiene($actor, Permiso::ProgramarViajes) || $this->permisos->tiene($actor, Permiso::VerMargenes);
    }

    private static function guia(Viaje $v): ?string
    {
        return $v->guia_numero ?? match (true) {
            $v->numero === null, $v->estado === EstadoDeViaje::Anulado => null,
            $v->guia_estado === 'ACEPTADA' => $v->guia_emitida,
            $v->guia_excepcion !== null => 'Sin guía',
            $v->guia_estado === 'PENDIENTE_ENVIO' => 'En espera',
            $v->guia_estado === 'RECHAZADA' => 'Rechazada',
            default => 'Sin emitir',
        };
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
