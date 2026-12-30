<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Aplicacion\CrearEmpresa;
use App\Modulos\Acceso\Infraestructura\EnviarInvitacion;
use App\Modulos\Sitio\Dominio\Etapa;
use App\Modulos\Superadmin\Dominio\Accion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Empresa;
use App\Modulos\Superadmin\Infraestructura\Modelos\Solicitud;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Empresas
{
    public function __construct(
        private readonly CrearEmpresa $crear,
        private readonly ContextoTenant $contexto,
        private readonly Bitacora $bitacora,
    ) {}

    /**
     * Crea la empresa e invita a su administrador, con las mismas reglas que el comando interno.
     *
     * @param  array{ruc: string, razon_social: string, administrador: string, correo: string, solicitud_id?: ?string}  $datos
     * @return string id de la empresa
     */
    public function crear(array $datos, Superadmin $actor, Request $request): string
    {
        return DB::connection('pgsql_plataforma')->transaction(function () use ($datos, $actor, $request): string {
            // Con la solicitud reservada, dos personas no crean dos empresas de la misma.
            $solicitud = ($datos['solicitud_id'] ?? null) === null ? null : Solicitud::lockForUpdate()->findOrFail($datos['solicitud_id']);
            if ($solicitud !== null && $solicitud->empresa_id !== null) {
                throw new ErrorDeNegocio('SOLICITUD_CON_EMPRESA', 'Ya se creó una empresa con esta solicitud. Ábrala desde la ficha de la solicitud.', 409);
            }
            if ($solicitud !== null && $solicitud->etapa !== Etapa::Cerrado) {
                throw new ErrorDeNegocio('SOLICITUD_ABIERTA', 'La solicitud todavía no está cerrada. Pásela a «Cerrado» antes de crear su empresa.', 409);
            }

            try {
                $id = $this->crear->ejecutar($datos['ruc'], $datos['razon_social'], $datos['administrador'], $datos['correo'])->tenant_id;
            } catch (UniqueConstraintViolationException $e) {
                throw str_contains($e->getMessage(), 'usuario_email_unico')
                    ? new ErrorDeNegocio('CORREO_REPETIDO', 'Ese correo ya tiene acceso a una empresa. Use otro: cada correo pertenece a una sola.', 422, 'correo')
                    : new ErrorDeNegocio('RUC_REPETIDO', 'Ya hay una empresa con ese RUC. Búsquela en la lista.', 422, 'ruc');
            } finally {
                $this->contexto->limpiar();
            }

            $solicitud?->update(['empresa_id' => $id]);
            $this->bitacora->registrar($request, Accion::CreoEmpresa, $actor->id, 'tenant', $id, $datos['razon_social'], "RUC {$datos['ruc']}. Se invitó a {$datos['administrador']}");

            return $id;
        });
    }

    public function suspender(string $id, string $motivo, Superadmin $actor, Request $request): void
    {
        $this->cambiarEstado($id, 'ACTIVO', 'SUSPENDIDO', Accion::SuspendioEmpresa, $motivo, $actor, $request);
    }

    public function reactivar(string $id, string $motivo, Superadmin $actor, Request $request): void
    {
        $this->cambiarEstado($id, 'SUSPENDIDO', 'ACTIVO', Accion::ReactivoEmpresa, $motivo, $actor, $request);
    }

    public function reenviarInvitacion(string $id, string $usuarioId, Superadmin $actor, Request $request): void
    {
        $empresa = Empresa::findOrFail($id);
        $persona = $this->administradores($id)->firstWhere('id', $usuarioId) ?? abort(404);
        if ($persona->estado !== 'INVITADO') {
            throw new ErrorDeNegocio('INVITACION_ACEPTADA', "{$persona->nombre} ya aceptó su invitación. Recargue la página.", 409);
        }
        if ($empresa->estado !== 'ACTIVO') {
            throw new ErrorDeNegocio('EMPRESA_SUSPENDIDA', 'La empresa está suspendida. Reactívela antes de reenviar la invitación.', 409);
        }
        $this->bitacora->registrar($request, Accion::ReenvioInvitacion, $actor->id, 'tenant', $id, $empresa->razon_social, "A {$persona->nombre}");
        EnviarInvitacion::dispatch($id, $usuarioId);
    }

    /** Quienes administran la empresa. De las demás personas solo se cuenta cuántas son. */
    public function administradores(string $id): Collection
    {
        return DB::connection('pgsql_plataforma')->table('usuario')->join('rol', 'rol.id', '=', 'usuario.rol_id')
            ->where('tenant_id', $id)->where('rol.codigo', 'ADMINISTRADOR')->whereNull('usuario.deleted_at')
            ->orderBy('usuario.created_at')->get(['usuario.id', 'usuario.nombre', 'usuario.email', 'usuario.estado', 'usuario.ultimo_acceso']);
    }

    private function cambiarEstado(string $id, string $de, string $a, Accion $accion, string $motivo, Superadmin $actor, Request $request): void
    {
        DB::connection('pgsql_plataforma')->transaction(function () use ($id, $de, $a, $accion, $motivo, $actor, $request): void {
            $empresa = Empresa::lockForUpdate()->findOrFail($id);
            if ($empresa->estado !== $de) {
                throw new ErrorDeNegocio('ESTADO_YA_CAMBIADO', $a === 'SUSPENDIDO' ? 'La empresa ya está suspendida. Recargue la página.' : 'La empresa ya está activa. Recargue la página.', 409);
            }
            $empresa->update(['estado' => $a]);
            $this->bitacora->registrar($request, $accion, $actor->id, 'tenant', $id, $empresa->razon_social, $motivo);
        });
    }
}
