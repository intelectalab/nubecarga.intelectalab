<?php

namespace App\Modulos\Guias\Dominio;

/** Qué le falta a una guía del transportista antes de enviarla (docs 12 y 21). La lista final de campos se confirma con el manual oficial de SUNAT. */
final class RequisitosDeLaGuia
{
    /**
     * @param  array<string, mixed>  $c  el contenido que se enviaría
     * @param  string  $hoy  día del Perú, AAAA-MM-DD
     * @return list<string>
     */
    public static function faltan(array $c, string $diaDeSalida, string $hoy): array
    {
        return array_values(array_filter([
            $c['destinatario'] === null ? 'Falta indicar quién recibe la carga.' : null,
            $c['carga']['descripcion'] === null ? 'Falta escribir qué se lleva.' : null,
            $c['partida']['direccion'] === null ? 'Falta la dirección donde se recoge.' : null,
            $c['llegada']['direccion'] === null ? 'Falta la dirección donde se entrega.' : null,
            $c['conductor']['licencia'] === null ? "Falta registrar la licencia de {$c['conductor']['nombre']}." : null,
            $diaDeSalida < $hoy ? 'La salida programada fue el '.implode('/', array_reverse(explode('-', $diaDeSalida))).'. Cambie la fecha: la guía se emite antes de iniciar el traslado.' : null,
        ]));
    }

    /** @return list<string> se puede emitir igual */
    public static function avisos(array $c): array
    {
        return $c['carga']['bultos'] === null ? ['No se indicó cuántos bultos son.'] : [];
    }
}
