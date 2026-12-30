<?php

namespace App\Modulos\Tarifario\Dominio;

/** Por qué el cliente no aceptó. Lista cerrada, para poder contar los motivos. */
enum MotivoDeRechazo: string
{
    case Precio = 'PRECIO';
    case Plazo = 'PLAZO';
    case EligioAOtro = 'ELIGIO_A_OTRO';
    case YaNoViaja = 'YA_NO_VIAJA';
    case Otro = 'OTRO';

    public function nombre(): string
    {
        return match ($this) {
            self::Precio => 'Precio',
            self::Plazo => 'Plazo',
            self::EligioAOtro => 'Eligió a otro',
            self::YaNoViaja => 'Ya no viaja',
            self::Otro => 'Otro motivo',
        };
    }
}
