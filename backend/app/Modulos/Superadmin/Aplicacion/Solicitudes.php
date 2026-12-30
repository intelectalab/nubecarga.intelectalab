<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Sitio\Dominio\Etapa;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Solicitud;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Solicitudes
{
    /** Lo que confirma quien registra a mano: también esos datos necesitan consentimiento (Ley 29733). */
    public const CONSENTIMIENTO = 'Registrado por el equipo de NubeCarga, que confirma que la persona aceptó ser contactada.';

    public function __construct(private readonly Bitacora $bitacora) {}

    /** @param array<string, string|null> $datos */
    public function registrar(array $datos, Superadmin $actor, Request $request): string
    {
        return $this->enTransaccion(function () use ($datos, $actor, $request): string {
            $s = Solicitud::create($datos + ['origen' => 'MANUAL', 'etapa' => Etapa::Nuevo, 'consentimiento_texto' => self::CONSENTIMIENTO, 'consentimiento_at' => now()]);
            $this->anotar($request, Accion::RegistroSolicitud, $actor, $s);

            return $s->id;
        });
    }

    public function cambiarEtapa(string $id, Etapa $etapa, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $etapa, $actor, $request): void {
            $s = Solicitud::lockForUpdate()->findOrFail($id);
            if ($s->etapa === $etapa) {
                return;
            }
            if ($s->empresa_id !== null) {
                throw new ErrorDeNegocio('SOLICITUD_CON_EMPRESA', 'La solicitud ya tiene su empresa creada y queda en «Cerrado».', 409);
            }
            $antes = $s->etapa;
            $s->update(['etapa' => $etapa]);
            $this->anotar($request, Accion::CambioEtapa, $actor, $s, "De {$antes->nombre()} a {$etapa->nombre()}");
        });
    }

    public function anotarSeguimiento(string $id, string $texto, Superadmin $actor): void
    {
        Solicitud::findOrFail($id)->notas()->create(['usuario_id' => $actor->id, 'texto' => $texto]);
    }

    public function archivar(string $id, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $actor, $request): void {
            $s = Solicitud::lockForUpdate()->findOrFail($id);
            $s->delete();
            $this->anotar($request, Accion::ArchivoSolicitud, $actor, $s);
        });
    }

    public function restaurar(string $id, Superadmin $actor, Request $request): void
    {
        $this->enTransaccion(function () use ($id, $actor, $request): void {
            $s = Solicitud::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $s->restore();
            $this->anotar($request, Accion::RestauroSolicitud, $actor, $s);
        });
    }

    private function anotar(Request $request, Accion $accion, Superadmin $actor, Solicitud $s, ?string $detalle = null): void
    {
        $this->bitacora->registrar($request, $accion, $actor->id, 'solicitud_demo', $s->id, $s->empresa, $detalle);
    }

    private function enTransaccion(\Closure $accion): mixed
    {
        return DB::connection('pgsql_plataforma')->transaction($accion);
    }
}
