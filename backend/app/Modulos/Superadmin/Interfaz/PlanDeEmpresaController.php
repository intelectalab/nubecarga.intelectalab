<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Aplicacion\PlanesDeEmpresas;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Dominio\CobroDelPlan;
use App\Modulos\Superadmin\Infraestructura\Modelos\Empresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlanDeEmpresaController
{
    private const ORDENES = ['nombre' => 'lower(tenant.razon_social)', 'plan' => 'contrato.plan', 'desde' => 'contrato.desde', 'vehiculos' => 'vehiculos'];

    private const CODIGOS = ['CUMPLIMIENTO', 'OPERACION', 'GESTION'];

    public function __construct(private readonly PlanesDeEmpresas $planes, private readonly Bitacora $bitacora) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta($filtros), $filtros, $this->fila(...));
    }

    public function resumen(): JsonResponse
    {
        // Solo empresas activas: a una suspendida no se le está dando el servicio.
        $total = $con = $sin = 0;
        foreach ($this->consulta([])->where('tenant.estado', 'ACTIVO')->lazy(500) as $e) {
            $e->plan_codigo === null ? $sin++ : $con++;
            $total += $this->alMes($e) ?? 0;
        }

        return $this->responder(['con_plan' => $con, 'sin_plan' => $sin, 'al_mes' => ['centimos' => $total, 'moneda' => 'PEN']]);
    }

    public function asignar(Request $request, string $id): JsonResponse
    {
        $hoy = Carbon::parse(PlanesDeEmpresas::hoy());
        $datos = $request->validate([
            'plan' => ['required', Rule::in(self::CODIGOS)],
            'precio_centimos' => ['required', 'integer', 'min:0', 'max:100000000'],
            'modalidad' => ['required', Rule::in(array_keys(CobroDelPlan::MODALIDADES))],
            'desde' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy->copy()->subYear()->format('Y-m-d'), 'before_or_equal:'.$hoy->copy()->addYear()->format('Y-m-d')],
            'nota' => ['nullable', 'string', 'max:300'],
        ], ['desde.after_or_equal' => 'La fecha puede ser de hasta un año atrás.', 'desde.before_or_equal' => 'La fecha puede ser de hasta un año adelante.'],
            ['precio_centimos' => 'precio acordado', 'modalidad' => 'forma de cobro', 'desde' => 'fecha de inicio']);
        $this->planes->asignar($id, ['nota' => trim($datos['nota'] ?? '') ?: null, 'precio_centimos' => (int) $datos['precio_centimos']] + $datos, $request->attributes->get('superadmin'), $request);

        return $this->responder(estado: 201);
    }

    public function anular(Request $request, string $id, string $contrato): JsonResponse
    {
        $this->planes->anular($id, $contrato, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Plan de cada empresa');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(500) as $e) {
                $tiene = $e->plan_codigo !== null;
                yield [$e->razon_social, $e->ruc, $tiene ? $e->plan_nombre : 'Sin plan', $tiene ? CobroDelPlan::enPalabras((int) $e->plan_precio, $e->plan_modalidad) : null,
                    $tiene ? Carbon::parse($e->plan_desde)->format('d/m/Y') : null, (int) $e->vehiculos, $tiene ? CobroDelPlan::soles($this->alMes($e)) : null,
                    $e->estado === 'ACTIVO' ? new Marca('Activa', 'ok') : new Marca('Suspendida', 'critico')];
            }
        })();

        return LibroExcel::descargar('plan-de-cada-empresa-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Plan de cada empresa', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'. El estimado usa los vehículos activos de hoy.',
            ['Empresa' => 44, 'RUC' => 16, 'Plan' => 18, 'Precio acordado' => 40, 'Desde' => 14, 'Vehículos activos' => 19, 'Estimado al mes' => 18, 'Estado' => 15], $filas);
    }

    private function consulta(array $filtros): Builder
    {
        $plan = $filtros['plan'] ?? null;
        $vigente = DB::connection('pgsql_plataforma')->table('empresa_plan AS ep')->join('plan_version AS pv', 'pv.id', '=', 'ep.plan_version_id')
            ->whereColumn('ep.empresa_id', 'tenant.id')->whereNull('ep.anulado_at')->where('ep.desde', '<=', PlanesDeEmpresas::hoy())
            ->orderByDesc('ep.desde')->limit(1)->select(['pv.codigo', 'pv.nombre AS plan', 'ep.precio_centimos', 'ep.modalidad', 'ep.desde']);

        $consulta = Empresa::query()->leftJoinLateral($vigente, 'contrato')
            ->select(['tenant.*', 'contrato.codigo AS plan_codigo', 'contrato.plan AS plan_nombre', 'contrato.precio_centimos AS plan_precio', 'contrato.modalidad AS plan_modalidad', 'contrato.desde AS plan_desde'])
            ->selectRaw(self::VEHICULOS.' AS vehiculos')
            ->when($plan === 'NINGUNO', fn (Builder $c) => $c->whereNull('contrato.codigo'))
            ->when($plan !== null && $plan !== 'NINGUNO', fn (Builder $c) => $c->where('contrato.codigo', $plan))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $e) => $c->where('tenant.estado', $e));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['tenant.razon_social', "coalesce(tenant.nombre_comercial, '')", 'tenant.ruc']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'tenant.id');

        return $consulta;
    }

    /** Tractos y camiones en servicio. Las carretas no cuentan: no circulan solas. */
    public const VEHICULOS = "(SELECT count(*) FROM vehiculo v WHERE v.tenant_id = tenant.id AND v.estado = 'ACTIVO' AND v.deleted_at IS NULL)";

    private function alMes(Empresa $e): ?int
    {
        return $e->plan_codigo === null ? null : CobroDelPlan::alMes((int) $e->plan_precio, $e->plan_modalidad, (int) $e->vehiculos);
    }

    private function fila(Empresa $e): array
    {
        return [
            'id' => $e->id,
            'razon_social' => $e->razon_social,
            'ruc' => $e->ruc,
            'estado' => $e->estado,
            'vehiculos' => (int) $e->vehiculos,
            'plan' => $e->plan_codigo === null ? null : [
                'codigo' => $e->plan_codigo,
                'nombre' => $e->plan_nombre,
                'precio' => ['centimos' => (int) $e->plan_precio, 'moneda' => 'PEN'],
                'modalidad' => $e->plan_modalidad,
                'desde' => $e->plan_desde,
                'al_mes' => ['centimos' => $this->alMes($e), 'moneda' => 'PEN'],
            ],
        ];
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + [
            'plan' => ['nullable', Rule::in([...self::CODIGOS, 'NINGUNO'])],
            'estado' => ['nullable', Rule::in(['ACTIVO', 'SUSPENDIDO'])],
        ]);
    }

    private function responder(array $datos = [], int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => (object) $datos, 'meta' => (object) []], $estado);
    }
}
