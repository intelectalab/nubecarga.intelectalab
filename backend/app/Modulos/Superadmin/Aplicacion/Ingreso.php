<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Dominio\Codigo;
use App\Modulos\Acceso\Dominio\CodigoTemporal;
use App\Modulos\Acceso\Infraestructura\ClaveSenuelo;
use App\Modulos\Acceso\Infraestructura\ControlDeIntentos;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\SesionDeSuperadmin;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;

/** Ingreso del equipo de NubeCarga: contraseña y, siempre, código de la app. */
final class Ingreso
{
    public function __construct(private readonly ControlDeIntentos $intentos, private readonly Bitacora $bitacora) {}

    /** Aparte de los intentos de las empresas, aunque la persona use el mismo correo. */
    public static function claveDeIntentos(string $correo): string
    {
        return "superadmin:{$correo}";
    }

    /** Devuelve un código que recuerda por unos minutos quién está entrando. Todavía no es una sesión. */
    public function comprobarClave(string $correo, #[\SensitiveParameter] string $clave, Request $request): string
    {
        // Todo rechazo tarda lo mismo: la demora no revela si el correo existe.
        return (new Timebox)->call(function (Timebox $tiempo) use ($correo, $clave, $request): string {
            $correo = mb_strtolower(trim($correo));
            $cuenta = Superadmin::where('email', $correo)->where('estado', 'ACTIVO')->first();
            $this->exigir(self::claveDeIntentos($correo), $cuenta, $request, 'INGRESO_INCORRECTO', 'El correo o la contraseña no son correctos.', 401, null,
                fn () => Hash::check($clave, $cuenta?->password_hash ?? ClaveSenuelo::huella()) && $cuenta !== null);

            $pendiente = Codigo::nuevo();
            Cache::put("superadmin:pendiente:{$pendiente->huella}", ['id' => $cuenta->id, 'version' => $this->version($cuenta)], now()->addMinutes(config('acceso.segundo_factor_minutos')));
            $tiempo->returnEarly();

            return $pendiente->texto;
        }, config('acceso.demora_minima_ms') * 1000);
    }

    /** Devuelve el código de la sesión. */
    public function comprobarCodigo(#[\SensitiveParameter] string $pendiente, #[\SensitiveParameter] string $temporal, Request $request): string
    {
        $clave = 'superadmin:pendiente:'.Codigo::desde($pendiente)->huella;
        $datos = Cache::get($clave);
        $cuenta = is_array($datos) ? Superadmin::where('estado', 'ACTIVO')->find($datos['id']) : null;
        // Si reiniciaron la cuenta mientras tanto, empieza de nuevo.
        if ($cuenta === null || ! hash_equals($datos['version'], $this->version($cuenta))) {
            throw $this->vencido();
        }

        $this->exigir("superadmin:codigo:{$cuenta->id}", $cuenta, $request, 'CODIGO_INCORRECTO', 'El código no es correcto o ya se usó.', 422, 'codigo', function () use ($cuenta, $temporal): bool {
            $paso = CodigoTemporal::pasoValido($cuenta->secreto, (string) preg_replace('/\D/', '', $temporal), now()->getTimestamp());

            // La condición va en la misma instrucción: el mismo código no sirve dos veces, ni a la vez.
            return $paso !== null && Superadmin::whereKey($cuenta->id)->where('ultimo_paso', '<', $paso)->update(['ultimo_paso' => $paso]) === 1;
        });
        // Solo una petición se lleva el ingreso pendiente.
        if (Cache::pull($clave) === null) {
            throw $this->vencido();
        }

        return DB::connection('pgsql_plataforma')->transaction(function () use ($cuenta, $request): string {
            $codigo = Codigo::nuevo();
            SesionDeSuperadmin::create([
                'usuario_id' => $cuenta->id,
                'codigo_hash' => $codigo->huella,
                'ultimo_uso' => now(),
                'vence' => now()->addHours(config('superadmin.sesion_horas')),
                'ip' => $request->ip(),
                'agente' => Auditoria::agente($request),
            ]);
            $cuenta->update(['ultimo_acceso' => now()]);
            $this->bitacora->registrar($request, Accion::Ingreso, $cuenta->id);

            return $codigo->texto;
        });
    }

    public function reconocer(#[\SensitiveParameter] string $codigo): ?SesionDeSuperadmin
    {
        $sesion = SesionDeSuperadmin::with('usuario')->where('codigo_hash', Codigo::desde($codigo)->huella)
            ->whereNull('revocada_en')->where('vence', '>', now())
            ->where('ultimo_uso', '>', now()->subMinutes(config('superadmin.inactividad_minutos')))->first();
        if ($sesion?->usuario->estado !== 'ACTIVO') {
            return null;
        }
        // Una vez por minuto basta para medir la inactividad.
        if ($sesion->ultimo_uso->lt(now()->subMinute())) {
            $sesion->update(['ultimo_uso' => now()]);
        }

        return $sesion;
    }

    public function salir(SesionDeSuperadmin $sesion, Request $request): void
    {
        $sesion->update(['revocada_en' => now()]);
        $this->bitacora->registrar($request, Accion::Salio, $sesion->usuario_id);
    }

    /** @param  \Closure(): bool  $comprobar */
    private function exigir(string $clave, ?Superadmin $cuenta, Request $request, string $error, string $mensaje, int $estado, ?string $campo, \Closure $comprobar): void
    {
        $ip = $request->ip();
        $this->rechazarSiHayPausa($clave, $ip);
        $permitido = $this->intentos->contar($clave, $ip);
        if ($permitido && $comprobar()) {
            $this->intentos->limpiar($clave, $ip);

            return;
        }

        $quedan = $this->intentos->fallo($clave, $ip);
        if ($cuenta !== null) {
            $this->bitacora->registrar($request, Accion::IngresoFallido, $cuenta->id, detalle: $campo === null ? 'Contraseña incorrecta' : 'Código incorrecto');
        }
        $this->rechazarSiHayPausa($clave, $ip);
        throw new ErrorDeNegocio($error, $mensaje.' '.($quedan === 1 ? 'Le queda 1 intento' : "Le quedan {$quedan} intentos").' antes de una pausa.', $estado, $campo);
    }

    private function rechazarSiHayPausa(string $clave, ?string $ip): void
    {
        $segundos = $this->intentos->pausa($clave, $ip);
        if ($segundos > 0) {
            $minutos = (int) ceil($segundos / 60);
            throw new ErrorDeNegocio('INGRESO_EN_PAUSA', 'Ingreso en pausa por '.($minutos === 1 ? '1 minuto' : "{$minutos} minutos").'. Hubo demasiados intentos fallidos seguidos. Espere y vuelva a intentar.', 429, cabeceras: ['Retry-After' => $segundos]);
        }
    }

    private function version(Superadmin $cuenta): string
    {
        return hash('sha256', (string) $cuenta->password_hash);
    }

    private function vencido(): ErrorDeNegocio
    {
        return new ErrorDeNegocio('INGRESO_VENCIDO', 'Pasó demasiado tiempo. Escriba otra vez su correo y contraseña.', 401);
    }
}
