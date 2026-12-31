<?php

namespace App\Modulos\Guias\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Guias\Aplicacion\ArchivosDeGuia;
use App\Modulos\Guias\Aplicacion\EmisorNoResponde;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Guarda los archivos apenas se acepta la guía. Si no se logra, se vuelven a pedir al descargarlos. */
final class GuardarArchivosDeGuia implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800, 3600];

    public function __construct(private readonly string $tenantId, private readonly string $guiaId) {}

    public function handle(ContextoTenant $contexto, ArchivosDeGuia $archivos): void
    {
        try {
            $guia = $contexto->durante($this->tenantId, fn () => $archivos->guardar($this->guiaId));
            $falta = $guia->estado === EstadoDeGuia::Aceptada && in_array(null, [$guia->ruta_xml, $guia->ruta_cdr, $guia->ruta_pdf], true);
        } catch (EmisorNoResponde) {
            $falta = true;
        }
        if ($falta && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 3600);
        }
    }
}
