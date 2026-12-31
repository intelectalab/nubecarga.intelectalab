<?php

namespace App\Modulos\Viajes\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Dinero;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Dominio\DocumentoRelacionado;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Dominio\EstadoDeSolicitud;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Disponibilidad;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\SolicitudDeFlete;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Guardar, programar y corregir órdenes de viaje antes de que salgan (doc 07). */
final class GestionDeViajes
{
    /** Lo que hace falta para programar, y cómo se pide. Después, lo propio de cada modalidad. */
    private const OBLIGATORIOS = [
        'peso_canonico_kg' => 'Escriba el peso de la carga.',
        'origen_direccion' => 'Escriba la dirección donde se recoge la carga.',
        'destino_direccion' => 'Escriba la dirección donde se entrega.',
        'fecha_programada' => 'Elija cuándo sale.',
        'fecha_fin_estimada' => 'Elija cuándo termina el viaje.',
    ];

    private const POR_MODALIDAD = [
        'PROPIO' => ['vehiculo_id' => 'Elija la unidad.', 'conductor_id' => 'Elija el conductor.'],
        'TERCERIZADO' => ['tercero_id' => 'Elija al transportista.', 'unidad_tercero' => 'Elija con qué tipo de unidad irá.', 'costo_tercero_centimos' => 'Escriba cuánto se le paga al transportista.'],
    ];

    public function __construct(private readonly RevisionDeViaje $revision, private readonly Disponibilidad $disponibilidad, private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /**
     * Lo que sale de la solicitud no se cambia desde la orden.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function conSolicitud(array $datos, ?SolicitudDeFlete $s): array
    {
        if ($s !== null && $datos['carga_propia']) {
            throw new ErrorDeNegocio('TIENE_SOLICITUD', 'Esta orden sale de la solicitud de un cliente: no puede ser carga propia. Haga una orden nueva.', 422, 'carga_propia');
        }

        return $s === null ? $datos : $s->only(['cliente_id', 'ruta_id', 'tipo_carga']) + $datos;
    }

    /**
     * @param  array<string, mixed>  $datos  ya validados: Viaje::DATOS más unidad_tercero, precio_centimos y recargos
     * @param  int|null  $subtotalVisto  el precio que la persona tenía en pantalla: con otro no se programa
     */
    public function guardar(?string $id, array $datos, ?string $solicitudId, bool $programar, ?int $subtotalVisto, Request $request): Viaje
    {
        return $this->disponibilidad->sinCruces(fn (): Viaje => $this->guardarDentro($id, $datos, $solicitudId, $programar, $subtotalVisto, $request),
            'Otra persona acaba de asignar esa unidad o ese conductor en las mismas fechas. Elija otro.');
    }

    /**
     * Mover una orden programada a otra unidad, conductor o salida, con las mismas reglas que al editarla. Dura lo mismo.
     *
     * @param  array{fecha_programada: CarbonImmutable, vehiculo_id: string, remolque_id: ?string, conductor_id: string}  $cambio
     */
    public function mover(string $id, array $cambio, ?int $subtotalVisto, Request $request): void
    {
        $this->disponibilidad->sinCruces(function () use ($id, $cambio, $subtotalVisto, $request): void {
            $this->guardarDentro($id, $this->conCambio($this->buscar($request->user(), $id), $cambio), null, true, $subtotalVisto, $request);
        }, 'Otra persona acaba de asignar esa unidad o ese conductor en las mismas fechas. Elija otro.');
    }

    /** @return array{Viaje, array<string, mixed>} la orden como está y la revisión de cómo quedaría, con su «fin» */
    public function revisarCambio(Usuario $actor, string $id, array $cambio): array
    {
        $v = Viaje::query()->visiblePara($actor)->findOrFail($id);
        $datos = $this->conCambio($v, $cambio);

        return [$v, $this->revision->revisar($actor, $datos, Ruta::withTrashed()->findOrFail($v->ruta_id)->km_reales, $v->solicitud?->cotizacion, $v->id) + ['fin' => $datos['fecha_fin_estimada']]];
    }

    private function conCambio(Viaje $v, array $cambio): array
    {
        if ($v->estado !== EstadoDeViaje::Programado || $v->esDeTercero()) {
            throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $v->esDeTercero() ? "La {$v->nombre()} la hace otro transportista. Cámbiela desde su ficha." : "La {$v->nombre()} está en «{$v->estado->nombre()}» y ya no se puede mover.", 409);
        }
        EmisionDeGuias::exigirSinGuia($v, 'mover');

        return $v->paraRevisar($cambio + ['fecha_fin_estimada' => $cambio['fecha_programada']->addSeconds((int) $v->fecha_programada->diffInSeconds($v->fecha_fin_estimada))]);
    }

    private function guardarDentro(?string $id, array $datos, ?string $solicitudId, bool $programar, ?int $subtotalVisto, Request $request): Viaje
    {
        $actor = $request->user();
        $v = $id === null ? (new Viaje)->forceFill(['creado_por' => $actor->id]) : $this->buscar($actor, $id);
        if (! $v->estado->seEdita()) {
            throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} está en «{$v->estado->nombre()}» y ya no se puede cambiar.", 409);
        }
        EmisionDeGuias::exigirSinGuia($v, 'cambiar');
        $yaProgramado = $v->estado === EstadoDeViaje::Programado;
        $programar = $programar || $yaProgramado; // Corregir uno programado exige lo mismo que programarlo.
        $antes = $yaProgramado ? $this->foto($v) : null;

