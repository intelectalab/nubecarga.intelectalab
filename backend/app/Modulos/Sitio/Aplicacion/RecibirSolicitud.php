<?php

namespace App\Modulos\Sitio\Aplicacion;

use App\Modulos\Sitio\Infraestructura\AvisarSolicitud;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class RecibirSolicitud
{
    /** Lo que la persona acepta al marcar la casilla. Si cambia, las solicitudes anteriores conservan el texto que aceptaron. */
    public const CONSENTIMIENTO = 'Acepto que NubeCarga use estos datos para contactarme sobre mi solicitud, conforme a la Ley N.º 29733.';

    /** @param array<string, string|null> $datos */
    public function ejecutar(array $datos, ?string $ip): void
    {
        $datos['id'] = Str::ulid()->toRfc4122();
        DB::table('solicitud_demo')->insert($datos + [
            'consentimiento_texto' => self::CONSENTIMIENTO,
            'consentimiento_at' => now(),
            'ip' => $ip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // La solicitud ya está guardada: si la cola falla, la persona no tiene que enviarla otra vez.
        try {
            AvisarSolicitud::dispatch($datos);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
