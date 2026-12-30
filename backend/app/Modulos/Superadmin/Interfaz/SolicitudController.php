<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Sitio\Aplicacion\ContenidoPublico;
use App\Modulos\Sitio\Dominio\Etapa;
use App\Modulos\Sitio\Dominio\PlanDeInteres;
use App\Modulos\Sitio\Interfaz\DatosDeSolicitud;
use App\Modulos\Superadmin\Aplicacion\Bitacora;
use App\Modulos\Superadmin\Aplicacion\Solicitudes;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\NotaDeSolicitud;
use App\Modulos\Superadmin\Infraestructura\Modelos\Solicitud;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SolicitudController
{
    private const ORDENES = ['fecha' => 'created_at', 'nombre' => 'lower(nombre)', 'empresa' => 'lower(empresa)'];

    /** Las más recientes de cada etapa; el resto se ve en la lista. */
    private const POR_COLUMNA = 30;

    /** @var array<string, string>|null */
    private ?array $nombres = null;

    public function __construct(private readonly Solicitudes $solicitudes, private readonly Bitacora $bitacora) {}

    public function tablero(): JsonResponse
    {
        $valor = 0;
        foreach (Solicitud::where('etapa', '<>', Etapa::Cerrado)->toBase()->selectRaw('plan_interes, count(*) AS cuantas')->groupBy('plan_interes')->get() as $g) {
            $valor += PlanDeInteres::from($g->plan_interes)->valorMensualEstimado() * $g->cuantas;
        }
        $totales = Solicitud::query()->toBase()->selectRaw('etapa, count(*) AS cuantas')->groupBy('etapa')->pluck('cuantas', 'etapa');

        return $this->responder([
            'valor_mensual' => ['centimos' => $valor, 'moneda' => 'PEN'],
            'etapas' => array_map(fn (Etapa $e) => [
                'codigo' => $e->value,
                'nombre' => $e->nombre(),
                'total' => (int) ($totales[$e->value] ?? 0),
                'solicitudes' => Solicitud::where('etapa', $e)->orderByDesc('created_at')->orderBy('id')->limit(self::POR_COLUMNA)->get()->map($this->fila(...)),
            ], Etapa::cases()),
        ]);
    }

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->consulta($filtros), $filtros, $this->fila(...));
    }

    public function ver(string $id): JsonResponse
    {
        $s = Solicitud::withTrashed()->findOrFail($id);

        return $this->responder($this->fila($s) + [
            'mensaje' => $s->mensaje,
            'consentimiento' => ['texto' => $s->consentimiento_texto, 'fecha' => $s->consentimiento_at->toIso8601String()],
            'notas' => $s->notas()->with('usuario')->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn (NotaDeSolicitud $n) => [
                'id' => $n->id, 'texto' => $n->texto, 'persona' => $n->usuario->nombre, 'fecha' => $n->created_at->toIso8601String(),
            ]),
            'historial' => $this->bitacora->historial('solicitud_demo', $id),
        ]);
    }

    public function registrar(Request $request): JsonResponse
    {
        $datos = DatosDeSolicitud::recibir($request, 'Confirme que la persona aceptó que la contacten. Sin eso no se pueden guardar sus datos.');

        return $this->responder(['id' => $this->solicitudes->registrar($datos, $request->attributes->get('superadmin'), $request)], 201);
    }

    public function cambiarEtapa(Request $request, string $id): JsonResponse
    {
        $etapa = Etapa::from($request->validate(['etapa' => ['required', Rule::enum(Etapa::class)]])['etapa']);
        $this->solicitudes->cambiarEtapa($id, $etapa, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function anotar(Request $request, string $id): JsonResponse
    {
        $texto = trim($request->validate(['texto' => ['required', 'string', 'max:1000']], attributes: ['texto' => 'nota'])['texto']);
        $this->solicitudes->anotarSeguimiento($id, $texto, $request->attributes->get('superadmin'));

        return $this->responder(estado: 201);
    }

    public function archivar(Request $request, string $id): JsonResponse
    {
        $this->solicitudes->archivar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function restaurar(Request $request, string $id): JsonResponse
    {
        $this->solicitudes->restaurar($id, $request->attributes->get('superadmin'), $request);

        return $this->responder();
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $consulta = $this->consulta($this->filtros($request));
        $this->bitacora->registrar($request, Accion::Exporto, $request->attributes->get('superadmin')->id, sobre: 'Solicitudes');
        $filas = (function () use ($consulta) {
            foreach ($consulta->lazy(500) as $s) {
                $tono = match ($s->etapa) {
                    Etapa::Cerrado => 'ok',
                    Etapa::Nuevo => 'critico',
                    default => 'neutro',
                };
                yield [$s->created_at->setTimezone('America/Lima'), $s->nombre, $s->empresa, $s->ruc, $s->telefono, $s->email, $s->flota->nombre(), $this->nombreDelPlan($s), new Marca($s->etapa->nombre(), $tono), $s->mensaje];
            }
        })();

        return LibroExcel::descargar('solicitudes-'.now('America/Lima')->format('Y-m-d').'.xlsx', 'Solicitudes de demostración', 'Superadmin, '.now('America/Lima')->format('d/m/Y H:i').'.',
            ['Recibida' => 19, 'Contacto' => 28, 'Empresa' => 34, 'RUC' => 15, 'WhatsApp' => 18, 'Correo' => 32, 'Unidades' => 14, 'Plan de interés' => 18, 'Etapa' => 16, 'Qué necesita' => 60], $filas);
    }

    private function consulta(array $filtros): Builder
    {
        $consulta = Solicitud::query()
            ->when(($filtros['etapa'] ?? null) === 'ARCHIVADA', fn (Builder $c) => $c->onlyTrashed())
            ->when(Etapa::tryFrom($filtros['etapa'] ?? ''), fn (Builder $c, Etapa $e) => $c->where('etapa', $e))
            ->when($filtros['plan'] ?? null, fn (Builder $c, string $p) => $c->where('plan_interes', $p))
            ->when($filtros['desde'] ?? null, fn (Builder $c, string $d) => $c->where('created_at', '>=', Carbon::parse($d, 'America/Lima')->startOfDay()->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $c, string $h) => $c->where('created_at', '<', Carbon::parse($h, 'America/Lima')->addDay()->startOfDay()->utc()));
        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['nombre', 'empresa', 'email', "coalesce(ruc, '')", "coalesce(telefono, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'fecha'], $filtros['direccion'] ?? 'desc', 'id');

        return $consulta;
    }

    private function fila(Solicitud $s): array
    {
        return [
            'id' => $s->id,
            'nombre' => $s->nombre,
            'empresa' => $s->empresa,
            'ruc' => $s->ruc,
            'telefono' => $s->telefono,
            'correo' => $s->email,
            'flota' => $s->flota->nombre(),
            'plan' => $this->nombreDelPlan($s),
            'etapa' => ['codigo' => $s->etapa->value, 'nombre' => $s->etapa->nombre()],
            'origen' => $s->origen,
            'fecha' => $s->created_at->toIso8601String(),
            'archivada' => $s->trashed(),
            'empresa_id' => $s->empresa_id,
        ];
    }

    /** El plan puede cambiar de nombre en la página: aquí se ve con el de hoy. */
    private function nombreDelPlan(Solicitud $s): string
    {
        $this->nombres ??= ContenidoPublico::nombresDePlanes('pgsql_plataforma');

        return $this->nombres[$s->plan_interes->value];
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(self::ORDENES)) + [
            'etapa' => ['nullable', Rule::in([...array_column(Etapa::cases(), 'value'), 'ARCHIVADA'])],
            'plan' => ['nullable', Rule::enum(PlanDeInteres::class)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    private function responder(array $datos = [], int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => (object) $datos, 'meta' => (object) []], $estado);
    }
}
