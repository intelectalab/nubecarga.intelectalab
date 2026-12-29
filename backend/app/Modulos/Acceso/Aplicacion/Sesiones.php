<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Dominio\Codigo;
use App\Modulos\Acceso\Infraestructura\BuscadorDeTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Sesion;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Sesiones
{
    /** Dos pestañas pueden renovar a la vez; pasado este tiempo, repetir un código es señal de robo. */
    private const TOLERANCIA_SEGUNDOS = 30;

    public function __construct(
        private readonly BuscadorDeTenant $buscador,
        private readonly ContextoTenant $contexto,
        private readonly Auditoria $auditoria,
    ) {}

    public function abrir(Usuario $usuario, Request $request): CodigosDeSesion
    {
        [$acceso, $refresco] = [Codigo::nuevo(), Codigo::nuevo()];
        $maximo = now()->addDays(config('acceso.sesion_dias'));
        $sesion = Sesion::create([
            'usuario_id' => $usuario->id,
            'acceso_hash' => $acceso->huella,
            'acceso_vence' => now()->addMinutes(config('acceso.acceso_minutos')),
            'refresco_hash' => $refresco->huella,
            'vence' => $this->vencimiento($maximo),
            'vence_maximo' => $maximo,
            'ip' => $request->ip(),
            'agente' => Auditoria::agente($request),
        ]);
        $usuario->forceFill(['ultimo_acceso' => now()])->save();

        return new CodigosDeSesion($acceso->texto, $refresco->texto, $sesion->vence);
    }

    /** Reconoce la sesión y fija su empresa. Null si no sirve. */
    public function reconocer(string $acceso): ?Sesion
    {
        $codigo = Codigo::desde($acceso);
        $tenant = $this->buscador->porAcceso($codigo);
        if ($tenant === null) {
            return null;
        }

        $this->contexto->fijar($tenant);
        $sesion = Sesion::with('usuario.tenant', 'usuario.rol')->where('acceso_hash', $codigo->huella)->first();
        if ($sesion?->estaAbierta() && $sesion->acceso_vence->isFuture() && $sesion->usuario?->puedeIngresar()) {
            return $sesion;
        }
        $this->contexto->limpiar();

        return null;
    }

    public function renovar(string $refresco, Request $request): CodigosDeSesion|ResultadoDeRenovacion
    {
        $codigo = Codigo::desde($refresco);
        $tenant = $this->buscador->porRefresco($codigo);
        if ($tenant === null) {
            return ResultadoDeRenovacion::Rechazada;
        }
        $this->contexto->fijar($tenant);

        return DB::transaction(function () use ($codigo, $request): CodigosDeSesion|ResultadoDeRenovacion {
            $sesion = Sesion::where(fn ($c) => $c->where('refresco_hash', $codigo->huella)->orWhere('refresco_anterior_hash', $codigo->huella))
                ->lockForUpdate()->first();
            if (! $sesion?->estaAbierta() || ! $sesion->usuario?->puedeIngresar()) {
                return ResultadoDeRenovacion::Rechazada;
            }

            if (! hash_equals($sesion->refresco_hash, $codigo->huella)) {
                if ($sesion->renovada_en->gt(now()->subSeconds(self::TOLERANCIA_SEGUNDOS))) {
                    return ResultadoDeRenovacion::YaRenovada;
                }
                $sesion->update(['revocada_en' => now()]);
                $this->auditoria->registrar('SESION_CERRADA_POR_CODIGO_REPETIDO', 'sesion', $sesion->id, $sesion->usuario_id, request: $request);

                return ResultadoDeRenovacion::Rechazada;
            }

            [$acceso, $nuevo] = [Codigo::nuevo(), Codigo::nuevo()];
            $sesion->update([
                'acceso_hash' => $acceso->huella,
                'acceso_vence' => now()->addMinutes(config('acceso.acceso_minutos')),
                'refresco_anterior_hash' => $sesion->refresco_hash,
                'refresco_hash' => $nuevo->huella,
                'renovada_en' => now(),
                'vence' => $this->vencimiento($sesion->vence_maximo),
            ]);
            $sesion->usuario->forceFill(['ultimo_acceso' => now()])->save();

            return new CodigosDeSesion($acceso->texto, $nuevo->texto, $sesion->vence);
        });
    }

    public function cerrar(Sesion $sesion, Request $request): void
    {
        $sesion->update(['revocada_en' => now()]);
        $this->auditoria->registrar('SALIO', 'sesion', $sesion->id, $sesion->usuario_id, request: $request);
    }

    public function cerrarTodas(Usuario $usuario): int
    {
        return Sesion::where('usuario_id', $usuario->id)->whereNull('revocada_en')->update(['revocada_en' => now()]);
    }

    private function vencimiento(Carbon $maximo): Carbon
    {
        return now()->addHours(config('acceso.inactividad_horas'))->min($maximo);
    }
}
