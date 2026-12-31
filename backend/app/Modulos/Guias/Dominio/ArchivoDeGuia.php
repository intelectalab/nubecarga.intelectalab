<?php

namespace App\Modulos\Guias\Dominio;

/** Lo que el emisor entrega de una guía aceptada: la que se imprime, la firmada y la constancia de SUNAT. */
enum ArchivoDeGuia: string
{
    case Pdf = 'pdf';
    case Xml = 'xml';
    case Cdr = 'cdr';

    public function columna(): string
    {
        return "ruta_{$this->value}";
    }

    public function mime(): string
    {
        return $this === self::Pdf ? 'application/pdf' : 'application/xml';
    }

    /** «T001-4812.xml». La constancia lleva R- delante, como la nombra SUNAT. */
    public function nombre(string $guia): string
    {
        return $this === self::Cdr ? "R-{$guia}.xml" : "{$guia}.{$this->value}";
    }
}
