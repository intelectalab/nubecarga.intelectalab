<?php

namespace App\Modulos\Guias\Dominio;

/** Qué le falta a una guía antes de enviarla (docs 12 y 21). La lista final de campos se confirma con el manual oficial de SUNAT. */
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
            ...($c['transportista'] === null ? self::faltaDelRemitente($c) : [self::faltaSustento($c['documentos'], $c['remitente_sin_guia'])]),
            $diaDeSalida !== null && $diaDeSalida < $hoy ? 'La salida programada fue el '.implode('/', array_reverse(explode('-', $diaDeSalida))).'. Cambie la fecha: la guía se emite antes de iniciar el traslado.' : null,
        ]));
    }

    /** @return list<string> se puede emitir igual */
    public static function avisos(array $c): array
    {
        $v = $c['vehiculo'];
        $sinHabilitacion = $c['transportista'] === null ? [] : array_filter([$v['habilitacion'] === null ? $v['placa'] : null, $v['carreta'] !== null && $v['habilitacion_carreta'] === null ? $v['carreta'] : null]);

        return array_values(array_filter([
            $c['carga']['bultos'] === null ? 'No se indicó cuántos bultos son.' : null,
            // El registro y las habilitaciones del MTC son del transporte para terceros.
            $c['transportista'] !== null && $c['transportista']['registro_mtc'] === null ? 'Falta el registro del MTC de la empresa. SUNAT lo pide si algún vehículo carga más de 2 toneladas.' : null,
            $sinHabilitacion !== [] ? 'Falta el número de la habilitación del MTC de '.implode(' y ', $sinHabilitacion).'. Se registra en los documentos de cada unidad.' : null,
            in_array(MotivoDeTraslado::tryFrom($c['motivo']['codigo'] ?? ''), [MotivoDeTraslado::Venta, MotivoDeTraslado::Compra], true) && ! array_any($c['documentos'], fn (array $d) => DocumentoRelacionado::from($d['tipo'])->sustentaLaCarga())
                ? 'No se anotó el comprobante de la '.mb_strtolower($c['motivo']['nombre']).'. Si ya lo tiene, anótelo en los documentos de la carga.' : null,
        ]));
    }

    /**
     * Lo que pide cada motivo (R.S. 123-2022, anexo 12).
     *
     * @return list<?string>
     */
    private static function faltaDelRemitente(array $c): array
    {
        $codigo = fn (array $lugar, string $cual) => match (true) {
            $lugar['local'] === null => "Falta elegir el local {$cual}.",
            $lugar['codigo'] === null => "Falta el código de SUNAT del local {$lugar['local']}. Se registra en «Sucursales».",
            default => null,
        };

        return match (MotivoDeTraslado::tryFrom($c['motivo']['codigo'] ?? '')) {
            null => ['Falta indicar por qué se traslada la carga.'],
            MotivoDeTraslado::Venta => [],
            MotivoDeTraslado::Compra => [$c['proveedor'] === null ? 'Falta indicar a quién se le compró.' : null],
            MotivoDeTraslado::Otros => [$c['motivo']['detalle'] === null ? 'Falta escribir cuál es el motivo del traslado.' : null],
            MotivoDeTraslado::EntreLocales => [
                $codigo($c['partida'], 'del que sale'), $codigo($c['llegada'], 'al que llega'),
                $c['partida']['codigo'] !== null && $c['partida']['codigo'] === $c['llegada']['codigo'] ? "Los dos locales tienen el mismo código de SUNAT, {$c['partida']['codigo']}. Corrija el que está mal en «Sucursales»." : null,
            ],
        };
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
