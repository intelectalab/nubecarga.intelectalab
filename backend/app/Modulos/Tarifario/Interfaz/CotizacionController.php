<?php

namespace App\Modulos\Tarifario\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\Dia;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Aplicacion\ArmadoDeCotizacion;
use App\Modulos\Tarifario\Aplicacion\GestionDeCotizaciones;
use App\Modulos\Tarifario\Dominio\EstadoDeCotizacion;
use App\Modulos\Tarifario\Dominio\MotivoDeRechazo;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeCotizaciones;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use App\Modulos\Tarifario\Infraestructura\Modelos\EnvioDeCotizacion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Los importes van en céntimos de sol. El costo y el margen solo salen para quien puede ver márgenes. */
final class CotizacionController
{
    private const NOMBRES = [
        'cliente_id' => 'el cliente', 'ruta_id' => 'la ruta', 'unidad' => 'el tipo de unidad', 'tipo_carga' => 'el tipo de carga', 'detalle_carga' => 'el detalle de la carga',
        'condiciones' => 'las condiciones', 'valida_hasta' => 'la fecha de validez', 'motivo_bajo_costo' => 'el motivo', 'recargos.*.tipo' => 'el recargo', 'sucursal_id' => 'la sucursal',
        'para' => 'el correo del cliente', 'copia' => 'el correo de copia', 'mensaje' => 'el mensaje', 'motivo' => 'el motivo',
    ];

