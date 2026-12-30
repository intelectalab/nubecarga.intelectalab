<?php

namespace App\Modulos\Maestros\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Aplicacion\GestionDeUnidades;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use App\Modulos\Maestros\Infraestructura\CatalogoDeUnidades;
use App\Modulos\Maestros\Infraestructura\ListaDeUnidades;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class UnidadController
{
    private const NOMBRES = [
        'placa' => 'la placa', 'tipo' => 'el tipo de unidad', 'configuracion' => 'la configuración', 'carroceria' => 'la carrocería',
        'carga_util_kg' => 'la carga útil', 'marca' => 'la marca', 'modelo' => 'el modelo', 'anio' => 'el año', 'propio' => 'de quién es la unidad',
    ];

    public function __construct(private readonly GestionDeUnidades $gestion, private readonly ListaDeUnidades $lista, private readonly CatalogoDeUnidades $catalogo) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($filtros), $filtros, $this->fila(...));
    }

    public function resumen(): JsonResponse
    {
        $resumen = $this->lista->resumen();
        $nombres = $this->catalogo->carrocerias();
        $resumen['por_carroceria'] = array_map(fn (string $c, int $n) => ['nombre' => $nombres[$c], 'cuantas' => $n], array_keys($resumen['por_carroceria']), $resumen['por_carroceria']);

        return $this->datos($resumen);
    }

    public function catalogos(): JsonResponse
    {
        $carrocerias = $this->catalogo->carrocerias();

        return $this->datos([
            'configuraciones' => $this->catalogo->configuraciones(),
            'carrocerias' => array_map(fn (string $codigo, string $nombre) => compact('codigo', 'nombre'), array_keys($carrocerias), $carrocerias),
        ]);
    }

    public function ver(string $id): JsonResponse
    {
        return $this->datos($this->fila($this->gestion->buscar($id)));
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->datos(['id' => $this->gestion->crear($this->recibir($request), $request)->id], 201);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        $this->gestion->editar($id, $this->recibir($request), $request);

        return $this->datos((object) []);
    }

    public function desactivar(Request $request, string $id): JsonResponse
    {
        $this->gestion->cambiarEstado($id, false, $request);

        return $this->datos((object) []);
    }

    public function activar(Request $request, string $id): JsonResponse
    {
        $this->gestion->cambiarEstado($id, true, $request);

        return $this->datos((object) []);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $unidades = $this->lista->consulta($this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'vehiculo', null, $actor->id, despues: ['filas' => $unidades->count()], request: $request);
        $hoy = now('America/Lima');
        $carrocerias = $this->catalogo->carrocerias();

        return LibroExcel::descargar(
            "unidades-{$hoy->format('Y-m-d')}.xlsx",
            'Unidades y remolques',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($unidades->count() === 1 ? '1 unidad' : "{$unidades->count()} unidades").'.',
            ['Placa' => 14, 'Tipo' => 14, 'Configuración' => 18, 'Carrocería' => 20, 'Carga útil (kg)' => 19, 'Marca' => 20, 'Modelo' => 24, 'Año' => 11, 'Propiedad' => 16, 'Estado' => 14],
            $unidades->map(fn (Vehiculo $u) => [
                Placa::mostrar($u->placa), TipoDeUnidad::from($u->tipo)->nombre(), $u->configuracion, $carrocerias[$u->carroceria] ?? null, $u->carga_util_kg,
                $u->marca, $u->modelo, $u->anio === null ? null : (string) $u->anio, $u->propio ? 'Propia' : 'De terceros',
                $u->estado === 'ACTIVO' ? new Marca('Activa', 'ok') : new Marca('Inactiva', 'neutro'),
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeUnidades::ORDENES)) + [
            'tipo' => ['nullable', Rule::enum(TipoDeUnidad::class)],
            'configuracion' => ['nullable', 'string', Rule::exists('pieza_vehicular', 'codigo')],
            'carroceria' => ['nullable', 'string', Rule::exists('tipo_carroceria', 'codigo')],
            'estado' => ['nullable', Rule::in(['ACTIVO', 'INACTIVO'])],
        ]);
    }

    /** @return array<string, string|int|bool|null> */
    private function recibir(Request $request): array
    {
        if (is_string($request->input('placa'))) {
            $request->merge(['placa' => Placa::normalizar($request->input('placa'))]);
        }
        $elegido = $request->input('tipo');
        $tipo = is_string($elegido) ? TipoDeUnidad::tryFrom($elegido) : null;
        $datos = $request->validate([
            'tipo' => ['required', Rule::enum(TipoDeUnidad::class)],
            'placa' => ['bail', 'required', 'string', function (string $campo, mixed $valor, Closure $falla): void {
                if (($problema = Placa::problema($valor)) !== null) {
                    $falla($problema);
                }
            }],
            'configuracion' => ['bail', 'required', 'string', function (string $campo, mixed $valor, Closure $falla) use ($tipo): void {
                if ($tipo !== null && ! $this->catalogo->sirvePara($valor, $tipo)) {
                    $falla('Esa configuración no corresponde a '.($tipo === TipoDeUnidad::Carreta ? 'una carreta' : 'un '.mb_strtolower($tipo->nombre())).'. Elija una de la lista.');
                }
            }],
            'carroceria' => [Rule::requiredIf($tipo === TipoDeUnidad::Carreta), 'nullable', 'string', Rule::exists('tipo_carroceria', 'codigo')],
            'carga_util_kg' => [Rule::requiredIf($tipo?->exigeCargaUtil() ?? false), 'nullable', 'integer', 'min:1', 'max:200000'],
            'marca' => ['nullable', 'string', 'max:60'],
            'modelo' => ['nullable', 'string', 'max:60'],
            'anio' => ['nullable', 'integer', 'min:1950', 'max:'.(now('America/Lima')->year + 1)],
            'propio' => ['required', 'boolean'],
        ], attributes: self::NOMBRES);

        $limpio = fn (?string $v) => $v === null ? null : preg_replace('/\s+/u', ' ', trim($v));
        $entero = fn (mixed $v) => $v === null ? null : (int) $v;
        $unidad = [
            'placa' => $datos['placa'], 'tipo' => $datos['tipo'], 'configuracion' => $datos['configuracion'],
            'carga_util_kg' => $entero($datos['carga_util_kg'] ?? null), 'marca' => $limpio($datos['marca'] ?? null), 'modelo' => $limpio($datos['modelo'] ?? null),
            'anio' => $entero($datos['anio'] ?? null), 'propio' => (bool) $datos['propio'],
        ];

        return $tipo === TipoDeUnidad::Carreta ? $unidad + ['carroceria' => $datos['carroceria']] : $unidad;
    }

    private function fila(Vehiculo|Remolque $u): array
    {
        return [
            'id' => $u->id, 'placa' => Placa::mostrar($u->placa), 'tipo' => $u->tipo, 'configuracion' => $u->configuracion,
            'carroceria' => $u->carroceria === null ? null : ['codigo' => $u->carroceria, 'nombre' => $this->catalogo->carrocerias()[$u->carroceria]],
            'carga_util_kg' => $u->carga_util_kg, 'marca' => $u->marca, 'modelo' => $u->modelo, 'anio' => $u->anio, 'propio' => $u->propio,
            'estado' => $u->estado, 'registrado' => $u->created_at->toIso8601String(),
        ];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
