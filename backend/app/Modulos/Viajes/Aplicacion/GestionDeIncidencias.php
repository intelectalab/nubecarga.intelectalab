<?php

namespace App\Modulos\Viajes\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Documentos\Infraestructura\ArchivoSeguro;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Dominio\Responsable;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Dominio\TipoDeIncidencia;
use App\Modulos\Viajes\Infraestructura\Disponibilidad;
use App\Modulos\Viajes\Infraestructura\Modelos\AsignacionDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Evidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\Hito;
use App\Modulos\Viajes\Infraestructura\Modelos\Incidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Registrar, resolver y cerrar lo que pasa en ruta (doc 31). Mientras la unidad sigue detenida, el viaje queda «Con incidencia». */
final class GestionDeIncidencias
{
    public const MAXIMO_DE_EVIDENCIAS = 20;

    public function __construct(private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto, private readonly ArchivoSeguro $archivos) {}

    /** @param array{tipo: TipoDeIncidencia, fecha: CarbonImmutable, ubicacion: ?string, descripcion: string, detuvo: bool, retomo: ?CarbonImmutable} $datos ya validados */
    public function registrar(string $viajeId, array $datos, Request $request): Incidencia
    {
        return DB::transaction(function () use ($viajeId, $datos, $request): Incidencia {
            $actor = $request->user();
            $v = SeguimientoDeViaje::buscar($actor, $viajeId);
            if (! $v->estado->vaEnCamino() && $v->estado !== EstadoDeViaje::Descargado) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} está en «{$v->estado->nombre()}». Las incidencias se registran desde que la unidad sale.", 409);
            }
            SeguimientoDeViaje::exigirPasado($datos['fecha']);
            $salida = Hito::where('viaje_id', $v->id)->where('tipo', TipoDeHito::Salida)->firstOrFail()->fecha_hora;
            if ($datos['fecha'] < $salida) {
                throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'No puede ser antes de la salida, que fue el '.Disponibilidad::hora($salida).'.', 422, 'fecha');
            }
            if ($datos['retomo'] !== null) {
                $this->exigirRetorno($datos['fecha'], $datos['retomo']);
            } elseif ($datos['detuvo'] && $v->estado === EstadoDeViaje::Descargado) {
                throw new ErrorDeNegocio('FALTA_UN_DATO', 'El viaje ya descargó. Escriba cuándo volvió a moverse la unidad.', 422, 'retomo');
            }
            // Quién iba en ese momento, aunque después se haya cambiado.
            $a = $v->esDeTercero() ? null : AsignacionDeViaje::where('viaje_id', $v->id)->where('desde', '<=', $datos['fecha'])->orderByDesc('desde')->firstOrFail();
            $i = $this->crear(['viaje_id' => $v->id, 'vehiculo_id' => $a?->vehiculo_id, 'conductor_id' => $a?->conductor_id, 'tipo' => $datos['tipo'], 'fecha_hora' => $datos['fecha'], 'ubicacion' => $datos['ubicacion'],
                'descripcion' => $datos['descripcion'], 'detuvo_el_viaje' => $datos['detuvo'], 'retomo_en' => $datos['retomo'], 'registrada_por' => $actor->id]);
            $this->actualizarViaje($v);
            $this->anotar('REGISTRO_INCIDENCIA', $v, $i, ['que' => $i->tipo->nombre(), 'cuando' => Disponibilidad::hora($i->fecha_hora), 'lugar' => $i->ubicacion, 'descripcion' => $i->descripcion,
                'retomo' => $i->retomo_en ? Disponibilidad::hora($i->retomo_en) : null], $request);