        $solicitud = match (true) {
            $v->solicitud_id !== null => SolicitudDeFlete::findOrFail($v->solicitud_id),
            $id === null && $solicitudId !== null => $this->tomarSolicitud($actor, $solicitudId),
            default => null,
        };
        $datos = self::conSolicitud($datos, $solicitud);
        if ($solicitud === null) {
            GestionDeSolicitudes::exigirActivos($v, $datos);
        }
        $ruta = Ruta::withTrashed()->findOrFail($datos['ruta_id']);
        $r = $this->revision->revisar($actor, $datos, $ruta->km_reales, $solicitud?->cotizacion, $v->id);
        if ($programar) {
            $this->exigirCompleto($datos, $r, $subtotalVisto);
        } else {
            $this->exigirQueExistan($datos);
        }
        $this->exigirLocales($v, $datos);

        $v->fill($datos);
        if ($v->carga_propia && $v->documentos_relacionados) {
            // La guía del remitente ahora es la que emite la empresa: la anotada era del cliente.
            $v->forceFill(['remitente_sin_guia' => false, 'documentos_relacionados' => array_values(array_filter($v->documentos_relacionados, fn (array $d) => $d['tipo'] !== DocumentoRelacionado::GuiaRemitente->value))]);
        }
        $v->forceFill([
            'solicitud_id' => $solicitud?->id, 'km' => $ruta->km_reales, 'tramo_anexo_ii_id' => $ruta->tramo_anexo_ii_id,
            'configuracion' => $r['configuracion'], 'carga_util_kg' => $r['combinacion']?->cargaUtilKg, 'carga_util_nominal_kg' => $r['carga_norma'],
            'origen_precio' => $r['precio']['origen'], 'tarifa_id' => $r['precio']['tarifa_id'], 'flete_centimos' => $r['precio']['flete'], 'recargos' => $r['precio']['recargos'], 'subtotal_centimos' => $r['precio']['subtotal'],
        ]);
        if ($programar && ! $yaProgramado) {
            // Un número a la vez por empresa. Cuenta también los borradores descartados: nunca se repite.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['viajes:'.$this->contexto->idObligatorio()]);
            $v->forceFill(['numero' => 1 + (int) Viaje::withTrashed()->max('numero'), 'estado' => EstadoDeViaje::Programado, 'programado_por' => $actor->id, 'programado_en' => now()]);
        }
        $v->save();
        if ($programar && $v->esDeTercero()) {
            // Si iba con flota propia, la unidad y el conductor quedan libres.
            AsignacionDeViaje::where('viaje_id', $v->id)->delete();
        } elseif ($programar) {
            // Antes de salir hay una sola asignación y se corrige; en ruta, cada cambio abre otra.
            AsignacionDeViaje::updateOrCreate(['viaje_id' => $v->id], $v->only(['vehiculo_id', 'remolque_id', 'conductor_id']) + ['desde' => $v->fecha_programada, 'hasta' => $v->fecha_fin_estimada]);
        }
        if ($programar) {
            $foto = $this->foto($v);
            if ($antes !== $foto) {
                $this->auditoria->registrar($yaProgramado ? 'MODIFICO' : 'PROGRAMO_VIAJE', 'viaje', $v->id, $actor->id, $antes, $foto, $request);
            }
        }

