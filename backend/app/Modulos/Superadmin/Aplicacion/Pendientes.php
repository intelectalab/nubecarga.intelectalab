<?php

namespace App\Modulos\Superadmin\Aplicacion;

use App\Modulos\Sitio\Dominio\Etapa;
use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use App\Modulos\Superadmin\Infraestructura\Modelos\DatoNegocio;
use App\Modulos\Superadmin\Infraestructura\Modelos\DocumentoLegal;
use App\Modulos\Superadmin\Infraestructura\Modelos\Empresa;
use App\Modulos\Superadmin\Infraestructura\Modelos\PlanDeEmpresa;
use App\Modulos\Superadmin\Infraestructura\Modelos\Reclamacion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Solicitud;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Lo que el equipo tiene por atender hoy. De cada grupo se muestran los más urgentes y cuántos hay en total. */
final class Pendientes
{
    private const POR_GRUPO = 5;

    /** @return array<string, mixed> */
    public function deHoy(): array
    {
        $hoy = PlanesDeEmpresas::hoy();
        $reclamos = Reclamacion::whereNull('respuesta');
        $solicitudes = Solicitud::where('etapa', Etapa::Nuevo->value);
        $invitaciones = DB::connection('pgsql_plataforma')->table('usuario')->join('rol', 'rol.id', '=', 'usuario.rol_id')->join('tenant', 'tenant.id', '=', 'usuario.tenant_id')
            ->where('rol.codigo', 'ADMINISTRADOR')->where('usuario.estado', 'INVITADO')->whereNull('usuario.deleted_at')
            ->where('tenant.estado', 'ACTIVO')->whereNull('tenant.deleted_at');
        $sinPlan = Empresa::where('estado', 'ACTIVO')
            ->whereNotIn('id', PlanDeEmpresa::whereNull('anulado_at')->where('desde', '<=', $hoy)->select('empresa_id'));

        return [
            'empresas' => [
                'activas' => Empresa::where('estado', 'ACTIVO')->count(),
                'suspendidas' => Empresa::where('estado', 'SUSPENDIDO')->count(),
                'nuevas' => Empresa::where('fecha_alta', '>=', now('America/Lima')->startOfMonth()->utc())->count(),
            ],
            'reclamos' => [
                'total' => (clone $reclamos)->count(),
                'vencidos' => (clone $reclamos)->where('vence', '<', $hoy)->count(),
                'filas' => $reclamos->orderBy('vence')->orderBy('correlativo')->limit(self::POR_GRUPO)->get()->map(fn (Reclamacion $r) => [
                    'id' => $r->id, 'numero' => $r->numero(), 'nombre' => $r->nombre, 'vence' => $r->vence->format('Y-m-d'),
                    'dias' => $r->situacion() === 'VENCIDA' ? null : HojaDeReclamacion::diasQueQuedan($r->vence),
                ]),
            ],
            'solicitudes' => [
                'total' => (clone $solicitudes)->count(),
                'filas' => $solicitudes->orderBy('created_at')->orderBy('id')->limit(self::POR_GRUPO)->get()->map(fn (Solicitud $s) => [
                    'id' => $s->id, 'empresa' => $s->empresa, 'nombre' => $s->nombre, 'dias' => self::dias($s->created_at),
                ]),
            ],
            'invitaciones' => [
                'total' => (clone $invitaciones)->count(),
                'filas' => $invitaciones->orderBy('usuario.created_at')->orderBy('usuario.id')->limit(self::POR_GRUPO)->get(['usuario.id', 'usuario.nombre', 'usuario.created_at', 'tenant.id AS empresa_id', 'tenant.razon_social'])->map(fn (object $u) => [
                    'id' => $u->id, 'nombre' => $u->nombre, 'empresa_id' => $u->empresa_id, 'empresa' => $u->razon_social, 'dias' => self::dias(Carbon::parse($u->created_at)),
                ]),
            ],
            'sin_plan' => [
                'total' => (clone $sinPlan)->count(),
                'filas' => $sinPlan->orderBy('fecha_alta')->orderBy('id')->limit(self::POR_GRUPO)->get()->map(fn (Empresa $e) => ['id' => $e->id, 'empresa' => $e->razon_social, 'dias' => self::dias($e->fecha_alta)]),
            ],
            'pagina' => $this->pagina(),
        ];
    }

    /** @return list<array{clave: string, tipo?: string, nombre?: string, id?: string, faltan?: list<string>}> */
    private function pagina(): array
    {
        $avisos = [];
        $negocio = DatoNegocio::findOrFail(1);
        if ($negocio->correo_avisos === null) {
            $avisos[] = ['clave' => 'SIN_CORREO_DE_AVISOS'];
        }
        $faltan = array_keys(array_filter(['la dirección' => $negocio->direccion, 'el correo' => $negocio->correo, 'el WhatsApp' => $negocio->whatsapp], fn (?string $v) => $v === null));
        if ($faltan !== []) {
            $avisos[] = ['clave' => 'DATOS_POR_COMPLETAR', 'faltan' => $faltan];
        }
        $documentos = DocumentoLegal::whereIn('estado', ['BORRADOR', 'PUBLICADO'])->get(['id', 'tipo', 'estado', 'revisado'])->groupBy('tipo');
        foreach (DocumentosLegales::NOMBRES as $tipo => $nombre) {
            $publicado = $documentos->get($tipo)?->firstWhere('estado', 'PUBLICADO');
            $borrador = $documentos->get($tipo)?->firstWhere('estado', 'BORRADOR');
            if ($borrador !== null || $publicado === null) {
                $avisos[] = ['clave' => $publicado === null ? 'LEGAL_SIN_PUBLICAR' : 'LEGAL_CON_BORRADOR', 'tipo' => $tipo, 'nombre' => $nombre] + ($borrador === null ? [] : ['id' => $borrador->id]);
            }
        }

        return $avisos;
    }

    /** Días de calendario en Lima: lo que llegó anoche lleva un día. */
    private static function dias(CarbonInterface $fecha): int
    {
        return (int) $fecha->copy()->setTimezone('America/Lima')->startOfDay()->diffInDays(now('America/Lima')->startOfDay());
    }
}
