<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Dominio\Vigencia;
use App\Modulos\Tarifario\Infraestructura\AvisarCambioDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Modelos\Tarifa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Alta, cierre y anulación de tarifas (docs 11 y 19). El precio registrado nunca se cambia. */
final class GestionDeTarifas
{
    public function __construct(private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @param array{ruta_id: string, cliente_id: ?string, unidad: string, tipo_carga: ?string, modelo: string, precio_centimos: int, vigencia_desde: string, vigencia_hasta: ?string} $datos ya validados */
    public function crear(array $datos, Request $request): Tarifa
    {
        return $this->deAUno(function () use ($datos, $request): Tarifa {
            $anterior = $this->laQueReemplaza($datos);
            if ($anterior !== null) {
                if ($anterior->modelo->value === $datos['modelo'] && $anterior->precio_centimos === $datos['precio_centimos'] && $anterior->vigencia_hasta === $datos['vigencia_hasta']) {
                    throw new ErrorDeNegocio('TARIFA_IGUAL', 'Ese precio ya rige desde el '.Vigencia::escrita($anterior->vigencia_desde).'. No hace falta registrarlo otra vez.', 422, 'precio_centimos');
                }
                $datos += ['reemplaza_id' => $anterior->id, 'reemplaza_hasta' => $anterior->vigencia_hasta];
                $this->terminar($anterior, Vigencia::diaAntes($datos['vigencia_desde']), 'CERRO_TARIFA', $request);
            }
            $tarifa = Tarifa::create($datos + ['creada_por' => $request->user()->id]);
            $this->registrar('CREO_TARIFA', $tarifa, null, $this->foto($tarifa), $request);

            return $tarifa;
        });
    }

    /**
     * La que rige cuando empieza la nueva y se cerrará el día antes. Si hay otra que empieza después, no se puede continuar.
     *
     * @param  array<string, mixed>  $datos
     */
    public function laQueReemplaza(array $datos): ?Tarifa
    {
        $nueva = new Vigencia($datos['vigencia_desde'], $datos['vigencia_hasta']);
        $anterior = null;
        foreach (Tarifa::paraLoMismo($datos)->whereNull('anulada_en')->orderBy('vigencia_desde')->get() as $otra) {
            if (! $otra->vigencia()->cruza($nueva)) {
                continue;
            }
            if ($otra->vigencia_desde >= $nueva->desde) {
                $dia = Vigencia::escrita($otra->vigencia_desde);
                throw new ErrorDeNegocio('TARIFA_POSTERIOR', "Ya hay una tarifa para lo mismo que empieza el {$dia}. Anúlela primero, o elija fechas que no se crucen con ella.", 422, 'vigencia_desde');
            }
            $anterior = $otra;
        }

        return $anterior;
    }

    public function cerrar(string $id, string $ultimoDia, Request $request): void
    {
        $this->deAUno(function () use ($id, $ultimoDia, $request): void {
            $tarifa = Tarifa::lockForUpdate()->findOrFail($id);
            $this->exigirQueSiga($tarifa);
            $primero = max(ListaDeTarifas::hoy(), $tarifa->vigencia_desde);
            if ($ultimoDia < $primero) {
                throw new ErrorDeNegocio('FECHA_PASADA', 'El último día no puede ser antes del '.Vigencia::escrita($primero).'.', 422, 'vigencia_hasta');
            }
            if ($tarifa->vigencia_hasta !== null && $ultimoDia >= $tarifa->vigencia_hasta) {
                throw new ErrorDeNegocio('YA_TERMINA_ANTES', 'Esta tarifa ya termina el '.Vigencia::escrita($tarifa->vigencia_hasta).'. Elija un día anterior o, para continuar, registre un precio nuevo desde el día siguiente.', 422, 'vigencia_hasta');
            }
            $this->terminar($tarifa, $ultimoDia, 'CERRO_TARIFA', $request);
        });
    }

    /** Solo la que todavía no completó un día. La que había cerrado vuelve a regir como estaba. */
    public function anular(string $id, Request $request): void
    {
        $this->deAUno(function () use ($id, $request): void {
            $tarifa = Tarifa::lockForUpdate()->findOrFail($id);
            $this->exigirQueSiga($tarifa);
            if ($tarifa->vigencia_desde < ListaDeTarifas::hoy()) {
                throw new ErrorDeNegocio('TARIFA_YA_USADA', 'Esta tarifa rige desde el '.Vigencia::escrita($tarifa->vigencia_desde).' y ya no se puede anular. Ciérrela o registre un precio nuevo.', 409);
            }
            $posterior = Tarifa::paraLoMismo($tarifa->only(Tarifa::CLAVE))->whereNull('anulada_en')->where('vigencia_desde', '>', $tarifa->vigencia_desde)->min('vigencia_desde');
            if ($posterior !== null) {
                throw new ErrorDeNegocio('TARIFA_POSTERIOR', 'Hay otra tarifa para lo mismo que empieza el '.Vigencia::escrita($posterior).'. Anule primero esa.', 409);
            }
            $antes = $this->foto($tarifa);
            $tarifa->forceFill(['anulada_en' => now(), 'anulada_por' => $request->user()->id])->save();
            $this->registrar('ANULO_TARIFA', $tarifa, $antes, null, $request);

            $anterior = $tarifa->reemplaza_id === null ? null : Tarifa::lockForUpdate()->find($tarifa->reemplaza_id);
            // Si alguien la cerró antes por su cuenta, se respeta.
            if ($anterior?->anulada_en === null && $anterior?->vigencia_hasta === Vigencia::diaAntes($tarifa->vigencia_desde)) {
                $this->terminar($anterior, $tarifa->reemplaza_hasta, 'REABRIO_TARIFA', $request);
            }
        });
    }

    private function terminar(Tarifa $tarifa, ?string $ultimoDia, string $accion, Request $request): void
    {
        $antes = $this->foto($tarifa);
        $tarifa->forceFill(['vigencia_hasta' => $ultimoDia])->save();
        $this->registrar($accion, $tarifa, $antes, $this->foto($tarifa), $request);
    }

    private function exigirQueSiga(Tarifa $tarifa): void
    {
        if ($tarifa->anulada_en !== null) {
            throw new ErrorDeNegocio('TARIFA_ANULADA', 'Esta tarifa ya está anulada.', 409);
        }
        if ($tarifa->vigencia_hasta !== null && $tarifa->vigencia_hasta < ListaDeTarifas::hoy()) {
            throw new ErrorDeNegocio('TARIFA_CERRADA', 'Esta tarifa terminó el '.Vigencia::escrita($tarifa->vigencia_hasta).' y ya no cambia.', 409);
        }
    }

    /** Los cambios de tarifas de una empresa van uno por uno: así dos personas no cierran ni reemplazan la misma. */
    private function deAUno(callable $accion): mixed
    {
        return DB::transaction(function () use ($accion): mixed {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['tarifas:'.$this->contexto->idObligatorio()]);

            return $accion();
        });
    }

    /** Con nombres y no identificadores: la auditoría debe entenderse aunque la ruta cambie de nombre. */
    private function foto(Tarifa $t): array
    {
        return [
            'nombre' => Ruta::withTrashed()->whereKey($t->ruta_id)->value('nombre').', '.$t->unidad,
            'convenio' => $t->cliente_id === null ? null : Cliente::withTrashed()->whereKey($t->cliente_id)->value('razon_social'),
            'tipo_carga' => $t->tipo_carga, 'cobro' => $t->modelo->value, 'precio' => $t->precio_centimos,
            'desde' => $t->vigencia_desde, 'hasta' => $t->vigencia_hasta,
        ];
    }

    private function registrar(string $accion, Tarifa $tarifa, ?array $antes, ?array $despues, Request $request): void
    {
        $desde = now()->toIso8601String();
        $this->auditoria->registrar($accion, 'tarifa', $tarifa->id, $request->user()->id, $antes, $despues, $request);
        AvisarCambioDeTarifas::dispatch($request->user()->tenant_id, $request->user()->id, $desde)->delay(now()->addMinutes(AvisarCambioDeTarifas::MINUTOS))->afterCommit();
    }
}
