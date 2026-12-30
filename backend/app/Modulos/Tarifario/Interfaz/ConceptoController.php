<?php

namespace App\Modulos\Tarifario\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\Dia;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\Lista;
use App\Modulos\Tarifario\Aplicacion\GestionDeVigencias;
use App\Modulos\Tarifario\Dominio\Vigencia;
use App\Modulos\Tarifario\Infraestructura\ListaDeConceptos;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Modelos\Concepto;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Lo común a recargos y costos por kilómetro: lista, ficha con historial, registro, cierre y anulación. */
abstract class ConceptoController
{
    public function __construct(protected readonly GestionDeVigencias $gestion, protected readonly ListaDeConceptos $lista) {}

    /** @return array<string, mixed> forma y valor de un registro, en céntimos o centésimas de porcentaje */
    abstract protected function valor(Model $registro): array;

    /** Valida lo propio de cada uno. @return array{0: array, 1: array, 2: array} reglas, mensajes y nombres */
    abstract protected function reglas(Request $request): array;

    /** @return array{cantidad: int, monto: int} cuánto sería en un caso de muestra */
    abstract protected function ejemplo(array $datos): array;

    /** @return array{archivo: string, titulo: string, uno: string, varios: string, nota: string, columnas: array<string, int>, celdas: callable(Concepto): list<mixed>, entidad: string} */
    abstract protected function excel(): array;

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($filtros), $filtros, $this->fila(...));
    }

    public function ver(string $codigo): JsonResponse
    {
        $concepto = $this->lista->uno($codigo);
        $hoy = ListaDeTarifas::hoy();
        $historial = $this->lista->historial($codigo);
        $filas = [];
        foreach ($historial as $i => $r) {
            // Se compara con lo que rigió antes, si se cobra igual; lo anulado nunca se usó.
            $antes = $r->anulada_en !== null ? null : collect(array_slice($historial, $i + 1))->first(fn (Model $x) => $x->anulada_en === null);
            [$ahora, $previo] = [$this->valor($r), $antes === null ? null : $this->valor($antes)];
            $filas[] = $this->registro($r) + [
                'id' => $r->id, 'estado' => $r->estado, 'se_puede_anular' => $r->anulada_en === null && $r->vigencia_desde >= $hoy,
                'cambio' => $previo === null || $previo['forma'] !== $ahora['forma'] ? null : round(($ahora['valor'] - $previo['valor']) * 100 / $previo['valor'], 1),
            ];
        }

        return $this->datos($this->fila($concepto) + ['historial' => $filas]);
    }

    /** Antes de guardar: cuánto sería en un ejemplo y a qué reemplaza. */
    public function revisar(Request $request): JsonResponse
    {
        $datos = $this->recibir($request);
        [$anterior, $impedimento] = [null, null];
        try {
            $anterior = $this->gestion->loQueReemplaza($datos);
        } catch (ErrorDeNegocio $e) {
            $impedimento = $e->getMessage();
        }

        return $this->datos([
            'ejemplo' => $this->ejemplo($datos),
            'reemplaza' => $anterior === null ? null : $this->valor($anterior) + ['termina' => Vigencia::diaAntes($datos['vigencia_desde'])],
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
        $libro = $this->excel();
        $filas = $this->lista->consulta($this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', $libro['entidad'], null, $actor->id, despues: ['filas' => $filas->count()], request: $request);
        $hoy = now('America/Lima');
        $dia = fn (?string $fecha) => $fecha === null ? null : new Dia(CarbonImmutable::parse($fecha));

        return LibroExcel::descargar(
            "{$libro['archivo']}-{$hoy->format('Y-m-d')}.xlsx",
            $libro['titulo'],
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($filas->count() === 1 ? "1 {$libro['uno']}" : "{$filas->count()} {$libro['varios']}").". {$libro['nota']}",
            $libro['columnas'] + ['Desde' => 14, 'Hasta' => 14, 'Registrado por' => 28, 'Estado' => 16],
            $filas->map(fn (Concepto $c) => [
                ...$libro['celdas']($c), $dia($c->vigencia_desde), $dia($c->vigencia_hasta), $c->autor,
                match ($c->estado) {
                    'VIGENTE' => new Marca('Vigente', 'ok'), 'PROGRAMADA' => new Marca('Programado', 'alerta'), 'CERRADA' => new Marca('Cerrado', 'neutro'), default => new Marca('Sin registrar', 'alerta')
                },
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeConceptos::ORDENES)) + ['estado' => ['nullable', Rule::in(ListaDeConceptos::ESTADOS)]]);
    }

    protected function recibir(Request $request): array
    {
        [$reglas, $mensajes, $nombres] = $this->reglas($request);
        $datos = $request->validate($reglas + [
            'vigencia_desde' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.ListaDeTarifas::hoy(), 'before:2100-01-01'],
            'vigencia_hasta' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:vigencia_desde', 'before:2100-01-01'],
        ], $mensajes + [
            'vigencia_desde.after_or_equal' => 'Empieza hoy o más adelante, nunca en una fecha pasada.',
            'vigencia_hasta.after_or_equal' => 'La fecha final no puede ser antes de la fecha de inicio.',
        ], $nombres + ['vigencia_desde' => 'la fecha de inicio', 'vigencia_hasta' => 'la fecha final']);

        return $datos + ['vigencia_hasta' => null];
    }

    private function fila(Concepto $c): array
    {
        $modelo = $c->estado === 'SIN_PRECIO' ? null : $this->lista->comoRegistro($c);

        return $c->only(['codigo', 'nombre', 'estado']) + [
            'actual' => $modelo === null ? null : $this->registro($modelo),
            // Solo si ya hay otro esperando su turno.
            'proximo_desde' => $c->proximo_desde === $c->vigencia_desde ? null : $c->proximo_desde,
        ];
    }

    private function registro(Model $r): array
    {
        return $this->valor($r) + $r->only(['vigencia_desde', 'vigencia_hasta', 'autor']) + ['registrado' => $r->created_at->toIso8601String()];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
