<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Aplicacion\Enlaces;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class EnviarInvitacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private readonly string $tenantId, private readonly string $usuarioId) {}

    public function handle(ContextoTenant $contexto, Enlaces $enlaces): void
    {
        $contexto->durante($this->tenantId, function () use ($enlaces): void {
            $usuario = Usuario::with('tenant')->find($this->usuarioId);
            // Pudo suspenderse o aceptarse mientras esperaba en la cola.
            if ($usuario?->estado === 'INVITADO') {
                $enlaces->enviar($usuario, 'INVITACION');
            }
        });
    }
}
