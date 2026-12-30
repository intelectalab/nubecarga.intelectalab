<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Dominio\CobroDelPlan;
use App\Modulos\Superadmin\Infraestructura\Modelos\Empresa;
use App\Modulos\Superadmin\Infraestructura\Modelos\PlanDeEmpresa;
use App\Modulos\Superadmin\Infraestructura\Modelos\PlanVersion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Qué plan contrató cada empresa, desde cuándo y a qué precio. */
final class PlanesDeEmpresas
{
    public function __construct(private readonly Bitacora $bitacora) {}

    /**
     * Pone un plan desde una fecha. Reemplaza lo que estuviera previsto desde ese día, y nunca toca lo que rigió antes del plan actual.
     *
     * @param  array{plan: string, precio_centimos: int, modalidad: string, desde: string, nota: ?string}  $datos
     */
    public function asignar(string $empresaId, array $datos, Superadmin $actor, Request $request): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($empresaId, $datos, $actor, $request): void {
            // Con la empresa reservada, dos personas no le ponen dos planes a la vez.
            $empresa = Empresa::lockForUpdate()->findOrFail($empresaId);
            $version = PlanVersion::where('codigo', $datos['plan'])->orderByDesc('version')->firstOrFail();
            $desde = $datos['desde'];

            $actual = $this->alDia($empresaId, self::hoy());
            if ($actual !== null && $desde < $actual->desde->format('Y-m-d')) {
                throw new ErrorDeNegocio('FECHA_ANTERIOR', 'El plan actual empezó el '.$actual->desde->format('d/m/Y').'. Elija esa fecha para corregirlo o una posterior para cambiarlo.', 422, 'desde');
            }
            $antes = $this->alDia($empresaId, $desde);
            if ($antes !== null && [$antes->plan->codigo, $antes->precio_centimos, $antes->modalidad] === [$version->codigo, $datos['precio_centimos'], $datos['modalidad']]) {
                throw new ErrorDeNegocio('SIN_CAMBIOS', 'La empresa ya tiene ese plan a ese precio en esa fecha. Cambie algún dato o cierre la ventana.', 422);
            }

            $reemplazados = PlanDeEmpresa::where('empresa_id', $empresaId)->whereNull('anulado_at')->where('desde', '>=', $desde)
                ->update(['anulado_at' => now(), 'anulado_por' => $actor->id]);
            PlanDeEmpresa::create([
                'empresa_id' => $empresaId,
                'plan_version_id' => $version->id,
                'precio_centimos' => $datos['precio_centimos'],
                'modalidad' => $datos['modalidad'],
                'desde' => $desde,
                'nota' => $datos['nota'],
                'usuario_id' => $actor->id,
            ]);
            $detalle = $version->nombre.', '.CobroDelPlan::enPalabras($datos['precio_centimos'], $datos['modalidad']).', desde el '.Carbon::parse($desde)->format('d/m/Y')
                .($reemplazados > 0 ? '. Reemplaza lo registrado desde esa fecha' : '');
            $this->bitacora->registrar($request, Accion::AsignoPlan, $actor->id, 'tenant', $empresaId, $empresa->razon_social, $detalle);
        });
    }

    /** Solo se anula lo que todavía no empieza. */
    public function anular(string $empresaId, string $id, Superadmin $actor, Request $request): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($empresaId, $id, $actor, $request): void {
            $empresa = Empresa::lockForUpdate()->findOrFail($empresaId);
            $plan = PlanDeEmpresa::with('plan')->where('empresa_id', $empresaId)->findOrFail($id);
            if ($plan->anulado_at !== null || $plan->desde->format('Y-m-d') <= self::hoy()) {
                throw new ErrorDeNegocio('PLAN_NO_ANULABLE', 'Este cambio ya empezó o ya fue anulado. Recargue la página.', 409);
            }
            $plan->update(['anulado_at' => now(), 'anulado_por' => $actor->id]);
            $this->bitacora->registrar($request, Accion::AnuloCambioDePlan, $actor->id, 'tenant', $empresaId, $empresa->razon_social, "{$plan->plan->nombre}, previsto desde el ".$plan->desde->format('d/m/Y'));
        });
    }

    /** @return list<array<string, mixed>> del más reciente al más antiguo, con lo anulado */
    public function historial(string $empresaId): array
    {
        $hoy = self::hoy();
        $siguiente = null; // el que empieza después, sin contar anulados
        $filas = [];
        foreach (PlanDeEmpresa::with(['plan', 'usuario'])->where('empresa_id', $empresaId)->orderByDesc('desde')->orderByDesc('created_at')->orderByDesc('id')->get() as $p) {
            $desde = $p->desde->format('Y-m-d');
            $anulado = $p->anulado_at !== null;
            $filas[] = [
                'id' => $p->id,
                'codigo' => $p->plan->codigo,
                'nombre' => $p->plan->nombre,
                'precio' => ['centimos' => $p->precio_centimos, 'moneda' => $p->moneda],
                'modalidad' => $p->modalidad,
                'desde' => $desde,
                'hasta' => $anulado ? null : $siguiente?->copy()->subDay()->format('Y-m-d'),
                'estado' => match (true) {
                    $anulado => 'ANULADO',
                    $desde > $hoy => 'PROGRAMADO',
                    $siguiente !== null && $siguiente->format('Y-m-d') <= $hoy => 'TERMINADO',
                    default => 'VIGENTE',
                },
                'nota' => $p->nota,
                'persona' => $p->usuario->nombre,
                'fecha' => $p->created_at->toIso8601String(),
            ];
            $siguiente = $anulado ? $siguiente : $p->desde;
        }

        return $filas;
    }

    /**
     * Lo que corresponde hoy por el plan vigente.
     *
     * @param  list<array<string, mixed>>  $historial
     * @return array{centimos: int, moneda: string}|null
     */
    public function alMes(array $historial, int $vehiculos): ?array
    {
        $vigente = array_find($historial, fn (array $p) => $p['estado'] === 'VIGENTE');

        return $vigente === null ? null : ['centimos' => CobroDelPlan::alMes($vigente['precio']['centimos'], $vigente['modalidad'], $vehiculos), 'moneda' => 'PEN'];
    }

    public static function hoy(): string
    {
        return now('America/Lima')->format('Y-m-d');
    }

    private function alDia(string $empresaId, string $dia): ?PlanDeEmpresa
    {
        return PlanDeEmpresa::with('plan')->where('empresa_id', $empresaId)->whereNull('anulado_at')->where('desde', '<=', $dia)->orderByDesc('desde')->first();
    }
}
