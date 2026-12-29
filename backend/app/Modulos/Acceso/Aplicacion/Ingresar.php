<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\BuscadorDeTenant;
use App\Modulos\Acceso\Infraestructura\ControlDeIntentos;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

use function Illuminate\Support\defer;

final class Ingresar
{
    public function __construct(
        private readonly BuscadorDeTenant $buscador,
        private readonly ContextoTenant $contexto,
        private readonly ControlDeIntentos $intentos,
        private readonly Sesiones $sesiones,
        private readonly SegundosFactores $factores,
        private readonly Auditoria $auditoria,
    ) {}

    /** Todo rechazo tarda lo mismo: la demora no revela si el correo existe. */
    public function ejecutar(string $correo, #[\SensitiveParameter] string $clave, Request $request): CodigosDeSesion|IngresoPendiente
    {
        return (new Timebox)->call(function (Timebox $tiempo) use ($correo, $clave, $request): CodigosDeSesion|IngresoPendiente {
            $codigos = $this->comprobar($correo, $clave, $request);
            $tiempo->returnEarly();

            return $codigos;
        }, config('acceso.demora_minima_ms') * 1000);
    }

    private function comprobar(string $correo, #[\SensitiveParameter] string $clave, Request $request): CodigosDeSesion|IngresoPendiente
    {
        $correo = Usuario::normalizarCorreo($correo);
        $ip = $request->ip();
        $this->rechazarSiHayPausa($correo, $ip);
        if (! $this->intentos->contar($correo, $ip)) {
            $this->intentos->fallo($correo, $ip);
            $this->rechazarSiHayPausa($correo, $ip);
        }

        $tenant = $this->buscador->porCorreo($correo);
        if ($tenant !== null) {
            $this->contexto->fijar($tenant);
        }
        $usuario = $tenant === null ? null : Usuario::with('tenant', 'rol')->where('email', $correo)->first();

        // Siempre se revisa una contraseña, exista o no el correo: así la demora no lo revela.
        $correcta = Hash::check($clave, $usuario?->password_hash ?? $this->huellaSenuelo());
        if (! $correcta || $usuario?->password_hash === null) {
            $this->rechazar($correo, $usuario, $request);
        }

        $this->intentos->limpiar($correo, $ip);
        if (! $usuario->puedeIngresar()) {
            throw new ErrorDeNegocio('ACCESO_SUSPENDIDO', 'Su acceso está suspendido. Comuníquese con el administrador de su empresa.', 403);
        }

        return DB::transaction(function () use ($usuario, $clave, $request): CodigosDeSesion|IngresoPendiente {
            if (Hash::needsRehash($usuario->password_hash)) {
                $usuario->forceFill(['password_hash' => Hash::make($clave)])->save();
            }
            if ($this->factores->activo($usuario) !== null) {
                return $this->factores->dejarPendiente($usuario);
            }
            $codigos = $this->sesiones->abrir($usuario, $request);
            $this->auditoria->registrar('INGRESO', 'usuario', $usuario->id, $usuario->id, request: $request);

            return $codigos;
        });
    }

    private function rechazar(string $correo, ?Usuario $usuario, Request $request): never
    {
        $proxima = $this->intentos->proximaPausa($correo, $request->ip());
        $quedan = $this->intentos->fallo($correo, $request->ip());

        if ($usuario !== null) {
            $this->registrarFallo($usuario, $quedan === 0, $request);
        }
        $this->rechazarSiHayPausa($correo, $request->ip());

        $intentos = $quedan === 1 ? 'Le queda 1 intento' : "Le quedan {$quedan} intentos";
        throw new ErrorDeNegocio(
            'INGRESO_INCORRECTO',
            "El correo o la contraseña no son correctos. {$intentos} antes de una pausa de {$proxima} minutos.",
            401,
        );
    }

    /** Se anota después de responder, para que un correo registrado no tarde más que uno inventado. */
    private function registrarFallo(Usuario $usuario, bool $enPausa, Request $request): void
    {
        [$tenant, $id] = [$usuario->tenant_id, $usuario->id];
        defer(function () use ($tenant, $id, $enPausa, $request): void {
            $this->contexto->fijar($tenant);
            $this->auditoria->registrar($enPausa ? 'INGRESO_EN_PAUSA' : 'INGRESO_FALLIDO', 'usuario', $id, $id, request: $request);
            $this->contexto->limpiar();
        })->always();
    }

    private function rechazarSiHayPausa(string $correo, ?string $ip): void
    {
        $segundos = $this->intentos->pausa($correo, $ip);
        if ($segundos === 0) {
            return;
        }

        $minutos = (int) ceil($segundos / 60);
        $tiempo = $minutos === 1 ? '1 minuto' : "{$minutos} minutos";
        throw new ErrorDeNegocio(
            'INGRESO_EN_PAUSA',
            "Ingreso en pausa por {$tiempo}. Hubo demasiados intentos fallidos seguidos. Espere, o cree una contraseña nueva si la olvidó.",
            429,
            cabeceras: ['Retry-After' => $segundos],
        );
    }

    private function huellaSenuelo(): string
    {
        return Cache::rememberForever('ingreso:senuelo:'.md5(serialize(config('hashing'))), fn () => Hash::make(Str::random(40)));
    }
}
