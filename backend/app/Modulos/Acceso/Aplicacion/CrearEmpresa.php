<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\EnviarInvitacion;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use App\Modulos\Acceso\Infraestructura\Modelos\Tenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Support\Facades\DB;

/** Da de alta una empresa con su administrador y le envía la invitación. Lo usan el superadmin y el comando interno. */
final class CrearEmpresa
{
    public function __construct(
        private readonly ContextoTenant $contexto,
        private readonly Auditoria $auditoria,
    ) {}

    public function ejecutar(string $ruc, string $razonSocial, string $nombre, string $correo): Usuario
    {
        $usuario = DB::transaction(function () use ($ruc, $razonSocial, $nombre, $correo): Usuario {
            $empresa = new Tenant(['ruc' => $ruc, 'razon_social' => $razonSocial, 'fecha_alta' => now()]);
            $empresa->id = $empresa->newUniqueId();
            $this->contexto->fijar($empresa->id);
            $empresa->save();

            $usuario = new Usuario(['nombre' => $nombre, 'email' => Usuario::normalizarCorreo($correo)]);
            $usuario->forceFill([
                'rol_id' => Rol::where('codigo', 'ADMINISTRADOR')->valueOrFail('id'),
                'estado' => 'INVITADO',
                'todas_las_sucursales' => true,
            ])->save();
            $this->auditoria->registrar('CREO', 'tenant', $empresa->id, null, null, ['ruc' => $ruc, 'razon_social' => $razonSocial]);
            $this->auditoria->registrar('INVITO', 'usuario', $usuario->id, null, null, ['rol' => 'ADMINISTRADOR']);

            return $usuario;
        });
        // En cola: si el correo falla se reintenta, y la empresa ya quedó creada.
        EnviarInvitacion::dispatch($usuario->tenant_id, $usuario->id);

        return $usuario;
    }
}