    public function __construct(
        private readonly GestionDeCotizaciones $gestion, private readonly ListaDeCotizaciones $lista, private readonly ArmadoDeCotizacion $armado,
        private readonly CatalogoDeTarifas $catalogo, private readonly Permisos $permisos,
    ) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($request->user(), $filtros), $filtros, $this->fila(...));
    }

    public function resumen(Request $request): JsonResponse
    {
        $actor = $request->user();

        return $this->datos($this->lista->resumen($actor) + [
            // Para el filtro: solo los clientes de las cotizaciones que esta persona ve.
            'clientes' => Cliente::withTrashed()->whereIn('id', Cotizacion::query()->visiblePara($actor)->select('cotizacion.cliente_id'))->orderBy('razon_social')->get(['id', 'razon_social'])->map->only(['id', 'razon_social'])->all(),
            'unidades' => Cotizacion::query()->visiblePara($actor)->distinct()->orderBy('unidad')->pluck('unidad')->all(),
        ]);
    }

    /** Lo que hace falta para llenar una cotización. */
    public function opciones(Request $request): JsonResponse
    {
        $propios = DatosDocumento::first();

        return $this->datos([
            'clientes' => Cliente::where('estado', 'ACTIVO')->orderBy('razon_social')->get(['id', 'razon_social'])->map->only(['id', 'razon_social'])->all(),
            'rutas' => Ruta::where('estado', 'ACTIVO')->orderBy('nombre')->get(['id', 'nombre', 'km_reales'])->map->only(['id', 'nombre', 'km_reales'])->all(),
            'unidades' => $this->catalogo->unidades(),
            'cargas' => array_map(fn (string $codigo, string $nombre) => ['codigo' => $codigo, 'nombre' => $nombre], array_keys($this->catalogo->cargas()), $this->catalogo->cargas()),
            'sucursales' => $this->sucursales($request->user())->map->only(['id', 'nombre'])->all(),
            'sucursal_obligatoria' => ! $request->user()->todas_las_sucursales,
            'condiciones' => $propios?->condiciones,
            'valida_hasta' => now('America/Lima')->addDays(EstadoDeCotizacion::DIAS_DE_VALIDEZ)->toDateString(),
            // Para avisar al administrador que el PDF saldría sin logo ni dirección.
            'faltan_datos' => $propios?->logo_s3 === null || $propios->direccion === null,
        ]);
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $c = $this->lista->una($request->user(), $id);
        $vista = EstadoDeCotizacion::from($c->vista);
        $veCosto = $this->permisos->tiene($request->user(), Permiso::VerMargenes);
        $documento = $c->documento ?? $this->armado->contenido($c, $request->user());

        return $this->datos($this->fila($c) + $c->only(['peso_kg', 'cantidad', 'detalle_carga', 'vuelve_vacio', 'condiciones', 'motivo_bajo_costo', 'sucursal_id', 'km']) + [
            'cliente_id' => $c->cliente_id, 'ruta_id' => $c->ruta_id, 'tipo_carga' => $c->tipo_carga, 'carga' => $documento['carga'],
            'precio_manual' => $c->tarifa_id === null ? $c->flete_centimos : null,
            'recargos' => array_map(fn (array $r) => ['tipo' => $r['tipo'], 'horas' => $r['horas']], $c->recargos),
            'lineas' => $documento['lineas'], 'igv' => $c->igv_centimos, 'porcentaje_igv' => $c->porcentaje_igv, 'total' => $c->total_centimos,
            'atencion' => $documento['cliente']['atencion'], 'cliente_correo' => $c->cliente_correo,
            'bajo_costo' => $c->costo_centimos !== null && $c->subtotal_centimos < $c->costo_centimos,
            'costo' => $veCosto && $c->costo_centimos !== null ? ['monto' => $c->costo_centimos, 'margen' => $c->subtotal_centimos - $c->costo_centimos, 'porcentaje' => round(($c->subtotal_centimos - $c->costo_centimos) * 100 / $c->subtotal_centimos, 1)] : null,
            'impide_aceptar' => $vista->impideAceptar(), 'impide_rechazar' => $vista->impideRechazar(), 'impide_enviar' => $vista->impideEnviar(),
            'emisor' => $c->emisor, 'emitida' => $c->emitida_en?->toIso8601String(),
            'respondio' => $c->respondio, 'respondida' => $c->respondida_en?->toIso8601String(),
            'envios' => EnvioDeCotizacion::with('autor')->where('cotizacion_id', $c->id)->orderBy('created_at')->orderBy('id')->get()->map(fn (EnvioDeCotizacion $e) => $e->only(['id', 'para', 'copia', 'estado']) + [
                'autor' => $e->autor?->nombre ?? 'Otra persona', 'fecha' => ($e->enviado_en ?? $e->created_at)->toIso8601String(),
            ])->all(),
        ]);
    }

    /** La cuenta mientras se llena, con las mismas reglas con que se guarda. */
    public function revisar(Request $request): JsonResponse
    {
        $datos = $this->recibir($request, false);
        $ruta = Ruta::where('estado', 'ACTIVO')->find($datos['ruta_id']) ?? throw new ErrorDeNegocio('RUTA_NO_DISPONIBLE', 'Esa ruta no existe o está inactiva. Elija otra de la lista.', 422, 'ruta_id');
        $r = $this->gestion->calcular($datos, $ruta->km_reales);
        if (! $this->permisos->tiene($request->user(), Permiso::VerMargenes)) {
            $r['costo'] = null;
        }

        return $this->datos($r + ['km' => $ruta->km_reales]);
    }

    public function vistaPrevia(Request $request): Response
    {
        return $this->pdf($this->gestion->vistaPrevia($this->recibir($request), $request->user()), 'borrador.pdf');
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
        $extra = $request->validate(['emitir' => ['required', 'boolean'], 'total_centimos' => ['nullable', 'integer']]);
        $c = $this->gestion->guardar($id, $this->recibir($request), (bool) $extra['emitir'], isset($extra['total_centimos']) ? (int) $extra['total_centimos'] : null, $request);

        return $this->datos(['id' => $c->id, 'numero' => EstadoDeCotizacion::numero($c->numero)], $id === null ? 201 : 200);
    }

    public function descargar(Request $request, string $id): Response
    {
        $c = $this->lista->una($request->user(), $id);

        return $this->pdf($this->armado->pdf($c, $request->user()), ArmadoDeCotizacion::archivo($c));
    }

    public function enviar(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate([
            'para' => ['bail', 'required', 'string', 'max:254', 'email:rfc,filter'],
            'copia' => ['bail', 'nullable', 'string', 'max:254', 'email:rfc,filter'],
            'mensaje' => ['required', 'string', 'max:2000'],
        ], [
            'para.*' => 'Escriba un correo válido, por ejemplo compras@empresa.pe.',
            'copia.*' => 'Escriba un correo válido, por ejemplo compras@empresa.pe.',
        ], self::NOMBRES);
        $this->gestion->enviar($id, ['para' => $datos['para'], 'copia' => $datos['copia'] ?? null, 'mensaje' => $datos['mensaje']], $request);

        return $this->datos((object) [], 202);
    }

    public function aceptar(Request $request, string $id): JsonResponse
    {
        $this->gestion->aceptar($id, $request);

        return $this->datos((object) []);
    }

    public function rechazar(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', Rule::enum(MotivoDeRechazo::class)]], ['motivo.*' => 'Elija por qué no aceptó.']);
        $this->gestion->rechazar($id, MotivoDeRechazo::from($datos['motivo']), $request);

        return $this->datos((object) []);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $filas = $this->lista->consulta($actor, $this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'cotizacion', null, $actor->id, despues: ['filas' => $filas->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "cotizaciones-{$hoy->format('Y-m-d')}.xlsx",
            'Cotizaciones',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($filas->count() === 1 ? '1 cotización' : "{$filas->count()} cotizaciones").'. Importes en soles.',
            ['Cotización' => 16, 'Cliente' => 38, 'Ruta' => 34, 'Unidad' => 12, 'Carga' => 20, 'Sin IGV' => 16, 'IGV' => 14, 'Total' => 16, 'Emitida' => 14, 'Vence' => 14, 'Estado' => 22, 'Motivo del rechazo' => 20, 'Precio' => 22, 'Sucursal' => 22, 'Preparada por' => 26],
            $filas->map(function (Cotizacion $c): array {
                $vista = EstadoDeCotizacion::from($c->vista);

                return [
                    $c->nombre(), $c->cliente_nombre, $c->ruta_nombre, $c->unidad, $this->catalogo->cargas()[$c->tipo_carga], $c->subtotal_centimos / 100, $c->igv_centimos / 100, $c->total_centimos / 100,
                    new Dia($c->emitida_en === null ? null : CarbonImmutable::parse($c->emitida_en->setTimezone('America/Lima')->toDateString())), new Dia(CarbonImmutable::parse($c->valida_hasta)),
                    new Marca($vista->nombre(), match ($vista) {
                        EstadoDeCotizacion::Aceptada => 'ok', EstadoDeCotizacion::Vencida => 'alerta', EstadoDeCotizacion::Rechazada => 'critico', default => 'neutro'
                    }),
                    $c->motivo_rechazo?->nombre(), $c->tarifa_id === null ? 'Fuera de tarifario' : 'De la tarifa', $c->sucursal_nombre, $c->emisor ?? $c->autor,
                ];
            }),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeCotizaciones::ORDENES)) + [
            'cliente' => ['nullable', 'uuid'],
            'unidad' => ['nullable', 'string', 'max:12'],
            'estado' => ['nullable', Rule::in([...array_column(EstadoDeCotizacion::cases(), 'value'), 'POR_VENCER'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    /** @param bool $completo sin esto solo se revisa lo que cambia la cuenta */
    private function recibir(Request $request, bool $completo = true): array
    {
        $datos = $request->validate([
            'ruta_id' => ['required', 'uuid'],
            'cliente_id' => [$completo ? 'required' : 'nullable', 'uuid'],
            'unidad' => ['required', 'string', Rule::in($this->catalogo->unidades())],
            'tipo_carga' => ['required', 'string', Rule::in(array_keys($this->catalogo->cargas()))],
            'peso_kg' => ['nullable', 'integer', 'between:1,100000'],
            'cantidad' => ['nullable', 'integer', 'between:1,100000'],
            'precio_centimos' => ['nullable', 'integer', 'between:1,100000000'],
            'vuelve_vacio' => ['nullable', 'boolean'],
            'recargos' => ['nullable', 'array', 'max:20'],
            'recargos.*.tipo' => ['required', 'string', 'distinct', Rule::in(array_keys($this->catalogo->recargos()))],
            'recargos.*.horas' => ['nullable', 'integer', 'between:1,999'],
        ] + ($completo ? [
            'sucursal_id' => ['nullable', 'uuid'],
            'detalle_carga' => ['nullable', 'string', 'max:300'],
            'condiciones' => ['nullable', 'string', 'max:2000'],
            'motivo_bajo_costo' => ['nullable', 'string', 'max:300'],
            'valida_hasta' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.ListaDeTarifas::hoy(), 'before_or_equal:'.now('America/Lima')->addYear()->toDateString()],
        ] : []), [
            'peso_kg.*' => 'Escriba el peso en toneladas, hasta 100.',
            'cantidad.*' => 'Escriba una cantidad mayor que cero, hasta 100,000.',
            'precio_centimos.*' => 'Escriba el precio en soles, entre 0.01 y 1,000,000.',
            'recargos.*.horas.*' => 'Escriba las horas en números enteros, entre 1 y 999.',
            'valida_hasta.after_or_equal' => 'La cotización debe valer por lo menos hasta hoy.',
            'valida_hasta.before_or_equal' => 'La cotización puede valer como máximo un año.',
        ], self::NOMBRES);
        $entero = fn (string $campo) => isset($datos[$campo]) ? (int) $datos[$campo] : null;
        $texto = fn (string $campo) => trim($datos[$campo] ?? '') ?: null;

        return [
            'ruta_id' => $datos['ruta_id'], 'cliente_id' => $datos['cliente_id'] ?? null, 'unidad' => $datos['unidad'], 'tipo_carga' => $datos['tipo_carga'],
            'peso_kg' => $entero('peso_kg'), 'cantidad' => $entero('cantidad'), 'precio_centimos' => $entero('precio_centimos'), 'vuelve_vacio' => (bool) ($datos['vuelve_vacio'] ?? false),
            'recargos' => array_map(fn (array $r) => ['tipo' => $r['tipo'], 'horas' => isset($r['horas']) ? (int) $r['horas'] : null], array_values($datos['recargos'] ?? [])),
        ] + ($completo ? [
            'sucursal_id' => $this->sucursal($request->user(), $datos['sucursal_id'] ?? null),
            'detalle_carga' => $texto('detalle_carga'), 'condiciones' => $texto('condiciones'), 'motivo_bajo_costo' => $texto('motivo_bajo_costo'), 'valida_hasta' => $datos['valida_hasta'],
        ] : []);
    }

    /** Solo una de las suyas. Con una sola no hace falta elegir. */
    private function sucursal(Usuario $actor, ?string $elegida): ?string
    {
        $suyas = $this->sucursales($actor);
        if ($elegida !== null && ! $suyas->contains('id', $elegida)) {
            throw new ErrorDeNegocio('SUCURSAL_NO_DISPONIBLE', 'Esa sucursal no existe o no está entre las suyas. Elija otra.', 422, 'sucursal_id');
        }
        if ($elegida === null && ! $actor->todas_las_sucursales) {
            return $suyas->count() === 1 ? $suyas->first()->id : throw new ErrorDeNegocio('FALTA_LA_SUCURSAL', 'Elija la sucursal que cotiza.', 422, 'sucursal_id');
        }

        return $elegida;
    }

    /** @return Collection<int, Sucursal> */
    private function sucursales(Usuario $actor): Collection
    {
        return ($actor->todas_las_sucursales ? Sucursal::query() : $actor->sucursales())->orderBy('sucursal.nombre')->get();
    }

    private function fila(Cotizacion $c): array
    {
        $dias = (int) CarbonImmutable::parse(ListaDeTarifas::hoy())->diffInDays($c->valida_hasta);

        return [
            'id' => $c->id, 'numero' => EstadoDeCotizacion::numero($c->numero), 'estado' => $c->vista,
            'cliente' => $c->documento['cliente']['nombre'] ?? $c->cliente_nombre, 'ruta' => $c->documento['ruta'] ?? $c->ruta_nombre, 'unidad' => $c->unidad,
            'subtotal' => $c->subtotal_centimos, 'fuera_de_tarifario' => $c->tarifa_id === null,
            'emitida_el' => $c->emitida_en?->setTimezone('America/Lima')->toDateString(), 'valida_hasta' => $c->valida_hasta,
            // Solo si espera respuesta y falta poco.
            'vence_en' => EstadoDeCotizacion::from($c->vista)->esperaRespuesta() && $dias <= EstadoDeCotizacion::AVISO_DIAS ? $dias : null,
            'motivo' => $c->motivo_rechazo?->nombre(), 'sucursal' => $c->sucursal_nombre, 'autor' => $c->autor, 'creada' => $c->created_at->toIso8601String(),
        ];
    }

    private function pdf(string $contenido, string $archivo): Response
    {
        return new Response($contenido, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$archivo}\"", 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
