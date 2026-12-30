<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Dominio\Codigo;
use App\Modulos\Acceso\Dominio\CodigoTemporal;
use App\Modulos\Acceso\Dominio\ReglaDeClave;
use App\Modulos\Acceso\Infraestructura\ControlDeIntentos;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\SesionDeSuperadmin;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Crea las cuentas del equipo. Solo desde el servidor: no hay registro ni recuperación por la web. */
final class Cuentas
{
    public function __construct(private readonly Bitacora $bitacora, private readonly ControlDeIntentos $intentos) {}

    /**
     * Crea la cuenta o, si ya existe, la reinicia: deja de servir su contraseña y su segundo factor y se cierran sus sesiones.
     * Devuelve el enlace de un solo uso para activarla.
     */
    public function preparar(string $nombre, string $correo): string
    {
        $codigo = Codigo::nuevo();
        DB::connection('pgsql_plataforma')->transaction(function () use ($nombre, $correo, $codigo): void {
            $cuenta = Superadmin::firstOrNew(['email' => $correo]);
            $cuenta->fill([
                'nombre' => $nombre,
                'estado' => 'INVITADO',
                'password_hash' => null,
                'secreto' => CodigoTemporal::secretoNuevo(),
                'ultimo_paso' => 0,
                'activacion_hash' => $codigo->huella,
                'activacion_vence' => now()->addMinutes(config('superadmin.activacion_minutos')),
            ])->save();
            SesionDeSuperadmin::where('usuario_id', $cuenta->id)->whereNull('revocada_en')->update(['revocada_en' => now()]);
        });

        // Después de #: el navegador no lo manda a ningún servidor ni queda en sus registros.
        return config('acceso.url_web').'/superadmin/activar#'.$codigo->texto;
    }

    public function porActivar(#[\SensitiveParameter] string $codigo): Superadmin
    {
        return Superadmin::where('activacion_hash', Codigo::desde($codigo)->huella)->where('estado', 'INVITADO')->where('activacion_vence', '>', now())->first()
            ?? throw new ErrorDeNegocio('ENLACE_VENCIDO', 'Este enlace ya no sirve. Venció o ya se usó. Genere uno nuevo desde el servidor.', 410);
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
                throw new ErrorDeNegocio('ENLACE_VENCIDO', 'Este enlace ya no sirve. Venció o ya se usó. Genere uno nuevo desde el servidor.', 410);
            }
            $this->bitacora->registrar($request, Accion::ActivoCuenta, $cuenta->id);
        });
        $this->intentos->limpiar(Ingreso::claveDeIntentos($cuenta->email), $request->ip());
    }
}