            return $i;
        });
    }

    /** Dentro de una transacción. El número no se repite en la empresa. */
    public function crear(array $datos, array $mas = []): Incidencia
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['incidencias:'.$this->contexto->idObligatorio()]);
        $i = (new Incidencia($datos))->forceFill($mas + ['numero' => 1 + (int) Incidencia::withTrashed()->max('numero')]);
        $i->save();

        return $i;
    }

    /** La unidad volvió a moverse. La incidencia sigue abierta hasta saber quién responde. */
    public function retomar(string $id, CarbonImmutable $fecha, Request $request): void
    {
        $this->cambiar($id, $request, function (Incidencia $i, Viaje $v) use ($fecha, $request): void {
            if (! $i->sigueDetenida()) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "En la incidencia {$i->nombre()} la unidad ya no está detenida.", 409);
            }
            $this->exigirRetorno($i->fecha_hora, $fecha, 'fecha');
            $i->forceFill(['retomo_en' => $fecha])->save();
            $this->anotar('RETOMO_VIAJE', $v, $i, ['retomo' => Disponibilidad::hora($fecha)], $request);
        });
    }

    public function cerrar(string $id, Responsable $responsable, int $costo, Request $request): void
    {
        $this->cambiar($id, $request, function (Incidencia $i, Viaje $v) use ($responsable, $costo, $request): void {
            if ($i->sigueDetenida()) {
                throw new ErrorDeNegocio('SIGUE_DETENIDA', 'La unidad figura detenida. Registre primero cuándo retomó el viaje.', 409);
            }
            if ($i->tipo->exigeFoto() && ! $i->evidencias()->where('tipo', 'FOTO')->exists()) {
                throw new ErrorDeNegocio('FALTA_EVIDENCIA', 'Un accidente o un robo no se cierra sin al menos una foto. Súbala en la incidencia y vuelva a intentar.', 422);
            }
            $i->forceFill(['estado' => 'CERRADA', 'responsable' => $responsable, 'costo_centimos' => $costo, 'cerrada_por' => $request->user()->id, 'cerrada_en' => now()])->save();
            $this->anotar('CERRO_INCIDENCIA', $v, $i, ['responsable' => $responsable->nombre(), 'costo_total' => $costo], $request);
        });
    }

    /** Para un registro equivocado. No se borra. */
    public function anular(string $id, string $motivo, Request $request): void
    {
        $this->cambiar($id, $request, function (Incidencia $i, Viaje $v) use ($motivo, $request): void {
            $i->forceFill(['estado' => 'ANULADA', 'motivo_anulacion' => $motivo])->save();
            $this->anotar('ANULO_INCIDENCIA', $v, $i, ['motivo' => $motivo], $request);
        });
    }

    public function subirEvidencia(string $id, string $tipo, UploadedFile $archivo, Request $request): Evidencia
    {
        // Antes de guardar el archivo se comprueba que la incidencia es suya.
        self::visible($request->user(), $id);
        $guardado = $this->archivos->guardar($archivo);
        try {
            return DB::transaction(function () use ($id, $tipo, $guardado, $request): Evidencia {
                $i = self::visible($request->user(), $id, true);
                if ($i->estado === 'ANULADA') {
                    throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La incidencia {$i->nombre()} está anulada y no admite archivos.", 409);
                }
                if ($i->evidencias()->count() >= self::MAXIMO_DE_EVIDENCIAS) {
                    throw new ErrorDeNegocio('DEMASIADOS_ARCHIVOS', 'La incidencia ya tiene '.self::MAXIMO_DE_EVIDENCIAS.' archivos, el máximo permitido.', 422, 'archivo');
                }
                $e = Evidencia::create($guardado + ['incidencia_id' => $i->id, 'tipo' => $tipo, 'subida_por' => $request->user()->id]);
                $this->anotar('SUBIO_EVIDENCIA', Viaje::findOrFail($i->viaje_id), $i, ['que' => Evidencia::TIPOS[$tipo], 'archivo' => $e->nombre_archivo], $request);

                return $e;
            });
        } catch (Throwable $e) {
            $this->archivos->descartar($guardado['ruta_s3']);
            throw $e;
        }
    }

    public function enlace(string $id, string $evidenciaId, Request $request): string
    {
        $i = self::visible($request->user(), $id);
        $e = $i->evidencias()->findOrFail($evidenciaId);
        // Puede tener datos personales: queda quién la abrió (doc 04).
        $this->anotar('ABRIO_EVIDENCIA', Viaje::findOrFail($i->viaje_id), $i, ['que' => Evidencia::TIPOS[$e->tipo], 'archivo' => $e->nombre_archivo], $request);

        return $this->archivos->enlace($e, "{$i->nombre()}-{$e->tipo}");
    }

    /** Solo si esta persona ve el viaje al que pertenece. */
    private static function visible(Usuario $actor, string $id, bool $bloquear = false): Incidencia
    {
        return Incidencia::query()->whereIn('viaje_id', Viaje::query()->visiblePara($actor)->select('viaje.id'))->when($bloquear, fn ($c) => $c->lockForUpdate())->findOrFail($id);
    }

    /** @param Closure(Incidencia, Viaje): void $hacer */
    private function cambiar(string $id, Request $request, Closure $hacer): void
    {
        DB::transaction(function () use ($id, $request, $hacer): void {
            // Siempre primero el viaje: así dos cambios a la vez no se traban entre sí.
            $v = SeguimientoDeViaje::buscar($request->user(), self::visible($request->user(), $id)->viaje_id);
            $i = self::visible($request->user(), $id, true);
            if (! $i->sePuedeCambiar()) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La incidencia {$i->nombre()} ya está ".($i->estado === 'CERRADA' ? 'cerrada' : 'anulada').' y no se puede cambiar.', 409);
            }
            $hacer($i, $v);
            $this->actualizarViaje($v);
        });
    }

    private function actualizarViaje(Viaje $v): void
    {
        if ($v->estado->vaEnCamino()) {
            $detenida = Incidencia::where('viaje_id', $v->id)->get()->contains(fn (Incidencia $i) => $i->sigueDetenida());
            $v->forceFill(['estado' => $detenida ? EstadoDeViaje::Incidencia : EstadoDeViaje::EnRuta])->save();
        }
    }

    private function exigirRetorno(CarbonImmutable $ocurrio, CarbonImmutable $retomo, string $campo = 'retomo'): void
    {
        SeguimientoDeViaje::exigirPasado($retomo, $campo);
        if ($retomo <= $ocurrio) {
            throw new ErrorDeNegocio('FECHA_NO_VALIDA', 'Debe ser después de que ocurrió, el '.Disponibilidad::hora($ocurrio).'.', 422, $campo);
        }
    }

    private function anotar(string $accion, Viaje $v, Incidencia $i, array $valores, Request $request): void
    {
        $this->auditoria->registrar($accion, 'viaje', $v->id, $request->user()->id, despues: ['nombre' => $v->nombre(), 'incidencia' => $i->nombre()] + array_filter($valores, fn ($x) => $x !== null), request: $request);
    }
}
