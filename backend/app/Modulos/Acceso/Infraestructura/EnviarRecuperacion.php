<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Aplicacion\Enlaces;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Busca el correo fuera de la petición: la respuesta tarda igual exista o no la cuenta. */
final class EnviarRecuperacion implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private readonly string $correo) {}

    public function handle(BuscadorDeTenant $buscador, ContextoTenant $contexto, Enlaces $enlaces): void
    {
        $tenant = $buscador->porCorreo($this->correo);
        if ($tenant === null) {
            return;
        }

        $contexto->fijar($tenant);
        try {
            $usuario = Usuario::with('tenant')->where('email', $this->correo)->first();
            if ($usuario?->puedeIngresar()) {
                $enlaces->enviar($usuario, 'RECUPERACION');
            }
        } finally {
            $contexto->limpiar();
        }
    }
}
