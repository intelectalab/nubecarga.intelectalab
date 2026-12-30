<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Tarifario\Infraestructura\Correos\CambioDeTarifas;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Avisa a los demás administradores (doc 17). Junta en un solo correo lo que una persona cambia seguido, sin decir precios. */
final class AvisarCambioDeTarifas implements ShouldBeEncrypted, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const MINUTOS = 10;

    // Un solo intento: repetirlo mandaría el aviso dos veces a quien ya lo recibió.
    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(private readonly string $tenantId, private readonly string $actorId, private readonly string $desde) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->actorId}";
    }

    public function handle(ContextoTenant $contexto): void
    {
        $contexto->durante($this->tenantId, function (): void {
            $actor = Usuario::with('tenant')->findOrFail($this->actorId);
            // Cambiar un precio cierra uno y crea otro, pero es un solo cambio: se cuenta para qué es el precio.
            $cuantos = DB::table('log_auditoria')->whereIn('entidad', array_keys(CambioDeTarifas::NOMBRES))->where('usuario_id', $actor->id)->where('fecha_hora', '>=', $this->desde)
                ->whereRaw("accion ~ '^(CREO|CERRO|ANULO)_'")->groupBy('entidad')
                ->selectRaw("entidad, count(DISTINCT concat_ws('|', coalesce(valores_despues, valores_antes) ->> 'nombre', coalesce(valores_despues, valores_antes) ->> 'convenio', coalesce(valores_despues, valores_antes) ->> 'tipo_carga')) AS n")
                ->pluck('n', 'entidad')->all();
            foreach (Usuario::where('estado', 'ACTIVO')->whereKeyNot($actor->id)->whereRelation('rol', 'codigo', 'ADMINISTRADOR')->get() as $persona) {
                Mail::to($persona->email)->send(new CambioDeTarifas($persona->nombre, $actor->tenant->nombre(), $actor->nombre, $cuantos));
            }
        });
    }
}
