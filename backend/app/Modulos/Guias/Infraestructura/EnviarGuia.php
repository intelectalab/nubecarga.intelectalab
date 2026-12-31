<?php

namespace App\Modulos\Guias\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Reintenta hasta que haya respuesta: una guía no se abandona porque el servicio esté caído. */
final class EnviarGuia implements ShouldQueue
{
    use Queueable;

    /** Segundos entre un intento y el siguiente; el último se repite. */
    public const ESPERAS = [30, 60, 120, 300, 600, 900];

    public int $tries = 0; // sin límite: que no contesten no es un error

    public int $maxExceptions = 5;

    public function __construct(private readonly string $tenantId, private readonly string $guiaId) {}

    public function handle(ContextoTenant $contexto, EmisionDeGuias $emision): void
    {
        if ($contexto->durante($this->tenantId, fn () => $emision->intentar($this->guiaId))) {
            $this->release(self::ESPERAS[min($this->attempts(), count(self::ESPERAS) - 1)]);
        }
    }
}
