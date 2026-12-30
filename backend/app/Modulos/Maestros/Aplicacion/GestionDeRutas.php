<?php

namespace App\Modulos\Maestros\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Alta y cambios de rutas (docs 05 y 06). No se borran: se desactivan y conservan su historial. */
final class GestionDeRutas
{
    public function __construct(private readonly Auditoria $auditoria) {}

    /** @param array{nombre: string, origen_ubigeo: string, destino_ubigeo: string, km_reales: int} $datos ya validados */
    public function crear(array $datos, Request $request): Ruta
    {
        return $this->sinRepetir($datos['nombre'], function () use ($datos, $request): Ruta {
            $ruta = Ruta::create($datos);
            $this->registrar('CREO', $ruta, null, $this->foto($ruta), $request);

            return $ruta;
        });
    }

    /** @param array{nombre: string, origen_ubigeo: string, destino_ubigeo: string, km_reales: int} $datos ya validados */
    public function editar(string $id, array $datos, Request $request): void
    {
        $this->sinRepetir($datos['nombre'], function () use ($id, $datos, $request): void {
            $ruta = Ruta::lockForUpdate()->findOrFail($id);
            $antes = $this->foto($ruta);
            $ruta->update($datos);
            if ($antes !== $this->foto($ruta)) {
                $this->registrar('MODIFICO', $ruta, $antes, $this->foto($ruta), $request);
            }
        });
    }

    public function cambiarEstado(string $id, bool $activa, Request $request): void
    {
        DB::transaction(function () use ($id, $activa, $request): void {
            $ruta = Ruta::lockForUpdate()->findOrFail($id);
            $nuevo = $activa ? 'ACTIVO' : 'INACTIVO';
            if ($ruta->estado === $nuevo) {
                return;
            }
            $antes = $this->foto($ruta);
            $ruta->forceFill(['estado' => $nuevo])->save();
            $this->registrar($activa ? 'ACTIVO' : 'DESACTIVO', $ruta, $antes, $this->foto($ruta), $request);
        });
    }

    /** La base decide si el nombre se repite, aunque dos personas guarden a la vez. */
    private function sinRepetir(string $nombre, Closure $accion): mixed
    {
        try {
            return DB::transaction($accion);
        } catch (UniqueConstraintViolationException) {
            $igual = "translate(lower(%s), 'áéíóúüñ', 'aeiouun')";
            $otra = Ruta::whereRaw(sprintf($igual, 'nombre').' = '.sprintf($igual, '?'), [$nombre])->first();
            $cual = 'Ya tiene una ruta con ese nombre: '.($otra?->nombre ?? $nombre).'.';
            throw new ErrorDeNegocio('RUTA_REPETIDA', $cual.($otra?->estado === 'INACTIVO'
                ? ' Está inactiva. Búsquela en la lista y actívela, o use otro nombre.'
                : ' Si va por otro camino, agréguelo al nombre para distinguirlas.'), 422, 'nombre');
        }
    }

    private function foto(Ruta $ruta): array
    {
        return $ruta->only([...Ruta::DATOS, 'estado']);
    }

    private function registrar(string $accion, Ruta $ruta, ?array $antes, ?array $despues, Request $request): void
    {
        $this->auditoria->registrar($accion, 'ruta', $ruta->id, $request->user()->id, $antes, $despues, $request);
    }
}
