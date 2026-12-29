<?php

namespace App\Modulos\Auditoria\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Auditoria\Aplicacion\Relato;
use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Auditoria\Infraestructura\ConsultaDeAuditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AuditoriaController
{
    private const MAXIMO_EXCEL = 20_000;

    public function __construct(private readonly ConsultaDeAuditoria $consulta, private readonly Relato $relato) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta->consulta($request->user(), $filtros), $filtros, $this->relato->contar(...));
    }

    public function resumen(Request $request): JsonResponse
    {
        $resumen = $this->consulta->resumen($request->user());
        $resumen['desde'] = $resumen['desde'] === null ? null : Carbon::parse($resumen['desde'])->toIso8601String();

        return new JsonResponse(['data' => $resumen + [
            'grupos' => array_map(fn ($c, $n) => ['codigo' => $c, 'nombre' => $n], array_keys(Accion::GRUPOS), Accion::GRUPOS),
            'usuarios' => Usuario::query()->visiblePara($request->user())->orderBy('nombre')->get(['id', 'nombre'])->map->only('id', 'nombre'),
        ], 'meta' => (object) []]);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $consulta = $this->consulta->consulta($actor, $this->filtros($request));
        $total = (clone $consulta)->reorder()->count();
        if ($total > self::MAXIMO_EXCEL) {
            throw new ErrorDeNegocio('EXPORTACION_MUY_GRANDE', 'Son '.number_format($total, 0, '.', ' ').' registros y el Excel admite 20 000. Elija un rango de fechas más corto.', 422);
        }
        $auditoria->registrar('EXPORTO', 'log_auditoria', null, $actor->id, despues: ['filas' => $total], request: $request);
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(1000) as $evento) {
                $e = $this->relato->contar($evento);
                yield [Carbon::parse($e['fecha'])->setTimezone('America/Lima'), $e['usuario'], $e['rol'], $e['accion'], $e['sobre'], $e['antes'], $e['despues'], $e['origen']];
            }
        })();

        return LibroExcel::descargar('auditoria-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Auditoría',
            $actor->tenant->nombre().', '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Fecha y hora' => 19, 'Usuario' => 28, 'Rol' => 16, 'Acción' => 34, 'Sobre' => 28, 'Antes' => 48, 'Después' => 48, 'Origen' => 15], $filas);
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ConsultaDeAuditoria::ORDENES)) + [
            'usuario' => ['nullable', 'uuid'],
            'grupo' => ['nullable', Rule::in(array_keys(Accion::GRUPOS))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])],
        ]);
    }
}
