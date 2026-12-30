<?php

namespace App\Modulos\Maestros\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\Dia;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Documentos\Dominio\CategoriaDeLicencia;
use App\Modulos\Maestros\Aplicacion\GestionDeConductores;
use App\Modulos\Maestros\Dominio\DocumentoDeConductor;
use App\Modulos\Maestros\Dominio\Habilitacion;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Son datos personales de trabajadores: además de los cambios, se registra quién los consulta (doc 04). */
final class ConductorController
{
    private const NOMBRES = [
        'nombres' => 'los nombres', 'apellidos' => 'los apellidos', 'tipo_documento' => 'el tipo de documento',
        'numero_documento' => 'el número de documento', 'telefono' => 'el teléfono',
    ];

    public function __construct(private readonly GestionDeConductores $gestion, private readonly ListaDeConductores $lista, private readonly Auditoria $auditoria) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);
        $this->anotarConsulta($request);

        return Lista::responder($this->lista->consulta($filtros), $filtros, $this->fila(...));
    }

    /** Lo justo para marcar a quiénes cubre una póliza. */
    public function activos(Request $request): JsonResponse
    {
        $this->anotarConsulta($request);

        return $this->datos($this->lista->activos()->get()->map(fn (Conductor $c) => [
            'id' => $c->id, 'nombre' => "{$c->apellidos}, {$c->nombres}", 'numero_documento' => $c->numero_documento,
            'sctr' => $c->sctr_vence === null ? null : $this->vence($c->sctr_vence),
        ])->all());
    }

    public function resumen(): JsonResponse
    {
        return $this->datos($this->lista->resumen());
    }

    public function ver(Request $request, string $id): JsonResponse
    {
        $conductor = $this->lista->buscar($id);
        $this->anotarConsulta($request, $conductor);

        return $this->datos($this->fila($conductor));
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

    public function exportar(Request $request): BinaryFileResponse
    {
        $actor = $request->user();
        $conductores = $this->lista->consulta($this->filtros($request))->get();
        $this->auditoria->registrar('EXPORTO', 'conductor', null, $actor->id, despues: ['filas' => $conductores->count()], request: $request);
        $hoy = now('America/Lima');
        $dia = fn (?string $fecha) => new Dia($fecha === null ? null : Carbon::parse($fecha));

        return LibroExcel::descargar(
            "conductores-{$hoy->format('Y-m-d')}.xlsx",
            'Conductores',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($conductores->count() === 1 ? '1 conductor' : "{$conductores->count()} conductores").'.',
            ['Apellidos' => 26, 'Nombres' => 24, 'Documento' => 14, 'Número' => 16, 'Teléfono' => 17, 'Licencia' => 18, 'Categoría' => 13, 'Vence licencia' => 17, 'Vence SCTR' => 15, 'Estado' => 17, 'Motivo' => 34],
            $conductores->map(function (Conductor $c) use ($dia): array {
                $problemas = $this->problemas($c);

                return [
                    $c->apellidos, $c->nombres, $c->tipo_documento, $c->numero_documento, $c->telefono, $c->licencia_numero, $c->licencia_categoria,
                    $dia($c->licencia_vence), $dia($c->sctr_vence),
                    match (true) {
                        $c->estado === 'INACTIVO' => new Marca('Inactivo', 'neutro'),
                        $problemas === [] => new Marca('Habilitado', 'ok'),
                        default => new Marca('No habilitado', 'critico'),
                    },
                    $c->estado === 'INACTIVO' ? null : implode('. ', $problemas),
                ];
            }),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeConductores::ORDENES)) + [
            'categoria' => ['nullable', Rule::enum(CategoriaDeLicencia::class)],
            'estado' => ['nullable', Rule::in(['HABILITADO', 'NO_HABILITADO', 'INACTIVO'])],
        ]);
    }

    /** @return array<string, string|null> */
    private function recibir(Request $request): array
    {
        if (is_string($numero = $request->input('numero_documento'))) {
            $request->merge(['numero_documento' => mb_strtoupper(preg_replace('/\s+/u', '', $numero))]);
        }
        $datos = $request->validate([
            'nombres' => ['required', 'string', 'max:100'],
            'apellidos' => ['required', 'string', 'max:100'],
            'tipo_documento' => ['required', Rule::enum(DocumentoDeConductor::class)],
            'numero_documento' => ['bail', 'required', 'string', function (string $campo, mixed $valor, Closure $falla) use ($request): void {
                $tipo = $request->input('tipo_documento');
                $problema = is_string($tipo) ? DocumentoDeConductor::tryFrom($tipo)?->problema($valor) : null;
                if ($problema !== null) {
                    $falla($problema);
                }
            }],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s()-]{6,}$/'],
        ], attributes: self::NOMBRES);

        return array_map(
            fn (?string $v) => $v === null ? null : preg_replace('/\s+/u', ' ', trim($v)),
            array_merge(array_fill_keys(Conductor::DATOS, null), $datos),
        );
    }

    private function fila(Conductor $c): array
    {
        return $c->only(['id', ...Conductor::DATOS, 'estado']) + [
            'nombre' => $c->nombreCompleto(),
            'licencia' => $c->licencia_vence === null ? null : ['numero' => $c->licencia_numero, 'categoria' => $c->licencia_categoria] + $this->vence($c->licencia_vence),
            'sctr' => $c->sctr_vence === null ? null : $this->vence($c->sctr_vence),
            'problemas' => $this->problemas($c),
            'registrado' => $c->created_at->toIso8601String(),
        ];
    }

    private function vence(string $fecha): array
    {
        return ['vence' => $fecha, 'dias' => (int) Carbon::parse(now('America/Lima')->toDateString())->diffInDays(Carbon::parse($fecha), false)];
    }

    /** @return list<string> */
    private function problemas(Conductor $c): array
    {
        return Habilitacion::problemas($c->licencia_vence, $c->sctr_vence, now('America/Lima')->toDateString());
    }

    /** Una vez cada 15 minutos por persona y conductor: recargar la página no llena la auditoría. */
    private function anotarConsulta(Request $request, ?Conductor $c = null): void
    {
        $quien = $request->user()->id;
        if (Cache::add("consulta-conductor:{$quien}:".($c?->id ?? 'lista'), true, now()->addMinutes(15))) {
            $this->auditoria->registrar('CONSULTO', 'conductor', $c?->id, $quien, despues: $c === null ? null : ['conductor' => $c->nombreCompleto()], request: $request);
        }
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
