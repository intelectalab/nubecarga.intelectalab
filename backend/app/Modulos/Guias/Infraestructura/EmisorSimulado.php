<?php

namespace App\Modulos\Guias\Infraestructura;

use App\Compartido\Pdf\DocumentoPdf;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorNoResponde;
use App\Modulos\Guias\Aplicacion\Respuesta;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Dominio\RespuestaDePrueba;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Contesta lo que se le pida, sin salir de NubeCarga. Su serie PRUE no existe en SUNAT: nadie la confunde con una de verdad. */
final class EmisorSimulado implements EmisorDeGuias
{
    public const SERIE = 'PRUE';

    /** El servicio «caído» vuelve en este intento: así se ve también la recuperación. */
    private const VUELVE_EN = 3;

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
        if ($guia->respuesta_de_prueba === RespuestaDePrueba::NoResponde && $guia->intentos < self::VUELVE_EN) {
            throw new EmisorNoResponde('Prueba: el servicio no contesta.');
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["guias-de-prueba:{$guia->tenant_id}"]);
        $numero = 1 + (int) Guia::where('prueba', true)->where('tipo', '<>', 'POR_EVENTO')->max('numero');

        return $guia->respuesta_de_prueba === RespuestaDePrueba::Rechaza
            ? new Respuesta(EstadoDeGuia::Rechazada, "prueba-{$guia->clave}", self::SERIE, $numero, 'PRUEBA', 'Rechazo de prueba: así se verá el motivo que envíe SUNAT.')
            : new Respuesta(EstadoDeGuia::Aceptada, "prueba-{$guia->clave}", self::SERIE, $numero, '0', 'Aceptada en la prueba.');
    }

    public function consultar(Guia $guia): Respuesta
    {
        return $this->emitir($guia);
    }

    /** No tienen la forma de los de SUNAT, a propósito: nadie los puede presentar como si lo fueran. */
    public function archivos(Guia $guia): array
    {
        $hora = fn (CarbonImmutable $m) => $m->setTimezone('America/Lima')->format('d/m/Y H:i');
        $xml = fn (string $raiz, array $datos) => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<{$raiz} validez=\"PRUEBA, sin validez\">".implode('', array_map(fn (string $k, string $v) => "\n  <{$k}>".htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8')."</{$k}>", array_keys($datos), $datos))."\n</{$raiz}>\n";
        $c = $guia->contenido;

        return [
            'pdf' => DocumentoPdf::desde(view('guias-pdf::prueba', ['numero' => $guia->nombre(), 'emitida' => $hora($guia->fecha_emision), 'inicio' => $hora($guia->fecha_inicio_traslado)] + $c)->render(), "Guía de prueba {$guia->nombre()}", 'PRUEBA, sin validez'),
            'xml' => $xml('GuiaDePrueba', ['Numero' => $guia->nombre()] + ($c['transportista'] === null ? ['Motivo' => "{$c['motivo']['codigo']} {$c['motivo']['nombre']}"] : ['Transportista' => $c['transportista']['ruc']]) + ['Remitente' => $c['remitente']['numero_documento'], 'Destinatario' => $c['destinatario']['numero_documento'], 'Carga' => $c['carga']['descripcion']]),
            'cdr' => $xml('ConstanciaDePrueba', ['Guia' => $guia->nombre(), 'Codigo' => (string) $guia->codigo_respuesta_sunat, 'Mensaje' => (string) $guia->mensaje_sunat]),
        ];
    }
}
