<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Aplicacion\Empresas;
use App\Modulos\Superadmin\Aplicacion\PlanesDeEmpresas;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Empresa;
use App\Modulos\Superadmin\Infraestructura\Modelos\Solicitud;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmpresaController
{
    private const ORDENES = ['nombre' => 'lower(razon_social)', 'usuarios' => 'usuarios', 'unidades' => 'unidades', 'alta' => 'fecha_alta', 'estado' => 'estado'];

    private const ESTADOS = ['ACTIVO' => ['Activa', 'ok'], 'SUSPENDIDO' => ['Suspendida', 'critico']];

    public function __construct(private readonly Empresas $empresas, private readonly Bitacora $bitacora, private readonly PlanesDeEmpresas $planes) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta($filtros), $filtros, $this->fila(...));
    }

    public function resumen(): JsonResponse
    {
        return $this->responder([
            'activas' => Empresa::where('estado', 'ACTIVO')->count(),
            'suspendidas' => Empresa::where('estado', 'SUSPENDIDO')->count(),
            'nuevas' => Empresa::where('fecha_alta', '>=', now('America/Lima')->startOfMonth()->utc())->count(),
        ]);
    }

    public function ver(string $id): JsonResponse
    {
        $empresa = $this->conCifras()->selectRaw(PlanDeEmpresaController::VEHICULOS.' AS vehiculos')->findOrFail($id);

        return $this->responder($this->fila($empresa) + [
            'administradores' => $this->empresas->administradores($id)->map(fn (object $u) => [
                'id' => $u->id,
                'nombre' => $u->nombre,
                'correo' => $u->email,
                'estado' => $u->estado,
                'ultimo_acceso' => $u->ultimo_acceso === null ? null : Carbon::parse($u->ultimo_acceso)->toIso8601String(),
            ]),
            'solicitud_id' => Solicitud::withTrashed()->where('empresa_id', $id)->value('id'),
            'vehiculos' => (int) $empresa->vehiculos,
            'planes' => $planes = $this->planes->historial($id),
            'al_mes' => $this->planes->alMes($planes, (int) $empresa->vehiculos),
            'historial' => $this->bitacora->historial('tenant', $id),
        ]);
    }

    public function crear(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'ruc' => ['required', 'string', function (string $campo, mixed $valor, Closure $falla): void {
                if (! Ruc::esValido($valor)) {
                    $falla('Ese RUC no es válido. Revise sus 11 dígitos.');
                }
            }],
            'razon_social' => ['required', 'string', 'max:200'],
            'administrador' => ['required', 'string', 'max:120'],
            'correo' => ['required', 'string', 'max:254', 'email:rfc'],
            'solicitud_id' => ['nullable', 'uuid'],
        ], attributes: ['razon_social' => 'razón social', 'administrador' => 'nombre del administrador']);
        $datos = array_map(fn (?string $v) => $v === null ? null : preg_replace('/\s+/u', ' ', trim($v)), $datos);

        return $this->responder(['id' => $this->empresas->crear($datos, $request->attributes->get('superadmin'), $request)], 201);
    }

    public function suspender(Request $request, string $id): JsonResponse
    {
        $this->empresas->suspender($id, $this->motivo($request), $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function reactivar(Request $request, string $id): JsonResponse
    {
        $this->empresas->reactivar($id, $this->motivo($request), $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function reenviarInvitacion(Request $request, string $id, string $usuario): JsonResponse
    {
        $this->empresas->reenviarInvitacion($id, $usuario, $request->attributes->get('superadmin'), $request);

        return $this->responder(estado: 202);
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Empresas');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(500) as $e) {
                [$estado, $tono] = self::ESTADOS[$e->estado];
                yield [$e->razon_social, $e->ruc, (int) $e->usuarios, (int) $e->unidades, $e->fecha_alta->setTimezone('America/Lima'), new Marca($estado, $tono)];
            }
        })();

        return LibroExcel::descargar('empresas-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Empresas', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Empresa' => 44, 'RUC' => 16, 'Usuarios' => 12, 'Unidades' => 12, 'Fecha de alta' => 20, 'Estado' => 15], $filas);
    }

    private function conCifras(): Builder
    {
        return Empresa::query()->select('tenant.*')
            ->selectRaw('(SELECT count(*) FROM usuario u WHERE u.tenant_id = tenant.id AND u.deleted_at IS NULL) AS usuarios')
            ->selectRaw('(SELECT count(*) FROM vehiculo v WHERE v.tenant_id = tenant.id AND v.deleted_at IS NULL)
                + (SELECT count(*) FROM remolque r WHERE r.tenant_id = tenant.id AND r.deleted_at IS NULL) AS unidades');
    }

    private function consulta(array $filtros): Builder
    {
        $consulta = $this->conCifras()->when($filtros['estado'] ?? null, fn (Builder $c, string $e) => $c->where('estado', $e));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['razon_social', "coalesce(nombre_comercial, '')", 'ruc']);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'tenant.id');

        return $consulta;
    }

    private function fila(Empresa $e): array
    {
        return [
            'id' => $e->id,
            'razon_social' => $e->razon_social,
            'ruc' => $e->ruc,
            'estado' => $e->estado,
            'alta' => $e->fecha_alta->toIso8601String(),
            'usuarios' => (int) $e->usuarios,
            'unidades' => (int) $e->unidades,
        ];
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + ['estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))]]);
    }

    private function motivo(Request $request): string
    {
        return trim($request->validate(['motivo' => ['required', 'string', 'min:5', 'max:300']], ['motivo.min' => 'Explique el motivo con un poco más de detalle.'])['motivo']);
    }

    private function responder(array $datos = [], int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => (object) $datos, 'meta' => (object) []], $estado);
    }
}
