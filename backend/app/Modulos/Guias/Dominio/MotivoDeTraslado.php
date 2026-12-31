<?php

namespace App\Modulos\Guias\Dominio;

/** Por qué la empresa traslada sus propios bienes. Los códigos son los del catálogo 20 de SUNAT (R.S. 123-2022, anexo 8). Importación y exportación piden aduanas y van después. */
enum MotivoDeTraslado: string
{
    case Venta = '01';
    case Compra = '02';
    case EntreLocales = '04';
    case Otros = '13';

    public function nombre(): string
    {
        return match ($this) {
            self::Venta => 'Venta',
            self::Compra => 'Compra',
            self::EntreLocales => 'Traslado entre locales de la empresa',
            self::Otros => 'Otros',
        };
    }

    /** Quién recibe lo decide el motivo: en una compra y entre locales, SUNAT exige que sea la misma empresa. Null: cualquiera. */
    public function destinatario(): ?string
    {
        return match ($this) {
            self::Venta => 'OTRO',
            self::Compra, self::EntreLocales => 'EMPRESA',
            self::Otros => null,
        };
    }
}
