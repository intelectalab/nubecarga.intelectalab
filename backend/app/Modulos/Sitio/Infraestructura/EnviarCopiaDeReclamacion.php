<?php

namespace App\Modulos\Sitio\Infraestructura;

use App\Modulos\Sitio\Aplicacion\ContenidoPublico;
use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use App\Modulos\Sitio\Infraestructura\Correos\CorreoDeReclamacion;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** La copia que la norma manda enviar a la persona, y el aviso al equipo. */
final class EnviarCopiaDeReclamacion implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 3600];

    /** @param array<string, mixed> $hoja */
    public function __construct(private readonly array $hoja, private readonly bool $alEquipo) {}

    public function handle(): void
    {
        $h = (object) $this->hoja;
        $numero = HojaDeReclamacion::numero($h->correlativo, CarbonImmutable::parse($h->created_at));
        $tipo = mb_strtolower(HojaDeReclamacion::TIPOS[$h->tipo]);
        $vence = CarbonImmutable::parse($h->vence)->format('d/m/Y');
        $filas = HojaDeReclamacion::filas($h, $h->created_at);

        if (! $this->alEquipo) {
            $n = ContenidoPublico::negocio();
            Mail::to($h->email)->send(new CorreoDeReclamacion("Copia de su hoja de reclamación N.° {$numero}", "Registramos su {$tipo}",
                ["Le responderemos a este correo a más tardar el {$vence}. Esta es la copia de su hoja."],
                ['Proveedor' => implode(', ', array_filter([$n->razon_social, "RUC {$n->ruc}", $n->direccion]))] + $filas, HojaDeReclamacion::NOTA));

            return;
        }
        $destino = ContenidoPublico::correoDeAvisos();
        if (! $destino) {
            Log::warning('Llegó una hoja de reclamación y no hay correo configurado para avisar: complételo en el superadmin, en «Datos del negocio».');

            return;
        }
        Mail::to($destino)->send(new CorreoDeReclamacion("Libro de reclamaciones: hoja N.° {$numero}", $h->tipo === 'QUEJA' ? 'Llegó una queja' : 'Llegó un reclamo',
            ["Hay que responder a más tardar el {$vence}. El plazo lo fija la ley."], $filas, 'Responda desde el superadmin, para que la respuesta quede registrada.',
            ['Abrir la hoja', config('acceso.url_web').'/superadmin/reclamaciones/'.$h->id]));
    }
}
