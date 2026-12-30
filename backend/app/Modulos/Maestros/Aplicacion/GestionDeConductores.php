<?php

namespace App\Modulos\Maestros\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Alta y cambios de conductores (docs 05 y 45). No se borran: se desactivan y conservan su historial. */
final class GestionDeConductores
{
    public function __construct(private readonly Auditoria $auditoria) {}

    /** @param array<string, string|int|null> $datos ya validados */
    public function crear(array $datos, Request $request): Conductor
    {
        return $this->sinRepetir($datos, function () use ($datos, $request): Conductor {
            $conductor = Conductor::create($datos);
            $this->registrar('CREO', $conductor, null, $this->foto($conductor), $request);

            return $conductor;
        });
    }

    /** @param array<string, string|int|null> $datos ya validados */
    public function editar(string $id, array $datos, Request $request): void
    {
        $this->sinRepetir($datos, function () use ($id, $datos, $request): void {
            $conductor = Conductor::lockForUpdate()->findOrFail($id);
            $antes = $this->foto($conductor);
            $conductor->update($datos);
            if ($antes !== $this->foto($conductor)) {
                $this->registrar('MODIFICO', $conductor, $antes, $this->foto($conductor), $request);
            }
        });
    }

    public function cambiarEstado(string $id, bool $activo, Request $request): void
    {
        DB::transaction(function () use ($id, $activo, $request): void {
            $conductor = Conductor::lockForUpdate()->findOrFail($id);
            $nuevo = $activo ? 'ACTIVO' : 'INACTIVO';
            if ($conductor->estado === $nuevo) {
                return;
            }
            $antes = $this->foto($conductor);
            $conductor->forceFill(['estado' => $nuevo])->save();
            $this->registrar($activo ? 'ACTIVO' : 'DESACTIVO', $conductor, $antes, $this->foto($conductor), $request);
        });
    }

    /** La base decide si el documento se repite, aunque dos personas guarden a la vez. */
    private function sinRepetir(array $datos, Closure $accion): mixed
    {
        try {
            return DB::transaction($accion);
        } catch (UniqueConstraintViolationException) {
            $otro = Conductor::where('tipo_documento', $datos['tipo_documento'])->where('numero_documento', $datos['numero_documento'])->first();
            $quien = "Ya tiene registrado el {$datos['tipo_documento']} {$datos['numero_documento']}: {$otro?->nombreCompleto()}.";
            throw new ErrorDeNegocio('CONDUCTOR_REPETIDO', $quien.($otro?->estado === 'INACTIVO'
                ? ' Está inactivo. Búsquelo en la lista y actívelo en vez de crear otro.'
                : ' Búsquelo en la lista en vez de crear otro.'), 422, 'numero_documento');
        }
    }

    private function foto(Conductor $conductor): array
    {
        return $conductor->only([...Conductor::DATOS, 'estado']);
    }

    private function registrar(string $accion, Conductor $conductor, ?array $antes, ?array $despues, Request $request): void
    {
        $this->auditoria->registrar($accion, 'conductor', $conductor->id, $request->user()->id, $antes, $despues, $request);
    }
}
