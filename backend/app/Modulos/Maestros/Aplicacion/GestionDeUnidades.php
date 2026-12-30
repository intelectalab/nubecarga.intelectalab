<?php

namespace App\Modulos\Maestros\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Alta y cambios de unidades (docs 05 y 06). No se borran: se desactivan y conservan su historial. */
final class GestionDeUnidades
{
    public function __construct(private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @param array<string, string|int|bool|null> $datos ya validados */
    public function crear(array $datos, Request $request): Vehiculo|Remolque
    {
        return DB::transaction(function () use ($datos, $request): Vehiculo|Remolque {
            $this->reservarPlaca($datos['placa']);
            $unidad = TipoDeUnidad::from($datos['tipo'])->tieneMotor() ? Vehiculo::create($datos) : Remolque::create($datos);
            $this->registrar('CREO', $unidad, null, $request);

            return $unidad;
        });
    }

    /** @param array<string, string|int|bool|null> $datos ya validados */
    public function editar(string $id, array $datos, Request $request): void
    {
        DB::transaction(function () use ($id, $datos, $request): void {
            $unidad = $this->buscar($id, true);
            if (TipoDeUnidad::from($datos['tipo'])->tieneMotor() !== $unidad instanceof Vehiculo) {
                throw new ErrorDeNegocio('TIPO_NO_CAMBIA', 'Una carreta no puede pasar a ser tracto o camión, ni al revés. Desactive esta unidad y registre la correcta.', 422, 'tipo');
            }
            $this->reservarPlaca($datos['placa'], $id);
            $antes = $this->foto($unidad);
            $unidad->update($datos);
            if ($antes !== $this->foto($unidad)) {
                $this->registrar('MODIFICO', $unidad, $antes, $request);
            }
        });
    }

    public function cambiarEstado(string $id, bool $activa, Request $request): void
    {
        DB::transaction(function () use ($id, $activa, $request): void {
            $unidad = $this->buscar($id, true);
            $nuevo = $activa ? 'ACTIVO' : 'INACTIVO';
            if ($unidad->estado === $nuevo) {
                return;
            }
            $antes = $this->foto($unidad);
            $unidad->forceFill(['estado' => $nuevo])->save();
            $this->registrar($activa ? 'ACTIVO' : 'DESACTIVO', $unidad, $antes, $request);
        });
    }

    public function buscar(string $id, bool $bloquear = false): Vehiculo|Remolque
    {
        return Vehiculo::query()->when($bloquear, fn ($c) => $c->lockForUpdate())->find($id)
            ?? Remolque::query()->when($bloquear, fn ($c) => $c->lockForUpdate())->findOrFail($id);
    }

    /**
     * Una placa es de una sola unidad, sea vehículo o carreta. Son dos tablas, así que no basta el índice:
     * quien guarda la misma placa a la vez espera su turno.
     */
    private function reservarPlaca(string $placa, ?string $propia = null): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["placa:{$this->contexto->idObligatorio()}:{$placa}"]);
        $otra = Vehiculo::where('placa', $placa)->where('id', '<>', $propia ?? '00000000-0000-0000-0000-000000000000')->first()
            ?? Remolque::where('placa', $placa)->where('id', '<>', $propia ?? '00000000-0000-0000-0000-000000000000')->first();
        if ($otra !== null) {
            $quien = 'Ya tiene registrada la placa '.Placa::mostrar($placa).', de un'.($otra instanceof Remolque ? 'a carreta' : ' '.mb_strtolower(TipoDeUnidad::from($otra->tipo)->nombre())).'.';
            throw new ErrorDeNegocio('PLACA_REPETIDA', $quien.($otra->estado === 'INACTIVO'
                ? ' Está inactiva. Búsquela en la lista y actívela en vez de crear otra.'
                : ' Búsquela en la lista en vez de crear otra.'), 422, 'placa');
        }
    }

    private function foto(Vehiculo|Remolque $unidad): array
    {
        return $unidad->only([...$unidad::DATOS, 'estado']);
    }

    private function registrar(string $accion, Vehiculo|Remolque $unidad, ?array $antes, Request $request): void
    {
        $this->auditoria->registrar($accion, $unidad->getTable(), $unidad->id, $request->user()->id, $antes, $this->foto($unidad), $request);
    }
}
