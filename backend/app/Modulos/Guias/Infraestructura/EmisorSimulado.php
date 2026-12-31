<?php

namespace App\Modulos\Guias\Infraestructura;

use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorNoResponde;
use App\Modulos\Guias\Aplicacion\Respuesta;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\RespuestaDePrueba;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use Illuminate\Support\Facades\DB;

/** Contesta lo que se le pida, sin salir de NubeCarga. Su serie PRUE no existe en SUNAT: nadie la confunde con una de verdad. */
final class EmisorSimulado implements EmisorDeGuias
{
    public const SERIE = 'PRUE';

    public function disponible(): bool
    {
        return true;
    }

    public function esDePrueba(): bool
    {
        return true;
    }

    /** Corre dentro de la transacción que guarda la respuesta: así dos guías no toman el mismo número. */
    public function emitir(Guia $guia): Respuesta
    {
        if ($guia->respuesta_de_prueba === RespuestaDePrueba::NoResponde) {
            throw new EmisorNoResponde('Prueba: el servicio no contesta.');
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["guias-de-prueba:{$guia->tenant_id}"]);
        $numero = 1 + (int) Guia::where('prueba', true)->max('numero');

        return $guia->respuesta_de_prueba === RespuestaDePrueba::Rechaza
            ? new Respuesta(EstadoDeGuia::Rechazada, "prueba-{$guia->clave}", self::SERIE, $numero, 'PRUEBA', 'Rechazo de prueba: así se verá el motivo que envíe SUNAT.')
            : new Respuesta(EstadoDeGuia::Aceptada, "prueba-{$guia->clave}", self::SERIE, $numero, '0', 'Aceptada en la prueba.');
    }

    public function consultar(Guia $guia): Respuesta
    {
        return $this->emitir($guia);
    }
}
