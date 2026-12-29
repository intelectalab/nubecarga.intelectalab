<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Dominio\Alcance;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Dominio\RolBase;
use App\Modulos\Acceso\Infraestructura\AvisarCambioDeAcceso;
use App\Modulos\Acceso\Infraestructura\EnviarInvitacion;
use App\Modulos\Acceso\Infraestructura\Modelos\EnlaceAcceso;
use App\Modulos\Acceso\Infraestructura\Modelos\PermisoEmpresa;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioPermiso;
use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioSucursal;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Altas y cambios de usuarios. Reglas (doc 17): nadie se cambia a sí mismo los permisos, nadie da ni toca
 * permisos que no tiene, y quien está limitado a sucursales solo gestiona a personas de esas sucursales.
 */
final class GestionDeUsuarios
{
    public function __construct(
        private readonly Permisos $permisos,
        private readonly Sesiones $sesiones,
        private readonly SegundosFactores $factores,
        private readonly Auditoria $auditoria,
    ) {}

    public function invitar(DatosDeUsuario $datos, string $correo, Request $request): Usuario
    {
        $correo = Usuario::normalizarCorreo($correo);
        if (Usuario::where('email', $correo)->exists()) {
            throw new ErrorDeNegocio('CORREO_EN_USO', 'Ese correo ya tiene un usuario en su empresa. Búsquelo en la lista.', 422, 'correo');
        }

        try {
            return $this->enTurno($request, function (Usuario $actor) use ($datos, $correo, $request): Usuario {
                $this->comprobarQuePuedeDar($actor, $datos);
                $usuario = new Usuario(['nombre' => $datos->nombre, 'email' => $correo]);
                $usuario->forceFill([
                    'rol_id' => Rol::where('codigo', $datos->rol->value)->valueOrFail('id'),
                    'estado' => 'INVITADO',
                    'todas_las_sucursales' => $datos->todasLasSucursales,
                ])->save();
                $this->guardarSucursales($usuario, $datos);
                $this->guardarExcepciones($usuario, $datos);

                $this->registrar('INVITO', $usuario, null, $this->foto($usuario->fresh()), $request);
                EnviarInvitacion::dispatch($usuario->tenant_id, $usuario->id)->afterCommit();
                $this->avisar($actor, "invitó a {$usuario->nombre} ({$usuario->email})");

                return $usuario;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ErrorDeNegocio('CORREO_EN_USO', 'Ese correo no se puede usar. Pida a la persona otro correo.', 422, 'correo');
        }
    }

    public function editar(string $id, DatosDeUsuario $datos, Request $request): Usuario
    {
        return $this->enTurno($request, function (Usuario $actor) use ($id, $datos, $request): Usuario {
            $usuario = $this->encontrar($actor, $id);
            $antes = $this->foto($usuario);
            $cambiaAcceso = $antes['rol'] !== $datos->rol->value
                || $antes['todas_las_sucursales'] !== $datos->todasLasSucursales
                || $antes['sucursales'] != $this->ordenar($datos->sucursalesQueCuentan())
                || $antes['excepciones'] != $datos->excepcionesQueCuentan();

            if ($cambiaAcceso) {
                if ($usuario->id === $actor->id) {
                    throw new ErrorDeNegocio('ES_USTED', 'No puede cambiar su propio rol, sucursales ni permisos. Pídalo a otro administrador.', 403);
                }
                $this->comprobarQuePuedeDar($actor, $datos);
            }

            $usuario->fill(['nombre' => $datos->nombre]);
            $usuario->forceFill([
                'rol_id' => Rol::where('codigo', $datos->rol->value)->valueOrFail('id'),
                'todas_las_sucursales' => $datos->todasLasSucursales,
            ])->save();
            if ($cambiaAcceso) {
                $this->guardarSucursales($usuario, $datos);
                $this->guardarExcepciones($usuario, $datos);
            }

            $despues = $this->foto($usuario->fresh());
            if ($antes !== $despues) {
                $this->registrar($cambiaAcceso ? 'CAMBIO_PERMISOS' : 'MODIFICO', $usuario, $antes, $despues, $request);
            }
            if ($cambiaAcceso) {
                $this->avisar($actor, "cambió el rol, las sucursales o los permisos de {$usuario->nombre} ({$usuario->email})");
            }

            return $usuario;
        });
    }

    public function reenviarInvitacion(string $id, Request $request): void
    {
        $this->enTurno($request, function (Usuario $actor) use ($id, $request): void {
            $usuario = $this->encontrar($actor, $id);
            if ($usuario->estado !== 'INVITADO') {
                throw new ErrorDeNegocio('YA_NO_ES_INVITADO', "{$usuario->nombre} ya no tiene una invitación pendiente.", 409);
            }
            $this->registrar('REENVIO_INVITACION', $usuario, null, null, $request);
            EnviarInvitacion::dispatch($usuario->tenant_id, $usuario->id)->afterCommit();
        });
    }

    public function suspender(string $id, Request $request): void
    {
        $this->enTurno($request, function (Usuario $actor) use ($id, $request): void {
            $usuario = $this->encontrar($actor, $id);
            if ($usuario->id === $actor->id) {
                throw new ErrorDeNegocio('ES_USTED', 'No puede suspenderse a sí mismo. Pídalo a otro administrador.', 403);
            }
            if ($usuario->estado === 'SUSPENDIDO') {
                return;
            }
            $antes = $usuario->estado;
            $usuario->forceFill(['estado' => 'SUSPENDIDO'])->save();
            EnlaceAcceso::where('usuario_id', $usuario->id)->whereNull('usado_en')->update(['usado_en' => now()]);
            $cerradas = $this->sesiones->cerrarTodas($usuario);
            $this->registrar('SUSPENDIO', $usuario, ['estado' => $antes], ['estado' => 'SUSPENDIDO', 'sesiones_cerradas' => $cerradas], $request);
            $this->avisar($actor, "suspendió a {$usuario->nombre} ({$usuario->email})");
        });
    }

    /** Quien nunca creó su contraseña vuelve como invitado y recibe otra invitación. */
    public function reactivar(string $id, Request $request): void
    {
        $this->enTurno($request, function (Usuario $actor) use ($id, $request): void {
            $usuario = $this->encontrar($actor, $id);
            if ($usuario->estado !== 'SUSPENDIDO') {
                return;
            }
            $estado = $usuario->password_hash === null ? 'INVITADO' : 'ACTIVO';
            $usuario->forceFill(['estado' => $estado])->save();
            if ($estado === 'INVITADO') {
                EnviarInvitacion::dispatch($usuario->tenant_id, $usuario->id)->afterCommit();
            }
            $this->registrar('REACTIVO', $usuario, ['estado' => 'SUSPENDIDO'], ['estado' => $estado], $request);
            $this->avisar($actor, "reactivó a {$usuario->nombre} ({$usuario->email})");
        });
    }

    /** Por ejemplo, si perdió el celular. Después puede volver a activarlo. */
    public function quitarSegundoFactor(string $id, Request $request): void
    {
        $this->enTurno($request, function (Usuario $actor) use ($id, $request): void {
            $usuario = $this->encontrar($actor, $id);
            if ($usuario->id === $actor->id) {
                throw new ErrorDeNegocio('ES_USTED', 'Desactive su propio segundo factor desde «Mi cuenta».', 403);
            }
            if (! $this->factores->borrar($usuario)) {
                throw new ErrorDeNegocio('SEGUNDO_FACTOR_INACTIVO', "{$usuario->nombre} no tiene el segundo factor activado.", 409);
            }
            $cerradas = $this->sesiones->cerrarTodas($usuario);
            $this->registrar('QUITO_SEGUNDO_FACTOR', $usuario, ['segundo_factor' => true], ['segundo_factor' => false, 'sesiones_cerradas' => $cerradas], $request);
            AvisarCambioDeAcceso::dispatch($actor->tenant_id, $actor->id, "quitó el segundo factor de {$usuario->nombre} ({$usuario->email})", $usuario->id)->afterCommit();
        });
    }

    public function cerrarSesiones(string $id, Request $request): int
    {
        return $this->enTurno($request, function (Usuario $actor) use ($id, $request): int {
            $usuario = $this->encontrar($actor, $id);
            $cerradas = $this->sesiones->cerrarTodas($usuario);
            $this->registrar('CERRO_SESIONES', $usuario, null, ['sesiones_cerradas' => $cerradas], $request);

            return $cerradas;
        });
    }

    public function configurar(RolBase $rol, Permiso $permiso, bool $permitido, Request $request): void
    {
        if ($permiso->alcance($rol) !== Alcance::Configurable) {
            throw new ErrorDeNegocio('NO_CONFIGURABLE', 'Ese permiso es fijo para ese rol. Use una excepción en la persona que lo necesite.', 422);
        }

        $this->enTurno($request, function (Usuario $actor) use ($rol, $permiso, $permitido, $request): void {
            if (! $this->permisos->tiene($actor, $permiso)) {
                throw $this->sinEsePermiso();
            }
            $antes = $this->permisos->empresa($rol)[$permiso->value] ?? false;
            if ($antes === $permitido) {
                return;
            }
            PermisoEmpresa::updateOrCreate(['rol_codigo' => $rol->value, 'permiso' => $permiso->value], ['permitido' => $permitido]);
            $this->auditoria->registrar('CAMBIO_PERMISOS', 'permiso_empresa', null, $actor->id,
                ['rol' => $rol->value, $permiso->value => $antes], ['rol' => $rol->value, $permiso->value => $permitido], $request);
            $nombreRol = Rol::where('codigo', $rol->value)->value('nombre');
            $this->avisar($actor, ($permitido ? 'dio' : 'quitó')." a {$nombreRol} el permiso «{$permiso->nombre()}»");
        });
    }

    /**
     * Los cambios de una empresa van de a uno, y se vuelve a comprobar a quien los hace: si dos administradores
     * se suspenden a la vez, solo uno lo logra y la empresa no se queda sin administrador.
     *
     * @template T
     *
     * @param  Closure(Usuario): T  $accion
     * @return T
     */
    private function enTurno(Request $request, Closure $accion): mixed
    {
        return DB::transaction(function () use ($request, $accion): mixed {
            $id = $request->user()->id;
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['usuarios:'.$request->user()->tenant_id]);
            $actor = Usuario::with('rol', 'tenant')->find($id);
            abort_unless($actor?->puedeIngresar() && $this->permisos->tiene($actor, Permiso::GestionarUsuarios), 403);

            return $accion($actor);
        });
    }

    private function encontrar(Usuario $actor, string $id): Usuario
    {
        $usuario = Usuario::with('rol')->visiblePara($actor)->findOrFail($id);
        if (array_diff($this->permisos->de($usuario), $this->permisos->de($actor)) !== []) {
            throw new ErrorDeNegocio('TIENE_MAS_PERMISOS', "{$usuario->nombre} tiene permisos que usted no tiene. Solo un administrador puede cambiarlo.", 403);
        }

        $propias = $actor->sucursales()->pluck('sucursal.id')->all();
        if (! $actor->todas_las_sucursales && array_diff($usuario->sucursales()->pluck('sucursal.id')->all(), $propias) !== []) {
            throw new ErrorDeNegocio('SUCURSAL_AJENA', "{$usuario->nombre} también trabaja en sucursales que usted no tiene. Pida el cambio a un administrador.", 403);
        }

        return $usuario;
    }

    private function comprobarQuePuedeDar(Usuario $actor, DatosDeUsuario $datos): void
    {
        if (! $datos->rol->usaPanel()) {
            throw new ErrorDeNegocio('ROL_NO_DISPONIBLE', 'Los conductores entrarán por la app y los clientes por el portal. Todavía no se pueden invitar.', 422, 'rol');
        }

        $daria = Permiso::resultantes($datos->rol, $this->permisos->empresa($datos->rol), $datos->excepcionesQueCuentan());
        if (array_diff($daria, $this->permisos->de($actor)) !== []) {
            throw $this->sinEsePermiso();
        }

        if (! $datos->todasLasSucursales && $datos->sucursales === []) {
            throw new ErrorDeNegocio('FALTA_SUCURSAL', 'Elija al menos una sucursal, o marque todas.', 422, 'sucursales');
        }
        // Se revisa dentro del turno: pudieron quitarla después de abrir el formulario.
        if (Sucursal::whereKey($datos->sucursalesQueCuentan())->count() !== count($datos->sucursalesQueCuentan())) {
            throw new ErrorDeNegocio('SUCURSAL_NO_EXISTE', 'Una de las sucursales ya no existe. Recargue la página.', 422, 'sucursales');
        }
        if (! $actor->todas_las_sucursales) {
            $propias = $actor->sucursales()->pluck('sucursal.id')->all();
            if ($datos->todasLasSucursales || array_diff($datos->sucursales, $propias) !== []) {
                throw new ErrorDeNegocio('SUCURSAL_AJENA', 'Solo puede dar acceso a las sucursales que usted tiene.', 403, 'sucursales');
            }
        }
    }

    private function sinEsePermiso(): ErrorDeNegocio
    {
        return new ErrorDeNegocio('NO_PUEDE_DAR_ESE_PERMISO', 'No puede dar un permiso que usted no tiene. Pídalo a un administrador.', 403);
    }

    private function guardarSucursales(Usuario $usuario, DatosDeUsuario $datos): void
    {
        $quedan = $datos->sucursalesQueCuentan();
        UsuarioSucursal::where('usuario_id', $usuario->id)->whereNotIn('sucursal_id', $quedan)->delete();
        foreach ($quedan as $sucursal) {
            UsuarioSucursal::firstOrCreate(['usuario_id' => $usuario->id, 'sucursal_id' => $sucursal]);
        }
    }

    private function guardarExcepciones(Usuario $usuario, DatosDeUsuario $datos): void
    {
        $quedan = $datos->excepcionesQueCuentan();
        UsuarioPermiso::where('usuario_id', $usuario->id)->whereNotIn('permiso', array_keys($quedan))->delete();
        foreach ($quedan as $permiso => $permitido) {
            UsuarioPermiso::updateOrCreate(['usuario_id' => $usuario->id, 'permiso' => $permiso], ['permitido' => $permitido]);
        }
    }

    private function foto(Usuario $usuario): array
    {
        $excepciones = $this->permisos->excepciones($usuario);
        ksort($excepciones);

        return [
            'nombre' => $usuario->nombre,
            'rol' => $usuario->rol->codigo,
            'todas_las_sucursales' => $usuario->todas_las_sucursales,
            'sucursales' => $this->ordenar($usuario->sucursales()->pluck('sucursal.id')->all()),
            'excepciones' => $excepciones,
        ];
    }

    private function ordenar(array $valores): array
    {
        sort($valores);

        return $valores;
    }

    private function registrar(string $accion, Usuario $sobre, ?array $antes, ?array $despues, Request $request): void
    {
        $this->auditoria->registrar($accion, 'usuario', $sobre->id, $request->user()->id, $antes, $despues, $request);
    }

    private function avisar(Usuario $actor, string $que): void
    {
        AvisarCambioDeAcceso::dispatch($actor->tenant_id, $actor->id, $que)->afterCommit();
    }
}
