<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Dominio\Codigo;
use App\Modulos\Acceso\Dominio\CodigoTemporal;
use App\Modulos\Acceso\Dominio\ReglaDeClave;
use App\Modulos\Acceso\Infraestructura\ControlDeIntentos;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Dominio\RolDelEquipo;
use App\Modulos\Superadmin\Infraestructura\Modelos\SesionDeSuperadmin;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Cómo se activa una cuenta del equipo. No hay registro ni recuperación por la web: la crea el servidor o la invita un administrador. */
final class Cuentas
{
    public function __construct(private readonly Bitacora $bitacora, private readonly ControlDeIntentos $intentos) {}

    /**
     * Crea la cuenta o, si ya existe, la reinicia: deja de servir su contraseña y su segundo factor y se cierran sus sesiones.
     * Devuelve el enlace de un solo uso para activarla. Quien entra al servidor ya lo controla todo: su cuenta administra al equipo.
     */
    public function preparar(string $nombre, string $correo): string
    {
        return DB::connection('pgsql_plataforma')->transaction(function () use ($nombre, $correo): string {
            $cuenta = Superadmin::firstOrNew(['email' => $correo]);
            $cuenta->rol ??= RolDelEquipo::Administrador;
            $cuenta->nombre = $nombre;
            $this->dejarSinAcceso($cuenta, 'INVITADO');

            return $this->enlaceNuevo($cuenta, config('superadmin.activacion_minutos'));
        });
    }

    /** Dejan de servir su contraseña, su segundo factor y sus enlaces, y se cierran sus sesiones. */
    public function dejarSinAcceso(Superadmin $cuenta, string $estado): void
    {
        $cuenta->fill(['estado' => $estado, 'password_hash' => null, 'secreto' => null, 'ultimo_paso' => 0, 'activacion_hash' => null, 'activacion_vence' => null])->save();
        $this->cerrarSesiones($cuenta->id);
    }

    public function cerrarSesiones(string $id, ?string $menos = null): int
    {
        return SesionDeSuperadmin::where('usuario_id', $id)->whereNull('revocada_en')->when($menos, fn ($c) => $c->whereKeyNot($menos))->update(['revocada_en' => now()]);
    }

    /** El anterior deja de servir. */
    public function enlaceNuevo(Superadmin $cuenta, int $minutos): string
    {
        $codigo = Codigo::nuevo();
        $cuenta->update(['secreto' => CodigoTemporal::secretoNuevo(), 'activacion_hash' => $codigo->huella, 'activacion_vence' => now()->addMinutes($minutos)]);

        // Después de #: el navegador no lo manda a ningún servidor ni queda en sus registros.
        return config('acceso.url_web').'/superadmin/activar#'.$codigo->texto;
    }

    public function porActivar(#[\SensitiveParameter] string $codigo): Superadmin
    {
        return Superadmin::where('activacion_hash', Codigo::desde($codigo)->huella)->where('estado', 'INVITADO')->where('activacion_vence', '>', now())->first()
            ?? throw new ErrorDeNegocio('ENLACE_VENCIDO', 'Este enlace ya no sirve. Venció o ya se usó. Pida a un administrador del equipo que le envíe otro.', 410);
    }

    public function activar(#[\SensitiveParameter] string $codigo, #[\SensitiveParameter] string $clave, #[\SensitiveParameter] string $temporal, Request $request): void
    {
        $cuenta = $this->porActivar($codigo);
        $problema = ReglaDeClave::problema($clave, $cuenta->email, config('acceso.clave_minimo'), config('acceso.clave_maximo'));
        if ($problema !== null) {
            throw new ErrorDeNegocio('CLAVE_NO_SIRVE', $problema, 422, 'clave');
        }
        $paso = CodigoTemporal::pasoValido($cuenta->secreto, (string) preg_replace('/\D/', '', $temporal), now()->getTimestamp());
        if ($paso === null) {
            throw new ErrorDeNegocio('CODIGO_INCORRECTO', 'El código no es correcto. Revise que la hora de su celular sea automática.', 422, 'codigo');
        }

        DB::connection('pgsql_plataforma')->transaction(function () use ($cuenta, $clave, $paso, $request): void {
            // Si dos personas lo usan a la vez, solo una lo logra.
            $activadas = Superadmin::whereKey($cuenta->id)->where('activacion_hash', $cuenta->activacion_hash)->update([
                'password_hash' => Hash::make($clave), 'ultimo_paso' => $paso, 'estado' => 'ACTIVO', 'activacion_hash' => null, 'activacion_vence' => null,
            ]);
            if ($activadas !== 1) {
                throw new ErrorDeNegocio('ENLACE_VENCIDO', 'Este enlace ya no sirve. Venció o ya se usó. Pida a un administrador del equipo que le envíe otro.', 410);
            }
            $this->bitacora->registrar($request, Accion::ActivoCuenta, $cuenta->id);
        });
        $this->intentos->limpiar(Ingreso::claveDeIntentos($cuenta->email), $request->ip());
    }
}
