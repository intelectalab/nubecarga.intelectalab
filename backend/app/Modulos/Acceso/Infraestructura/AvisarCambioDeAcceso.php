<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoDeCambio;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Avisa a los demás administradores de un cambio de permisos (doc 17). */
final class AvisarCambioDeAcceso implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // Un solo intento: repetirlo mandaría el aviso dos veces a quien ya lo recibió.
    public int $tries = 1;

    public function __construct(
        private readonly string $tenantId,
        private readonly string $actorId,
        private readonly string $que,
        /** La persona afectada también se entera, aunque no sea administradora. */
        private readonly ?string $afectadoId = null,
    ) {}

    public function handle(ContextoTenant $contexto): void
    {
        $contexto->durante($this->tenantId, function (): void {
            $actor = Usuario::with('tenant')->findOrFail($this->actorId);
            $personas = Usuario::where('estado', 'ACTIVO')->whereKeyNot($actor->id)
                ->where(fn ($c) => $c->whereRelation('rol', 'codigo', 'ADMINISTRADOR')->orWhere('id', $this->afectadoId))->get();
            foreach ($personas as $persona) {
                Mail::to($persona->email)->send(new CorreoDeCambio($persona->nombre, $actor->tenant->nombre(), "{$actor->nombre} {$this->que}.", $persona->id === $this->afectadoId));
            }
        });
    }
}
