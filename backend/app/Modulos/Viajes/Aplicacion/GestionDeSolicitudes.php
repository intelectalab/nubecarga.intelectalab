<?php

namespace App\Modulos\Viajes\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Viajes\Dominio\EstadoDeSolicitud;
use App\Modulos\Viajes\Dominio\UnidadDeMedida;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Los pedidos de los clientes (doc 07): se registran a mano o nacen de una cotización aceptada. */
final class GestionDeSolicitudes
{
    public function __construct(private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @param array<string, mixed> $datos ya validados */
    public function guardar(?string $id, array $datos, Request $request): SolicitudDeFlete
    {
        return DB::transaction(function () use ($id, $datos, $request): SolicitudDeFlete {
            $actor = $request->user();
            $s = $id === null ? (new SolicitudDeFlete)->forceFill(['creada_por' => $actor->id]) : $this->pendiente($actor, $id, 'cambiar');
            $antes = $id === null ? null : $this->foto($s);
            if ($s->cotizacion_id !== null) {
                // Es lo que se acordó: el precio vale para ese cliente, esa ruta y esa carga.
                $datos = $s->only(['cliente_id', 'ruta_id', 'tipo_carga']) + $datos;
            }
            self::exigirActivos($s, $datos);
            $s->fill($datos);
            if ($id === null) {
                $this->numerar($s);
            }
            $s->save();
            if ($antes !== $this->foto($s)) {
                $this->auditoria->registrar($id === null ? 'CREO_SOLICITUD' : 'MODIFICO', 'solicitud_flete', $s->id, $actor->id, $antes, $this->foto($s), $request);
            }

            return $s;
        });
    }

    /** Lleva todo lo cotizado; solo falta saber cuándo se necesita. */
    public function desdeCotizacion(string $cotizacionId, string $fecha, Request $request): SolicitudDeFlete
    {
        return DB::transaction(function () use ($cotizacionId, $fecha, $request): SolicitudDeFlete {
            $actor = $request->user();
            $c = Cotizacion::query()->visiblePara($actor)->lockForUpdate()->findOrFail($cotizacionId);
            if ($c->estado !== 'ACEPTADA') {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', 'Primero marque la cotización como aceptada por el cliente.', 409);
            }
            if ($otra = SolicitudDeFlete::where('cotizacion_id', $c->id)->where('estado', '<>', 'ANULADA')->first()) {
                throw new ErrorDeNegocio('YA_TIENE_SOLICITUD', "Esta cotización ya tiene la solicitud {$otra->nombre()}.", 409);
            }
            $ruta = Ruta::withTrashed()->findOrFail($c->ruta_id);
            $medida = match (true) {
                $c->cantidad !== null => $c->tarifa_id !== null && DB::table('tarifa')->where('id', $c->tarifa_id)->value('modelo') === 'BULTO' ? UnidadDeMedida::Bulto : UnidadDeMedida::Paleta,
                $c->peso_kg !== null => UnidadDeMedida::Tonelada,
                default => null,
            };
            $s = new SolicitudDeFlete([
                'sucursal_id' => $c->sucursal_id, 'cliente_id' => $c->cliente_id, 'ruta_id' => $c->ruta_id, 'origen_ubigeo' => $ruta->origen_ubigeo, 'destino_ubigeo' => $ruta->destino_ubigeo,
                'tipo_carga' => $c->tipo_carga, 'descripcion_carga' => $c->detalle_carga, 'peso_canonico_kg' => $c->peso_kg, 'unidad_medida' => $medida?->value,
                'cantidad_declarada' => $medida === UnidadDeMedida::Tonelada ? $c->peso_kg / 1000 : $c->cantidad, 'fecha_requerida' => $fecha,
            ]);
            $s->forceFill(['cotizacion_id' => $c->id, 'creada_por' => $actor->id]);
            $this->numerar($s);
            $s->save();
            $this->auditoria->registrar('CREO_SOLICITUD', 'solicitud_flete', $s->id, $actor->id, despues: $this->foto($s) + ['cotizacion' => $c->nombre()], request: $request);

            return $s;
        });
    }

    public function anular(string $id, string $motivo, Request $request): void
    {
        DB::transaction(function () use ($id, $motivo, $request): void {
            $actor = $request->user();
            $s = $this->pendiente($actor, $id, 'anular');
            $s->forceFill(['estado' => EstadoDeSolicitud::Anulada, 'motivo_anulacion' => $motivo])->save();
            $this->auditoria->registrar('ANULO_SOLICITUD', 'solicitud_flete', $s->id, $actor->id, despues: $this->foto($s) + ['motivo' => $motivo], request: $request);
        });
    }

    /** Solo se comprueba lo que se elige ahora: lo que ya estaba guardado puede haberse desactivado después. */
    public static function exigirActivos(object $guardado, array $datos): void
    {
        if ($datos['cliente_id'] !== null && $guardado->cliente_id !== $datos['cliente_id'] && ! Cliente::where('estado', 'ACTIVO')->whereKey($datos['cliente_id'])->exists()) {
            throw new ErrorDeNegocio('CLIENTE_NO_DISPONIBLE', 'Ese cliente no existe o está inactivo. Elija otro de la lista.', 422, 'cliente_id');
        }
        if ($guardado->ruta_id !== $datos['ruta_id'] && ! Ruta::where('estado', 'ACTIVO')->whereKey($datos['ruta_id'])->exists()) {
            throw new ErrorDeNegocio('RUTA_NO_DISPONIBLE', 'Esa ruta no existe o está inactiva. Elija otra de la lista.', 422, 'ruta_id');
        }
    }

    private function pendiente(Usuario $actor, string $id, string $accion): SolicitudDeFlete
    {
        $s = SolicitudDeFlete::query()->visiblePara($actor)->lockForUpdate()->findOrFail($id);
        if ($s->estado !== EstadoDeSolicitud::Pendiente) {
            throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $s->estado === EstadoDeSolicitud::Anulada
                ? "La solicitud {$s->nombre()} está anulada y no se puede {$accion}."
                : "La solicitud {$s->nombre()} ya tiene una orden de viaje y no se puede {$accion}. Haga el cambio en la orden.", 409);
        }

        return $s;
    }

    /** Un número a la vez por empresa. Nunca se repite. */
    private function numerar(SolicitudDeFlete $s): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['solicitudes:'.$this->contexto->idObligatorio()]);
        $s->forceFill(['numero' => 1 + (int) SolicitudDeFlete::withTrashed()->max('numero')]);
    }

    private function foto(SolicitudDeFlete $s): array
    {
        return [
            'nombre' => $s->nombre(), 'cliente' => Cliente::withTrashed()->whereKey($s->cliente_id)->value('razon_social'), 'ruta' => Ruta::withTrashed()->whereKey($s->ruta_id)->value('nombre'),
            'tipo_carga' => $s->tipo_carga, 'peso' => $s->peso_canonico_kg, 'fecha_requerida' => $s->fecha_requerida, 'origen' => $s->origen_direccion, 'destino' => $s->destino_direccion,
        ];
    }
}
