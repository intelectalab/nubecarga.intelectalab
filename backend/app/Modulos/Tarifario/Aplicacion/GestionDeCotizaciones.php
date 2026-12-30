<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Dinero;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Dominio\MotivoDeRechazo;
use App\Modulos\Tarifario\Infraestructura\EnviarCotizacion;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\EnvioDeCotizacion;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Guardar, emitir, enviar y responder cotizaciones (doc 11). La cuenta siempre la hace el servidor con las tarifas de hoy. */
final class GestionDeCotizaciones
{
    public function __construct(private readonly SimuladorDeFlete $simulador, private readonly ArmadoDeCotizacion $armado, private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @param array<string, mixed> $datos ya validados: los de Cotizacion::DATOS más recargos y precio_centimos */
    public function calcular(array $datos, int $km): array
    {
        return $this->simulador->simular($datos['ruta_id'], $km, Arr::only($datos, ['unidad', 'tipo_carga', 'cliente_id', 'peso_kg', 'cantidad', 'precio_centimos', 'vuelve_vacio', 'recargos']) + ['costo_km_centimos' => null], true, ListaDeTarifas::hoy());
    }

    /** Sin guardar: para ver el PDF antes de emitir. */
    public function vistaPrevia(array $datos, Usuario $actor): string
    {
        return $this->armado->pdf($this->llenar(new Cotizacion, $datos)[0], $actor);
    }

    /** @param int|null $totalVisto el total que la persona tenía en pantalla: con otro no se emite */
    public function guardar(?string $id, array $datos, bool $emitir, ?int $totalVisto, Request $request): Cotizacion
    {
        return DB::transaction(function () use ($id, $datos, $emitir, $totalVisto, $request): Cotizacion {
            $actor = $request->user();
            $c = $id === null ? (new Cotizacion)->forceFill(['creada_por' => $actor->id]) : $this->buscar($actor, $id);
            if ($c->numero !== null) {
                throw new ErrorDeNegocio('YA_EMITIDA', "Esta cotización ya se emitió como {$c->nombre()} y no se puede cambiar. Duplíquela para corregirla.", 409);
            }
            [$c, $alcanza] = $this->llenar($c, $datos);
            if ($emitir) {
                $this->emitir($c, $alcanza, $totalVisto, $actor);
            }
            $c->save();
            if ($emitir) {
                $this->auditoria->registrar('EMITIO_COTIZACION', 'cotizacion', $c->id, $actor->id, despues: $this->foto($c) + ['valida_hasta' => $c->valida_hasta] + array_filter(['motivo_bajo_costo' => $c->motivo_bajo_costo]), request: $request);
            }

            return $c;
        });
    }

    /** Solo un borrador: queda guardado como dado de baja, pero ya no se ve en ninguna parte. */
    public function descartar(string $id, Request $request): void
    {
        DB::transaction(function () use ($id, $request): void {
            $actor = $request->user();
            $c = $this->buscar($actor, $id);
            if ($c->numero !== null) {
                throw new ErrorDeNegocio('YA_EMITIDA', "Esta cotización ya se emitió como {$c->nombre()} y no se puede descartar. Si el cliente no la quiere, márquela como rechazada.", 409);
            }
            $c->delete();
            $this->auditoria->registrar('DESCARTO_COTIZACION', 'cotizacion', $c->id, $actor->id, antes: [
                'nombre' => $c->nombre(), 'cliente' => Cliente::withTrashed()->whereKey($c->cliente_id)->value('razon_social'), 'ruta' => Ruta::withTrashed()->whereKey($c->ruta_id)->value('nombre'), 'total' => $c->total_centimos,
            ], request: $request);
        });
    }

    /** @return array{Cotizacion, ?bool} con su cuenta, y si el precio cubre el costo */
    private function llenar(Cotizacion $c, array $datos): array
    {
        $ruta = Ruta::where('estado', 'ACTIVO')->find($datos['ruta_id']) ?? throw new ErrorDeNegocio('RUTA_NO_DISPONIBLE', 'Esa ruta no existe o está inactiva. Elija otra de la lista.', 422, 'ruta_id');
        if (! Cliente::where('estado', 'ACTIVO')->whereKey($datos['cliente_id'])->exists()) {
            throw new ErrorDeNegocio('CLIENTE_NO_DISPONIBLE', 'Ese cliente no existe o está inactivo. Elija otro de la lista.', 422, 'cliente_id');
        }
        $r = $this->calcular($datos, $ruta->km_reales);
        if ($r['flete']['origen'] === null) {
            throw new ErrorDeNegocio('SIN_PRECIO', "No hay tarifa para esta ruta con {$datos['unidad']}. Escriba el precio del flete.", 422, 'precio_centimos');
        }
        if ($r['cuenta'] === null) {
            throw $r['flete']['modelo'] === 'TONELADA'
                ? new ErrorDeNegocio('FALTA_EL_PESO', 'Esta tarifa es por tonelada. Escriba el peso de la carga.', 422, 'peso_kg')
                : new ErrorDeNegocio('FALTA_LA_CANTIDAD', 'Esta tarifa es por '.mb_strtolower($r['flete']['modelo']).'. Escriba la cantidad.', 422, 'cantidad');
        }
        $costo = $r['costo']['monto'] ?? null;
        $c->fill([
            // Solo se conserva si de verdad queda por debajo del costo.
            'motivo_bajo_costo' => $r['alcanza'] === false ? $datos['motivo_bajo_costo'] : null,
            'cantidad' => in_array($r['flete']['modelo'] ?? null, ['PALETA', 'BULTO'], true) ? $datos['cantidad'] : null,
        ] + $datos);
        $c->forceFill([
            'km' => $ruta->km_reales, 'tarifa_id' => $r['flete']['tarifa_id'] ?? null, 'flete_centimos' => $r['flete']['monto'], 'recargos' => $r['cuenta']['recargos'],
            'subtotal_centimos' => $r['cuenta']['subtotal'], 'porcentaje_igv' => $r['cuenta']['porcentaje_igv'], 'igv_centimos' => $r['cuenta']['igv'], 'total_centimos' => $r['cuenta']['total'],
            'costo_centimos' => $costo,
        ]);

        return [$c, $r['alcanza']];
    }

    private function emitir(Cotizacion $c, ?bool $alcanza, ?int $totalVisto, Usuario $actor): void
    {
        // Alguien pudo cambiar la tarifa mientras se cotizaba.
        if ($totalVisto !== $c->total_centimos) {
            throw new ErrorDeNegocio('PRECIO_CAMBIO', 'El precio cambió mientras cotizaba. El total ahora es '.Dinero::escrito($c->total_centimos).': revíselo y vuelva a emitir.', 409, 'total_centimos');
        }
        if ($alcanza === false && $c->motivo_bajo_costo === null) {
            throw new ErrorDeNegocio('FALTA_EL_MOTIVO', 'El precio no cubre el costo estimado. Escriba por qué se ofrece así.', 422, 'motivo_bajo_costo');
        }
        // Un número a la vez por empresa. Cuenta también las dadas de baja: nunca se repite.
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['cotizaciones:'.$this->contexto->idObligatorio()]);
        $c->forceFill([
            'numero' => 1 + (int) Cotizacion::withTrashed()->max('numero'), 'estado' => 'EMITIDA', 'emitida_por' => $actor->id, 'emitida_en' => now(),
            'documento' => $this->armado->contenido($c, $actor),
        ]);
    }

