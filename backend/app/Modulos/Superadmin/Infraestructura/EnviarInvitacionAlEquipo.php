<?php

namespace App\Modulos\Superadmin\Infraestructura;

use App\Modulos\Superadmin\Aplicacion\Cuentas;
use App\Modulos\Superadmin\Infraestructura\Correos\InvitacionAlEquipo;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Crea el enlace recién al enviarlo: así nunca queda escrito en la cola. */
final class EnviarInvitacionAlEquipo implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private readonly string $id) {}

    public function handle(Cuentas $cuentas): void
    {
        $envio = DB::connection('pgsql_plataforma')->transaction(function () use ($cuentas): ?array {
            $cuenta = Superadmin::lockForUpdate()->find($this->id);

            // Pudieron retirarla o activarla mientras esperaba en la cola.
            return $cuenta?->estado === 'INVITADO' ? [$cuenta->email, $cuenta->nombre, $cuentas->enlaceNuevo($cuenta, config('superadmin.invitacion_horas') * 60)] : null;
        });
        if ($envio !== null) {
            [$correo, $nombre, $enlace] = $envio;
            Mail::to($correo)->send(new InvitacionAlEquipo($nombre, $enlace));
        }
    }
}
