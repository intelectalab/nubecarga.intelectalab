<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Tarifario\Aplicacion\ArmadoDeCotizacion;
use App\Modulos\Tarifario\Infraestructura\Correos\CotizacionParaCliente;
use App\Modulos\Tarifario\Infraestructura\Modelos\Cotizacion;
use App\Modulos\Tarifario\Infraestructura\Modelos\EnvioDeCotizacion;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Manda la cotización con su PDF. La ficha muestra si salió, si espera o si falló. */
final class EnviarCotizacion implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(private readonly string $tenantId, private readonly string $envioId) {}

    public function handle(ContextoTenant $contexto, ArmadoDeCotizacion $armado): void
    {
        $contexto->durante($this->tenantId, function () use ($armado): void {
            $envio = EnvioDeCotizacion::findOrFail($this->envioId);
            if ($envio->estado !== 'EN_COLA') {
                return;
            }
            $c = Cotizacion::findOrFail($envio->cotizacion_id);
            $quien = Usuario::withTrashed()->with('tenant')->findOrFail($envio->enviado_por);
            // La respuesta del cliente va a quien cotizó; si ya no está, a quien la envió.
            $responde = Usuario::where('estado', 'ACTIVO')->find($c->emitida_por) ?? $quien;

            Mail::to($envio->para)->when($envio->copia, fn ($m, $copia) => $m->cc($copia))->send(new CotizacionParaCliente(
                $c->nombre(), $c->documento['empresa']['nombre'], $envio->mensaje, $responde->nombre, $responde->email,
                $armado->pdf($c, $quien), ArmadoDeCotizacion::archivo($c),
            ));
            $envio->forceFill(['estado' => 'ENVIADO', 'enviado_en' => now()])->save();
            if ($c->enviada_en === null) {
                $c->forceFill(['enviada_en' => now()])->save();
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        app(ContextoTenant::class)->durante($this->tenantId, fn () => EnvioDeCotizacion::where('estado', 'EN_COLA')->whereKey($this->envioId)->update(['estado' => 'FALLIDO']));
    }
}