        return $v;
    }

    /** Solo un borrador. Su solicitud vuelve a quedar pendiente. */
    public function descartar(string $id, Request $request): void
    {
        DB::transaction(function () use ($id, $request): void {
            $actor = $request->user();
            $v = $this->buscar($actor, $id);
            if ($v->estado !== EstadoDeViaje::Borrador) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} ya se programó y no se puede descartar.", 409);
            }
            $v->delete();
            if ($v->solicitud_id !== null) {
                SolicitudDeFlete::whereKey($v->solicitud_id)->where('estado', 'ATENDIDA')->update(['estado' => 'PENDIENTE']);
            }
            $this->auditoria->registrar('DESCARTO_VIAJE', 'viaje', $v->id, $actor->id, antes: array_filter($this->foto($v), fn ($x) => $x !== null), request: $request);
        });
    }

    private function exigirCompleto(array $datos, array $r, ?int $subtotalVisto): void
    {
        foreach (self::OBLIGATORIOS + self::POR_MODALIDAD[$datos['modalidad_servicio']] + ($datos['carga_propia'] ? ['motivo_traslado' => 'Elija por qué se traslada la carga.'] : []) as $campo => $mensaje) {
            if ($datos[$campo] === null) {
                throw new ErrorDeNegocio('FALTA_UN_DATO', $mensaje, 422, $campo);
            }
        }
        if ($primero = $r['impedimentos'][0] ?? null) {
            throw new ErrorDeNegocio('NO_SE_PUEDE_PROGRAMAR', $primero['mensaje'], 422, $primero['campo']);
        }
        if ($falta = $r['precio']['falta']) {
            throw new ErrorDeNegocio('SIN_PRECIO', $falta['mensaje'], 422, $falta['campo']);
        }
        // Alguien pudo cambiar la tarifa mientras se llenaba.
        if ($subtotalVisto !== $r['precio']['subtotal']) {
            throw new ErrorDeNegocio('PRECIO_CAMBIO', 'El precio cambió mientras llenaba la orden. Ahora es '.Dinero::escrito($r['precio']['subtotal']).' sin IGV: revíselo y vuelva a guardar.', 409, 'subtotal_centimos');
        }
    }

    /** Un borrador se guarda aunque la unidad esté ocupada, pero no con una que no es de la empresa. */
    private function exigirQueExistan(array $datos): void
    {
        foreach (['vehiculo_id' => [Vehiculo::class, 'La unidad'], 'remolque_id' => [Remolque::class, 'La carreta'], 'conductor_id' => [Conductor::class, 'El conductor'], 'tercero_id' => [TerceroTransportista::class, 'El transportista']] as $campo => [$modelo, $que]) {
            if ($datos[$campo] !== null && ! $modelo::withTrashed()->whereKey($datos[$campo])->exists()) {
                throw new ErrorDeNegocio('NO_EXISTE', "{$que} que eligió no existe. Elija otra opción de la lista.", 422, $campo);
            }
        }
    }

    /** Los de la misma empresa. Lo que ya estaba guardado puede haberse quitado después. */
    private function exigirLocales(Viaje $v, array $datos): void
    {
        foreach (['origen_sucursal_id', 'destino_sucursal_id'] as $campo) {
            if ($datos[$campo] !== null && $datos[$campo] !== $v->{$campo} && ! Sucursal::whereKey($datos[$campo])->exists()) {
                throw new ErrorDeNegocio('NO_EXISTE', 'Ese local ya no existe. Elija otro de la lista.', 422, $campo);
            }
        }
    }

    private function tomarSolicitud(Usuario $actor, string $id): SolicitudDeFlete
    {
        $s = SolicitudDeFlete::query()->visiblePara($actor)->lockForUpdate()->findOrFail($id);
        if ($s->estado !== EstadoDeSolicitud::Pendiente) {
            throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La solicitud {$s->nombre()} ya no está pendiente. Revísela en la lista de solicitudes.", 409);
        }
        $s->forceFill(['estado' => EstadoDeSolicitud::Atendida])->save();

        return $s;
    }

    /** Bloqueado, para que dos personas no lo cambien a la vez. */
    private function buscar(Usuario $actor, string $id): Viaje
    {
        return Viaje::query()->visiblePara($actor)->lockForUpdate()->findOrFail($id);
    }

    private function foto(Viaje $v): array
    {
        $placas = array_filter([
            $v->vehiculo_id ? Vehiculo::withTrashed()->whereKey($v->vehiculo_id)->value('placa') : null,
            $v->remolque_id ? Remolque::withTrashed()->whereKey($v->remolque_id)->value('placa') : null,
        ]);
        $local = fn (?string $id) => $id === null ? null : Sucursal::withTrashed()->whereKey($id)->value('nombre');

        return [
            'nombre' => $v->nombre(), 'cliente' => $v->carga_propia ? 'Carga propia' : Cliente::withTrashed()->whereKey($v->cliente_id)->value('razon_social'), 'ruta' => Ruta::withTrashed()->whereKey($v->ruta_id)->value('nombre'),
            ...($v->esDeTercero()
                ? ['tercero' => $v->tercero_id ? TerceroTransportista::withTrashed()->whereKey($v->tercero_id)->value('razon_social') : null, 'unidad' => $v->configuracion, 'costo_tercero' => $v->costo_tercero_centimos]
                : ['unidad' => $placas === [] ? null : implode(' + ', array_map(Placa::mostrar(...), $placas)), 'conductor' => $v->conductor_id ? Conductor::withTrashed()->find($v->conductor_id)?->nombreCompleto() : null]),
            'salida' => $v->fecha_programada ? Disponibilidad::hora($v->fecha_programada) : null, 'fin' => $v->fecha_fin_estimada ? Disponibilidad::hora($v->fecha_fin_estimada) : null,
            'tipo_carga' => $v->tipo_carga, 'peso' => $v->peso_canonico_kg, 'origen' => $v->origen_direccion, 'destino' => $v->destino_direccion,
            ...($v->carga_propia
                ? ['motivo_traslado' => $v->motivo(), 'proveedor' => $v->proveedor_nombre === null ? null : "{$v->proveedor_nombre} ({$v->proveedor_tipo_documento} {$v->proveedor_numero_documento})", 'local_origen' => $local($v->origen_sucursal_id), 'local_destino' => $local($v->destino_sucursal_id)]
                : ['flete' => $v->subtotal_centimos]),
            'remitente' => $v->parte('remitente'), 'destinatario' => $v->parte('destinatario'), 'bultos' => $v->bultos,
        ];
    }
}
