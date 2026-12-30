<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\Lista;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Evento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AuditoriaController
{
    private const MAXIMO_EXCEL = 20_000;

    private const ORDENES = ['fecha' => 'fecha_hora', 'persona' => 'superadmin_usuario.nombre'];

    public function __construct(private readonly Bitacora $bitacora) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta($filtros), $filtros, fn (Evento $e) => [
            'id' => $e->id,
            'fecha' => $e->fecha_hora->toIso8601String(),
            'persona' => $e->usuario?->nombre,
            'accion' => $e->accion->nombre(),
            'alerta' => in_array($e->accion, [Accion::IngresoFallido, Accion::SinPermiso], true),
            'sobre' => $e->sobre,
            'detalle' => $e->detalle,
            'origen' => $e->ip,
        ]);
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $total = (clone $consulta)->reorder()->count();
        if ($total > self::MAXIMO_EXCEL) {
            throw new ErrorDeNegocio('EXPORTACION_MUY_GRANDE', 'Son '.number_format($total, 0, '.', ' ').' registros y el Excel admite 20 000. Elija un rango de fechas más corto.', 422);
        }
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Auditoría');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(1000) as $e) {
                yield [$e->fecha_hora->setTimezone('America/Lima'), $e->usuario?->nombre, $e->accion->nombre(), $e->sobre, $e->detalle, $e->ip];
            }
        })();

        return LibroExcel::descargar('auditoria-superadmin-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Auditoría del superadmin', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Fecha y hora' => 19, 'Persona' => 28, 'Acción' => 28, 'Sobre' => 36, 'Detalle' => 60, 'Origen' => 18], $filas);
    }

    private function consulta(array $filtros): Builder
    {
        $consulta = Evento::query()->select('superadmin_auditoria.*')->with('usuario')
            ->leftJoin('superadmin_usuario', 'superadmin_usuario.id', '=', 'superadmin_auditoria.usuario_id')
            ->when($filtros['grupo'] ?? null, fn (Builder $c, string $g) => $c->whereIn('accion', Accion::delGrupo($g)))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $d) => $c->where('fecha_hora', '>=', Carbon::parse($d, 'America/Lima')->startOfDay()->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $h) => $c->where('fecha_hora', '<', Carbon::parse($h, 'America/Lima')->addDay()->startOfDay()->utc()));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ["coalesce(superadmin_usuario.nombre, '')", "coalesce(sobre, '')", "coalesce(detalle, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'fecha'], $filtros['direccion'] ?? 'desc', 'superadmin_auditoria.id');

        return $consulta;
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + [
            'grupo' => ['nullable', Rule::in(array_keys(Accion::GRUPOS))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }
}
