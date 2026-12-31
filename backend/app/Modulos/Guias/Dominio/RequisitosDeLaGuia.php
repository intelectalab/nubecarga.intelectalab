<?php

namespace App\Modulos\Guias\Dominio;

/** Qué le falta a una guía del transportista antes de enviarla (docs 12 y 21). La lista final de campos se confirma con el manual oficial de SUNAT. */
final class RequisitosDeLaGuia
{
    /**
     * @param  array<string, mixed>  $c  el contenido que se enviaría
     * @param  ?string  $diaDeSalida  null si la carga ya va en camino y se emite otra guía para seguir
     * @param  string  $hoy  día del Perú, AAAA-MM-DD
     * @return list<string>
     */
    public static function faltan(array $c, ?string $diaDeSalida, string $hoy): array
    {
        return array_values(array_filter([
            $c['destinatario'] === null ? 'Falta indicar quién recibe la carga.' : null,
            $c['carga']['descripcion'] === null ? 'Falta escribir qué se lleva.' : null,
            $c['partida']['direccion'] === null ? 'Falta la dirección donde se recoge.' : null,
            $c['llegada']['direccion'] === null ? 'Falta la dirección donde se entrega.' : null,
            $c['conductor']['licencia'] === null ? "Falta registrar la licencia de {$c['conductor']['nombre']}." : null,
            self::faltaSustento($c['documentos'], $c['remitente_sin_guia']),
            $diaDeSalida !== null && $diaDeSalida < $hoy ? 'La salida programada fue el '.implode('/', array_reverse(explode('-', $diaDeSalida))).'. Cambie la fecha: la guía se emite antes de iniciar el traslado.' : null,
        ]));
    }

    /** @return list<string> se puede emitir igual */
    public static function avisos(array $c): array
    {
        $v = $c['vehiculo'];
        $sinHabilitacion = array_filter([$v['habilitacion'] === null ? $v['placa'] : null, $v['carreta'] !== null && $v['habilitacion_carreta'] === null ? $v['carreta'] : null]);

        return array_values(array_filter([
            $c['carga']['bultos'] === null ? 'No se indicó cuántos bultos son.' : null,
            $c['transportista']['registro_mtc'] === null ? 'Falta el registro del MTC de la empresa. SUNAT lo pide si algún vehículo carga más de 2 toneladas.' : null,
            $sinHabilitacion !== [] ? 'Falta el número de la habilitación del MTC de '.implode(' y ', $sinHabilitacion).'. Se registra en los documentos de cada unidad.' : null,
        ]));
    }

    /** La guía del transportista exige la del remitente; si no está obligado a emitirla, el comprobante que sustenta la carga. */
    private static function faltaSustento(array $documentos, bool $remitenteSinGuia): ?string
    {
        $tipos = array_map(fn (array $d) => DocumentoRelacionado::from($d['tipo']), $documentos);
        if (in_array(DocumentoRelacionado::GuiaRemitente, $tipos, true)) {
            return null;
        }
        if (! $remitenteSinGuia) {
            return 'Falta la guía del remitente. Anote su número o, si no está obligado a emitirla, el comprobante que sustenta la carga.';
        }

        return array_any($tipos, fn (DocumentoRelacionado $t) => $t->sustentaLaCarga()) ? null : 'El remitente no emite guía: falta el comprobante que sustenta la carga, por ejemplo la factura.';
    }
}
