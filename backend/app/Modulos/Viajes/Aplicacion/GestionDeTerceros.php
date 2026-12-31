<?php

namespace App\Modulos\Viajes\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Transportistas contratados y lo pactado con ellos en cada viaje (docs 07 y 43). No se borran: se desactivan. */
final class GestionDeTerceros
{
    public function __construct(private readonly Auditoria $auditoria) {}

    /** @param array<string, ?string> $datos ya validados */
    public function crear(array $datos, Request $request): TerceroTransportista
    {
        return $this->sinRepetir($datos['ruc'], function () use ($datos, $request): TerceroTransportista {
            $t = TerceroTransportista::create($datos);
            $this->registrar('CREO', $t, null, $request);

            return $t;
        });
    }

    /** @param array<string, ?string> $datos ya validados */
    public function editar(string $id, array $datos, Request $request): void
    {
        $this->sinRepetir($datos['ruc'], function () use ($id, $datos, $request): void {
            $t = TerceroTransportista::lockForUpdate()->findOrFail($id);
            $antes = self::foto($t);
            $t->update($datos);
            if ($antes !== self::foto($t)) {
                $this->registrar('MODIFICO', $t, $antes, $request);
            }
        });
    }

    public function cambiarEstado(string $id, bool $activo, Request $request): void
    {
        DB::transaction(function () use ($id, $activo, $request): void {
            $t = TerceroTransportista::lockForUpdate()->findOrFail($id);
            $antes = self::foto($t);
            $t->forceFill(['estado' => $activo ? 'ACTIVO' : 'INACTIVO'])->save();
            if ($antes !== self::foto($t)) {
                $this->registrar($activo ? 'ACTIVO' : 'DESACTIVO', $t, $antes, $request);
            }
        });
    }

    /** El comprobante llega después del viaje, y lo pactado puede cambiar hasta la liquidación. */
    public function anotarEnViaje(string $viajeId, int $costo, ?string $comprobante, Request $request): void
    {
        DB::transaction(function () use ($viajeId, $costo, $comprobante, $request): void {
            $v = SeguimientoDeViaje::buscar($request->user(), $viajeId);
            if (! $v->esDeTercero() || in_array($v->estado, [EstadoDeViaje::Borrador, EstadoDeViaje::Cerrado, EstadoDeViaje::Anulado], true)) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', $v->esDeTercero() ? "La {$v->nombre()} está en «{$v->estado->nombre()}» y no admite este cambio." : "La {$v->nombre()} va con flota propia.", 409);
            }
            $foto = fn () => ['nombre' => $v->nombre(), 'costo_tercero' => $v->costo_tercero_centimos, 'comprobante' => $v->comprobante_tercero];
            $antes = $foto();
            $v->forceFill(['costo_tercero_centimos' => $costo, 'comprobante_tercero' => $comprobante])->save();
            if ($antes !== $foto()) {
                $this->auditoria->registrar('MODIFICO', 'viaje', $v->id, $request->user()->id, $antes, $foto(), $request);
            }
        });
    }

    /** La base decide si el RUC se repite, aunque dos personas guarden a la vez. */
    private function sinRepetir(string $ruc, Closure $accion): mixed
    {
        try {
            return DB::transaction($accion);
        } catch (UniqueConstraintViolationException) {
            $otro = TerceroTransportista::firstWhere('ruc', $ruc);
            throw new ErrorDeNegocio('TERCERO_REPETIDO', "Ya tiene registrado el RUC {$ruc}: {$otro?->razon_social}.".($otro?->estado === 'INACTIVO'
                ? ' Está inactivo. Búsquelo en la lista y actívelo en vez de crear otro.' : ' Búsquelo en la lista en vez de crear otro.'), 422, 'ruc');
        }
    }

    private static function foto(TerceroTransportista $t): array
    {
        return $t->only([...TerceroTransportista::DATOS, 'estado']);
    }

    private function registrar(string $accion, TerceroTransportista $t, ?array $antes, Request $request): void
    {
        $this->auditoria->registrar($accion, 'tercero_transportista', $t->id, $request->user()->id, $antes, self::foto($t), $request);
    }
}
