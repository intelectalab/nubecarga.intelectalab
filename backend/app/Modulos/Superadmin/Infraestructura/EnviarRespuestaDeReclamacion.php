<?php

namespace App\Modulos\Superadmin\Infraestructura;

use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use App\Modulos\Sitio\Infraestructura\Correos\CorreoDeReclamacion;
use App\Modulos\Superadmin\Infraestructura\Modelos\Reclamacion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

final class EnviarRespuestaDeReclamacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 3600];

    public function __construct(private readonly string $id) {}

    public function handle(): void
    {
        // «Volver a enviar» puede dejar dos envíos en cola: solo sale uno.
        Cache::lock('reclamacion-respuesta:'.$this->id, 120)->get(function (): void {
            $r = Reclamacion::findOrFail($this->id);
            if ($r->respuesta_enviada_at !== null) {
                return;
            }
            $tipo = mb_strtolower(HojaDeReclamacion::TIPOS[$r->tipo]);
            Mail::to($r->email)->send(new CorreoDeReclamacion("Respuesta a su hoja de reclamación N.° {$r->numero()}", "Respondimos su {$tipo}", [$r->respuesta],
                ['Hoja de reclamación' => 'N.° '.$r->numero(), 'Código de identificación' => $r->codigo_libro, 'Registrada' => $r->created_at->setTimezone('America/Lima')->format('d/m/Y H:i'), 'Respondida' => $r->respondida_at->setTimezone('America/Lima')->format('d/m/Y H:i'), 'Su pedido' => $r->pedido],
                HojaDeReclamacion::NOTA));
            $r->update(['respuesta_enviada_at' => now()]);
        });
    }
}