    /** @param array{para: string, copia: ?string, mensaje: string} $datos ya validados */
    public function enviar(string $id, array $datos, Request $request): void
    {
        DB::transaction(function () use ($id, $datos, $request): void {
            $actor = $request->user();
            $c = $this->buscar($actor, $id);
            $this->exigir($c->vista()->impideEnviar());
            $envio = EnvioDeCotizacion::create($datos + ['cotizacion_id' => $c->id, 'enviado_por' => $actor->id]);
            $this->auditoria->registrar('ENVIO_COTIZACION', 'cotizacion', $c->id, $actor->id, despues: $this->foto($c) + array_filter(Arr::only($datos, ['para', 'copia'])), request: $request);
            EnviarCotizacion::dispatch($actor->tenant_id, $envio->id)->afterCommit();
        });
    }

    public function aceptar(string $id, Request $request): void
    {
        $this->responder($id, null, $request);
    }

    public function rechazar(string $id, MotivoDeRechazo $motivo, Request $request): void
    {
        $this->responder($id, $motivo, $request);
    }

    private function responder(string $id, ?MotivoDeRechazo $motivo, Request $request): void
    {
        DB::transaction(function () use ($id, $motivo, $request): void {
            $actor = $request->user();
            $c = $this->buscar($actor, $id);
            $this->exigir($motivo === null ? $c->vista()->impideAceptar() : $c->vista()->impideRechazar());
            $c->forceFill(['estado' => $motivo === null ? 'ACEPTADA' : 'RECHAZADA', 'motivo_rechazo' => $motivo, 'respondida_por' => $actor->id, 'respondida_en' => now()])->save();
            $this->auditoria->registrar($motivo === null ? 'ACEPTO_COTIZACION' : 'RECHAZO_COTIZACION', 'cotizacion', $c->id, $actor->id, despues: $this->foto($c) + ($motivo === null ? [] : ['motivo_rechazo' => $motivo->value]), request: $request);
        });
    }

    private function exigir(?string $impedimento): void
    {
        if ($impedimento !== null) {
            throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $impedimento, 409);
        }
    }

    /** Bloqueada, para que dos personas no la cambien a la vez. */
    private function buscar(Usuario $actor, string $id): Cotizacion
    {
        return Cotizacion::query()->visiblePara($actor)->lockForUpdate()->findOrFail($id);
    }

    private function foto(Cotizacion $c): array
    {
        return ['nombre' => $c->nombre(), 'cliente' => $c->documento['cliente']['nombre'], 'ruta' => $c->documento['ruta'], 'total' => $c->total_centimos];
    }
}
