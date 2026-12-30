<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Tarifario\Dominio\Vigencia;
use App\Modulos\Tarifario\Infraestructura\AvisarCambioDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Alta, cierre y anulación de lo que rige entre dos fechas: tarifas, recargos y costos (docs 11 y 19). Lo registrado nunca se edita.
 *
 * @template M of Model
 */
abstract class GestionDeVigencias
{
    public function __construct(private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @return class-string<M> usa ConVigencia */
    abstract protected function modelo(): string;

    /** Cómo se le dice en los mensajes: «precio», «costo». */
    abstract protected function que(): string;

    /** Final de sus acciones en la auditoría: CREO_TARIFA, CERRO_TARIFA… */
    abstract protected function sufijo(): string;

    /** Con nombres y no identificadores: la auditoría debe entenderse aunque algo cambie de nombre. */
    abstract protected function foto(Model $registro): array;

    /** @return list<string> con esto igual, es el mismo valor */
    abstract protected function valores(): array;

    /**
     * @param  array<string, mixed>  $datos  ya validados
     * @return M
     */
    public function crear(array $datos, Request $request): Model
    {
        return $this->deAUno(function () use ($datos, $request): Model {
            $anterior = $this->loQueReemplaza($datos);
            if ($anterior !== null) {
                if (Arr::only($anterior->getAttributes(), [...$this->valores(), 'vigencia_hasta']) == Arr::only($datos, [...$this->valores(), 'vigencia_hasta'])) {
                    throw new ErrorDeNegocio('YA_RIGE', "Ese {$this->que()} ya rige desde el ".Vigencia::escrita($anterior->vigencia_desde).'. No hace falta registrarlo otra vez.', 422, $this->campoDelValor($datos));
                }
                $datos += ['reemplaza_id' => $anterior->id, 'reemplaza_hasta' => $anterior->vigencia_hasta];
                $this->terminar($anterior, Vigencia::diaAntes($datos['vigencia_desde']), 'CERRO', $request);
            }
            $registro = $this->modelo()::create($datos + ['creada_por' => $request->user()->id]);
            $this->anotar('CREO', $registro, null, $this->foto($registro), $request);

            return $registro;
        });
    }

    /**
     * Lo que rige cuando empieza lo nuevo y se cerrará el día antes. Si hay otro que empieza después, no se puede continuar.
     *
     * @param  array<string, mixed>  $datos
     * @return M|null
     */
    public function loQueReemplaza(array $datos): ?Model
    {
        $nueva = new Vigencia($datos['vigencia_desde'], $datos['vigencia_hasta']);
        $anterior = null;
        foreach ($this->modelo()::paraLoMismo($datos)->whereNull('anulada_en')->orderBy('vigencia_desde')->get() as $otra) {
            if (! $otra->vigencia()->cruza($nueva)) {
                continue;
            }
            if ($otra->vigencia_desde >= $nueva->desde) {
                $dia = Vigencia::escrita($otra->vigencia_desde);
                throw new ErrorDeNegocio('HAY_POSTERIOR', "Ya hay otro {$this->que()} para lo mismo que empieza el {$dia}. Anúlelo primero, o elija fechas que no se crucen con él.", 422, 'vigencia_desde');
            }
            $anterior = $otra;
        }

        return $anterior;
    }

    public function cerrar(string $id, string $ultimoDia, Request $request): void
    {
        $this->deAUno(function () use ($id, $ultimoDia, $request): void {
            $registro = $this->modelo()::lockForUpdate()->findOrFail($id);
            $this->exigirQueSiga($registro);
            $primero = max(ListaDeTarifas::hoy(), $registro->vigencia_desde);
            if ($ultimoDia < $primero) {
                throw new ErrorDeNegocio('FECHA_PASADA', 'El último día no puede ser antes del '.Vigencia::escrita($primero).'.', 422, 'vigencia_hasta');
            }
            if ($registro->vigencia_hasta !== null && $ultimoDia >= $registro->vigencia_hasta) {
                throw new ErrorDeNegocio('YA_TERMINA_ANTES', "Este {$this->que()} ya termina el ".Vigencia::escrita($registro->vigencia_hasta).'. Elija un día anterior o, para continuar, registre otro desde el día siguiente.', 422, 'vigencia_hasta');
            }
            $this->terminar($registro, $ultimoDia, 'CERRO', $request);
        });
    }

    /** Solo lo que todavía no completó un día. Lo que había cerrado vuelve a regir como estaba. */
    public function anular(string $id, Request $request): void
    {
        $this->deAUno(function () use ($id, $request): void {
            $registro = $this->modelo()::lockForUpdate()->findOrFail($id);
            $this->exigirQueSiga($registro);
            if ($registro->vigencia_desde < ListaDeTarifas::hoy()) {
                throw new ErrorDeNegocio('YA_USADO', "Este {$this->que()} rige desde el ".Vigencia::escrita($registro->vigencia_desde).' y ya no se puede anular. Ciérrelo o registre otro.', 409);
            }
            $posterior = $this->modelo()::paraLoMismo($registro->only($this->modelo()::CLAVE))->whereNull('anulada_en')->where('vigencia_desde', '>', $registro->vigencia_desde)->min('vigencia_desde');
            if ($posterior !== null) {
                throw new ErrorDeNegocio('HAY_POSTERIOR', "Hay otro {$this->que()} para lo mismo que empieza el ".Vigencia::escrita($posterior).'. Anule primero ese.', 409);
            }
            $antes = $this->foto($registro);
            $registro->forceFill(['anulada_en' => now(), 'anulada_por' => $request->user()->id])->save();
            $this->anotar('ANULO', $registro, $antes, null, $request);

            $anterior = $registro->reemplaza_id === null ? null : $this->modelo()::lockForUpdate()->find($registro->reemplaza_id);
            // Si alguien la cerró antes por su cuenta, se respeta.
            if ($anterior?->anulada_en === null && $anterior?->vigencia_hasta === Vigencia::diaAntes($registro->vigencia_desde)) {
                $this->terminar($anterior, $registro->reemplaza_hasta, 'REABRIO', $request);
            }
        });
    }

    private function terminar(Model $registro, ?string $ultimoDia, string $accion, Request $request): void
    {
        $antes = $this->foto($registro);
        $registro->forceFill(['vigencia_hasta' => $ultimoDia])->save();
        $this->anotar($accion, $registro, $antes, $this->foto($registro), $request);
    }

    private function exigirQueSiga(Model $registro): void
    {
        if ($registro->anulada_en !== null) {
            throw new ErrorDeNegocio('YA_ANULADO', "Este {$this->que()} ya está anulado.", 409);
        }
        if ($registro->vigencia_hasta !== null && $registro->vigencia_hasta < ListaDeTarifas::hoy()) {
            throw new ErrorDeNegocio('YA_CERRADO', "Este {$this->que()} terminó el ".Vigencia::escrita($registro->vigencia_hasta).' y ya no cambia.', 409);
        }
    }

    /** Los cambios de una empresa van uno por uno: así dos personas no cierran ni reemplazan lo mismo. */
    private function deAUno(callable $accion): mixed
    {
        return DB::transaction(function () use ($accion): mixed {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['tarifas:'.$this->contexto->idObligatorio()]);

            return $accion();
        });
    }

    private function campoDelValor(array $datos): string
    {
        return ($datos['precio_centimos'] ?? null) === null ? 'porcentaje_centesimos' : 'precio_centimos';
    }

    private function anotar(string $accion, Model $registro, ?array $antes, ?array $despues, Request $request): void
    {
        $desde = now()->toIso8601String();
        $this->auditoria->registrar("{$accion}_{$this->sufijo()}", $registro->getTable(), $registro->id, $request->user()->id, $antes, $despues, $request);
        AvisarCambioDeTarifas::dispatch($request->user()->tenant_id, $request->user()->id, $desde)->delay(now()->addMinutes(AvisarCambioDeTarifas::MINUTOS))->afterCommit();
    }
}
