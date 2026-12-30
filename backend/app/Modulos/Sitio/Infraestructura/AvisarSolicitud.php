<?php

namespace App\Modulos\Sitio\Infraestructura;

use App\Modulos\Sitio\Aplicacion\ContenidoPublico;
use App\Modulos\Sitio\Infraestructura\Correos\CorreoDeSolicitud;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Avisa al equipo comercial. Una solicitud sin responder el mismo día se enfría (doc 25). */
final class AvisarSolicitud implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    /** @param array<string, string|null> $solicitud */
    public function __construct(private readonly array $solicitud) {}

    public function handle(): void
    {
        $destino = ContenidoPublico::correoDeAvisos();
        if (! $destino) {
            Log::warning('Llegó una solicitud de demostración y no hay correo configurado para avisar: complételo en el superadmin, en «Datos del negocio».');

            return;
        }
        Mail::to($destino)->send(new CorreoDeSolicitud($this->solicitud));
    }
}
