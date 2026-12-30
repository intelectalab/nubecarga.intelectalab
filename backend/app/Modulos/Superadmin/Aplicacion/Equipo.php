<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Dominio\RolDelEquipo;
use App\Modulos\Superadmin\Infraestructura\EnviarInvitacionAlEquipo;
use App\Modulos\Superadmin\Infraestructura\Modelos\SesionDeSuperadmin;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Quiénes del equipo entran al superadmin. Nadie cambia su propio acceso: así siempre queda alguien que administra. */
final class Equipo
{
    public function __construct(private readonly Cuentas $cuentas, private readonly Bitacora $bitacora) {}

    public function invitar(string $nombre, string $correo, RolDelEquipo $rol, Superadmin $actor, Request $request): void
    {
        $this->reservado($actor, function () use ($nombre, $correo, $rol, $actor, $request): void {
            $cuenta = Superadmin::where('email', $correo)->first();
            if ($cuenta !== null) {
                throw new ErrorDeNegocio('CORREO_REPETIDO', $cuenta->estado === 'RETIRADO'
                    ? "Ese correo es de {$cuenta->nombre}, que fue retirado. Búsquelo en la lista y use «Volver a invitar»."
                    : "Ese correo ya es de {$cuenta->nombre}, que está en el equipo.", 422, 'correo');
            }
            $cuenta = Superadmin::create(['nombre' => $nombre, 'email' => $correo, 'rol' => $rol, 'estado' => 'INVITADO']);
            $this->anotar($request, Accion::InvitoPersona, $actor, $cuenta, 'Como '.mb_strtolower($rol->nombre()));
            $this->mandar($cuenta);
        });
    }

    /** Sirve para reenviar la invitación, para volver a invitar a quien se retiró y para quien perdió su celular o su contraseña. */
    public function enviarInvitacion(string $id, Superadmin $actor, Request $request): void
    {
        $this->sobre($id, $actor, function (Superadmin $cuenta) use ($actor, $request): void {
            [$accion, $detalle] = match ($cuenta->estado) {
                'INVITADO' => [Accion::ReenvioInvitacion, null],
                'RETIRADO' => [Accion::InvitoPersona, 'Estaba retirada. Como '.mb_strtolower($cuenta->rol->nombre())],
                default => [Accion::RestablecioAcceso, 'Su contraseña y su segundo factor dejaron de servir'],
            };
            $this->cuentas->dejarSinAcceso($cuenta, 'INVITADO');
            $this->anotar($request, $accion, $actor, $cuenta, $detalle);
            $this->mandar($cuenta);
        });
    }

    public function cambiarRol(string $id, RolDelEquipo $rol, Superadmin $actor, Request $request): void
    {
        $this->sobre($id, $actor, function (Superadmin $cuenta) use ($rol, $actor, $request): void {
            if ($cuenta->estado === 'RETIRADO') {
                throw new ErrorDeNegocio('PERSONA_RETIRADA', "{$cuenta->nombre} está retirada del equipo. Recargue la página.", 409);
            }
            if ($cuenta->rol === $rol) {
                return;
            }
            $cuenta->update(['rol' => $rol]);
            $this->anotar($request, Accion::CambioRol, $actor, $cuenta, 'Ahora es '.mb_strtolower($rol->nombre()));
        });
    }

    public function retirar(string $id, Superadmin $actor, Request $request): void
    {
        $this->sobre($id, $actor, function (Superadmin $cuenta) use ($actor, $request): void {
            if ($cuenta->estado === 'RETIRADO') {
                throw new ErrorDeNegocio('PERSONA_RETIRADA', "{$cuenta->nombre} ya está retirada del equipo. Recargue la página.", 409);
            }
            $this->cuentas->dejarSinAcceso($cuenta, 'RETIRADO');
            $this->anotar($request, Accion::RetiroPersona, $actor, $cuenta);
        });
    }

    /** Las propias también se pueden cerrar, menos la que se está usando. */
    public function cerrarSesiones(string $id, SesionDeSuperadmin $actual, Superadmin $actor, Request $request): void
    {
        $this->reservado($actor, function () use ($id, $actual, $actor, $request): void {
            $cuenta = Superadmin::findOrFail($id);
            $cuantas = $this->cuentas->cerrarSesiones($id, $actual->id);
            if ($cuantas > 0) {
                $this->anotar($request, Accion::CerroSesiones, $actor, $cuenta);
            }
        });
    }

    /** @param  Closure(Superadmin): void  $hacer */
    private function sobre(string $id, Superadmin $actor, Closure $hacer): void
    {
        if ($id === $actor->id) {
            throw new ErrorDeNegocio('SU_PROPIA_CUENTA', 'No puede cambiar su propio acceso. Pídalo a otro administrador del equipo.', 409);
        }
        $this->reservado($actor, fn () => $hacer(Superadmin::findOrFail($id)));
    }

    /** Los cambios van de uno en uno y se vuelve a mirar quién los pide: dos administradores no se pueden retirar entre sí a la vez. */
    private function reservado(Superadmin $actor, Closure $hacer): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($actor, $hacer): void {
            $cuentas = Superadmin::orderBy('id')->lockForUpdate()->get(['id', 'estado', 'rol']);
            $yo = $cuentas->firstWhere('id', $actor->id);
            abort_unless($yo->estado === 'ACTIVO' && $yo->rol === RolDelEquipo::Administrador, 403);
            $hacer();
        });
    }

    private function mandar(Superadmin $cuenta): void
    {
        EnviarInvitacionAlEquipo::dispatch($cuenta->id)->afterCommit();
    }

    private function anotar(Request $request, Accion $accion, Superadmin $actor, Superadmin $cuenta, ?string $detalle = null): void
    {
        $this->bitacora->registrar($request, $accion, $actor->id, 'superadmin_usuario', $cuenta->id, "{$cuenta->nombre} ({$cuenta->email})", $detalle);
    }
}
