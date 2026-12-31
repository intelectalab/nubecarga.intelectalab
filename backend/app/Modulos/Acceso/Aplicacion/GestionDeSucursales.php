<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioSucursal;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Bases de operación de la empresa (doc 04). Las cambia un administrador con acceso a todas. */
final class GestionDeSucursales
{
    public function __construct(private readonly Auditoria $auditoria) {}

    public function crear(string $nombre, ?string $direccion, ?string $codigo, Request $request): Sucursal
    {
        return $this->enTurno($request->user(), $nombre, function () use ($nombre, $direccion, $codigo, $request): Sucursal {
            $sucursal = Sucursal::create(['nombre' => $nombre, 'direccion' => $direccion, 'codigo_sunat' => $codigo]);
            $this->registrar('CREO', $sucursal, null, $this->foto($sucursal), $request);

            return $sucursal;
        });
    }

    public function editar(string $id, string $nombre, ?string $direccion, ?string $codigo, Request $request): void
    {
        $this->enTurno($request->user(), $nombre, function () use ($id, $nombre, $direccion, $codigo, $request): void {
            $sucursal = Sucursal::findOrFail($id);
            $antes = $this->foto($sucursal);
            $sucursal->update(['nombre' => $nombre, 'direccion' => $direccion, 'codigo_sunat' => $codigo]);
            if ($antes !== $this->foto($sucursal)) {
                $this->registrar('MODIFICO', $sucursal, $antes, $this->foto($sucursal), $request);
            }
        });
    }

    /** Se conserva para el historial. No se quita si deja a alguien apuntando a ella. */
    public function quitar(string $id, Request $request): void
    {
        $this->enTurno($request->user(), null, function () use ($id, $request): void {
            $sucursal = Sucursal::findOrFail($id);
            $personas = UsuarioSucursal::where('sucursal_id', $id)->count();
            if ($personas > 0) {
                $cuantas = $personas === 1 ? 'Tiene 1 persona asignada' : "Tiene {$personas} personas asignadas";
                throw new ErrorDeNegocio('SUCURSAL_EN_USO', "No se puede quitar {$sucursal->nombre}. {$cuantas}. Cámbielas de sucursal primero en «Usuarios y roles».", 409);
            }
            $sucursal->delete();
            $this->registrar('QUITO', $sucursal, $this->foto($sucursal), null, $request);
        });
    }

    /** Usa el mismo turno que los cambios de usuarios: nadie recibe una sucursal mientras se quita. */
    private function enTurno(Usuario $actor, ?string $nombre, Closure $accion): mixed
    {
        if (! $actor->todas_las_sucursales) {
            throw new ErrorDeNegocio('SUCURSAL_AJENA', 'Solo puede cambiar sucursales quien tiene acceso a todas. Pídalo a otro administrador.', 403);
        }

        try {
            return DB::transaction(function () use ($actor, $accion): mixed {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['usuarios:'.$actor->tenant_id]);

                return $accion();
            });
        } catch (UniqueConstraintViolationException) {
            throw new ErrorDeNegocio('SUCURSAL_REPETIDA', "Ya existe una sucursal llamada {$nombre}. Use otro nombre.", 422, 'nombre');
        }
    }

    private function foto(Sucursal $sucursal): array
    {
        return ['nombre' => $sucursal->nombre, 'direccion' => $sucursal->direccion, 'codigo_sunat' => $sucursal->codigo_sunat];
    }

    private function registrar(string $accion, Sucursal $sucursal, ?array $antes, ?array $despues, Request $request): void
    {
        $this->auditoria->registrar($accion, 'sucursal', $sucursal->id, $request->user()->id, $antes, $despues, $request);
    }
}
