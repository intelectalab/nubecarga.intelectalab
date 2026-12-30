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
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Aplicacion\GestionDeTarifas;
use App\Modulos\Tarifario\Dominio\CambioDePrecio;
use App\Modulos\Tarifario\Dominio\CuentaDeFlete;
use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use App\Modulos\Tarifario\Dominio\Vigencia;
use App\Modulos\Tarifario\Infraestructura\CatalogoDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeCostos;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Modelos\CostoKm;
use App\Modulos\Tarifario\Infraestructura\Modelos\Tarifa;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class TarifaController
{
    private const NOMBRES = [
        'ruta_id' => 'la ruta', 'cliente_id' => 'el cliente', 'unidad' => 'el tipo de unidad', 'tipo_carga' => 'el tipo de carga', 'modelo' => 'cómo se cobra',
        'precio_centimos' => 'el precio', 'vigencia_desde' => 'la fecha de inicio', 'vigencia_hasta' => 'la fecha final',
    ];

    public function __construct(private readonly GestionDeTarifas $gestion, private readonly ListaDeTarifas $lista, private readonly CatalogoDeTarifas $catalogo, private readonly Permisos $permisos, private readonly ListaDeCostos $costos) {}

    /** @var array<string, CostoKm>|null los de hoy, por unidad */
    private ?array $costosDeHoy = null;

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($filtros), $filtros, $this->fila(...));
    }

    public function resumen(): JsonResponse
    {
        return $this->datos($this->lista->resumen());
    }

    /** Lo que se puede elegir en los filtros y en el formulario. */
    public function opciones(Request $request): JsonResponse
    {
        $cliente = fn (Cliente $c) => $c->only(['id', 'razon_social']);

        return $this->datos([
            'rutas' => Ruta::orderBy('nombre')->get(['id', 'nombre', 'km_reales', 'estado'])->map->only(['id', 'nombre', 'km_reales', 'estado'])->all(),
            'unidades' => $this->catalogo->unidades(),
            'cargas' => array_map(fn (string $codigo, string $nombre) => ['codigo' => $codigo, 'nombre' => $nombre], array_keys($this->catalogo->cargas()), $this->catalogo->cargas()),
            'con_convenio' => Cliente::whereIn('id', Tarifa::whereNotNull('cliente_id')->select('cliente_id'))->orderBy('razon_social')->get(['id', 'razon_social'])->map($cliente)->all(),
            // La lista completa de clientes solo la necesita quien registra.
            'clientes' => $this->permisos->tiene($request->user(), Permiso::CambiarTarifa) ? Cliente::where('estado', 'ACTIVO')->orderBy('razon_social')->get(['id', 'razon_social'])->map($cliente)->all() : [],
        ]);
    }

    public function ver(string $id): JsonResponse
    {
        $tarifa = $this->lista->una($id);
        $historial = $this->lista->historial($tarifa);
        $filas = [];
        foreach ($historial as $i => $t) {
            // Se compara con la que rigió antes; una anulada nunca se cobró.
            $anterior = $t->anulada_en !== null ? null : collect(array_slice($historial, $i + 1))->first(fn (Tarifa $x) => $x->anulada_en === null);
            $filas[] = $this->fila($t) + ['cambio' => $anterior === null ? null : CambioDePrecio::porcentaje($anterior->modelo, $anterior->precio_centimos, $t->modelo, $t->precio_centimos)];
        }

        return $this->datos($this->fila($tarifa) + ['historial' => $filas, 'otras' => array_map($this->fila(...), $this->lista->otras($tarifa))]);
    }

    /** Antes de guardar: cuánto sería un flete de ejemplo y a qué tarifa reemplaza. */
    public function revisar(Request $request): JsonResponse
    {
        $datos = $this->recibir($request);
        $modelo = ModeloDeTarifa::from($datos['modelo']);
        $cantidad = $modelo->cantidadDeEjemplo($datos['ruta_id'] === null ? null : Ruta::whereKey($datos['ruta_id'])->value('km_reales'));
        [$anterior, $impedimento] = [null, null];
        try {
            $anterior = $this->gestion->loQueReemplaza($datos);
        } catch (ErrorDeNegocio $e) {
            $impedimento = $e->getMessage();
        }

        return $this->datos([
            'ejemplo' => ['cantidad' => $modelo === ModeloDeTarifa::Tonelada ? intdiv($cantidad, 1000) : $cantidad, 'flete' => ['centimos' => $modelo->flete($datos['precio_centimos'], $cantidad), 'moneda' => 'PEN']],
            'reemplaza' => $anterior === null ? null : ['modelo' => $anterior->modelo->value, 'precio' => ['centimos' => $anterior->precio_centimos, 'moneda' => $anterior->moneda], 'termina' => Vigencia::diaAntes($datos['vigencia_desde'])],
            'impedimento' => $impedimento,
        ]);
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->datos(['id' => $this->gestion->crear($this->recibir($request), $request)->id], 201);
    }

    public function cerrar(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate(['vigencia_hasta' => ['required', 'date_format:Y-m-d']], [], ['vigencia_hasta' => 'el último día']);
        $this->gestion->cerrar($id, $datos['vigencia_hasta'], $request);

        return $this->datos((object) []);
    }

    public function anular(Request $request, string $id): JsonResponse
    {
        $this->gestion->anular($id, $request);

        return $this->datos((object) []);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $tarifas = $this->lista->consulta($this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'tarifa', null, $actor->id, despues: ['filas' => $tarifas->count()], request: $request);
        $hoy = now('America/Lima');
        $dia = fn (?string $fecha) => $fecha === null ? null : new Dia(CarbonImmutable::parse($fecha));

        return LibroExcel::descargar(
            "tarifas-{$hoy->format('Y-m-d')}.xlsx",
            'Tarifas',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($tarifas->count() === 1 ? '1 tarifa' : "{$tarifas->count()} tarifas").'. Precios sin IGV.',
            ['Ruta' => 38, 'Km reales' => 13, 'Se cobra' => 22, 'Unidad' => 12, 'Carga' => 20, 'Precio en soles' => 17, 'Desde' => 14, 'Hasta' => 14, 'Convenio con' => 38, 'Registrada por' => 26, 'Estado' => 16, 'Aviso' => 24],
            $tarifas->map(fn (Tarifa $t) => [
                $t->ruta_nombre ?? 'Cualquier ruta', $t->ruta_km, $t->modelo->nombre(), $t->unidad, $this->catalogo->cargas()[$t->tipo_carga] ?? 'Cualquier carga', $t->precio_centimos / 100,
                $dia($t->vigencia_desde), $dia($t->vigencia_hasta), $t->cliente_nombre, $t->autor,
                match ($t->estado) {
                    'VIGENTE' => new Marca('Vigente', 'ok'), 'PROGRAMADA' => new Marca('Programada', 'alerta'), 'ANULADA' => new Marca('Anulada', 'neutro'), default => new Marca('Cerrada', 'neutro')
                },
                $this->bajoCosto($t) ? new Marca('Bajo costo estimado', 'alerta') : null,
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        $filtros = $request->validate(Lista::reglas(array_keys(ListaDeTarifas::ORDENES)) + [
            'para' => ['nullable', 'string', 'max:36'],
            'ruta' => ['nullable', 'uuid'],
            'unidad' => ['nullable', 'string', 'max:12'],
            'modelo' => ['nullable', Rule::enum(ModeloDeTarifa::class)],
            'estado' => ['nullable', Rule::in([...ListaDeTarifas::ESTADOS, 'TODAS'])],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (isset($filtros['para']) && ! in_array($filtros['para'], ['GENERAL', 'CONVENIO'], true) && ! Str::isUuid($filtros['para'])) {
            throw new ErrorDeNegocio('DATO_INVALIDO', 'Elija el cliente de la lista.', 422, 'para');
        }

        return $filtros;
    }

    /** @return array{ruta_id: ?string, cliente_id: ?string, unidad: string, tipo_carga: ?string, modelo: string, precio_centimos: int, vigencia_desde: string, vigencia_hasta: ?string} */
    private function recibir(Request $request): array
    {
        $datos = $request->validate([
            'ruta_id' => ['nullable', 'uuid'],
            'cliente_id' => ['nullable', 'uuid'],
            'unidad' => ['required', 'string', Rule::in($this->catalogo->unidades())],
            'tipo_carga' => ['nullable', 'string', Rule::in(array_keys($this->catalogo->cargas()))],
            'modelo' => ['required', 'string', Rule::enum(ModeloDeTarifa::class)],
            'precio_centimos' => ['bail', 'required', 'integer', 'between:1,100000000'],
            'vigencia_desde' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.ListaDeTarifas::hoy(), 'before:2100-01-01'],
            'vigencia_hasta' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:vigencia_desde', 'before:2100-01-01'],
        ], [
            'precio_centimos.*' => 'Escriba el precio en soles, entre 0.01 y 1,000,000.',
            'vigencia_desde.after_or_equal' => 'Una tarifa nueva empieza hoy o más adelante, nunca en una fecha pasada.',
            'vigencia_hasta.after_or_equal' => 'La fecha final no puede ser antes de la fecha de inicio.',
        ], self::NOMBRES);
        $datos = ['precio_centimos' => (int) $datos['precio_centimos'], 'ruta_id' => $datos['ruta_id'] ?? null, 'cliente_id' => $datos['cliente_id'] ?? null, 'tipo_carga' => $datos['tipo_carga'] ?? null, 'vigencia_hasta' => $datos['vigencia_hasta'] ?? null] + $datos;

        if ($datos['ruta_id'] === null && $datos['modelo'] !== ModeloDeTarifa::Kilometro->value) {
            throw new ErrorDeNegocio('FALTA_LA_RUTA', 'Elija la ruta. Solo un precio por kilómetro puede servir para cualquier ruta.', 422, 'ruta_id');
        }
        // Los modelos solo ven las rutas y los clientes de su empresa.
        if ($datos['ruta_id'] !== null && ! Ruta::where('estado', 'ACTIVO')->whereKey($datos['ruta_id'])->exists()) {
            throw new ErrorDeNegocio('RUTA_NO_DISPONIBLE', 'Esa ruta no existe o está inactiva. Elija otra de la lista.', 422, 'ruta_id');
        }
        if ($datos['cliente_id'] !== null && ! Cliente::where('estado', 'ACTIVO')->whereKey($datos['cliente_id'])->exists()) {
            throw new ErrorDeNegocio('CLIENTE_NO_DISPONIBLE', 'Ese cliente no existe o está inactivo. Elija otro de la lista.', 422, 'cliente_id');
        }

        return $datos;
    }

    private function fila(Tarifa $t): array
    {
        $hoy = ListaDeTarifas::hoy();
        $dias = $t->estado === 'VIGENTE' && $t->vigencia_hasta !== null && ! $t->sigue ? (int) CarbonImmutable::parse($hoy)->diffInDays($t->vigencia_hasta) : null;

        return $t->only(['id', 'unidad', 'vigencia_desde', 'vigencia_hasta', 'estado', 'autor', 'tipo_carga']) + [
            // Vacía: sirve para cualquier ruta.
            'ruta' => $t->ruta_id === null ? null : ['id' => $t->ruta_id, 'nombre' => $t->ruta_nombre, 'km' => $t->ruta_km, 'estado' => $t->ruta_estado],
            'cliente' => $t->cliente_id === null ? null : ['id' => $t->cliente_id, 'nombre' => $t->cliente_nombre, 'estado' => $t->cliente_estado],
            'carga' => $this->catalogo->cargas()[$t->tipo_carga] ?? null,
            'modelo' => $t->modelo->value,
            'precio' => ['centimos' => $t->precio_centimos, 'moneda' => $t->moneda],
            // Solo si vence pronto y no hay otra que continúe.
            'vence_en' => $dias !== null && $dias <= ListaDeTarifas::AVISO_DIAS ? $dias : null,
            'bajo_costo' => $this->bajoCosto($t),
            'se_puede_anular' => $t->anulada_en === null && $t->vigencia_desde >= $hoy,
            'registrado' => $t->created_at->toIso8601String(),
        ];
    }

    /** Se avisa a quien ve tarifas, pero sin decirle el costo. */
    private function bajoCosto(Tarifa $t): bool
    {
        $this->costosDeHoy ??= $this->costos->vigentes(ListaDeTarifas::hoy());

        return in_array($t->estado, ['VIGENTE', 'PROGRAMADA'], true) && CuentaDeFlete::tarifaBajoCosto($t->modelo, $t->precio_centimos, $t->ruta_km, ($this->costosDeHoy[$t->unidad] ?? null)?->precio_centimos);
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
