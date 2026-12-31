<?php

namespace App\Modulos\Viajes\Dominio;

/** Por causa de quién ocurrió: de eso depende quién asume el costo (doc 31). */
enum Responsable: string
{
    case Cliente = 'CLIENTE';
    case Empresa = 'EMPRESA';
    case Conductor = 'CONDUCTOR';
    case Tercero = 'TERCERO';
    case FuerzaMayor = 'FUERZA_MAYOR';

    public function nombre(): string
    {
        return match ($this) {
            self::Cliente => 'El cliente',
            self::Empresa => 'La empresa',
            self::Conductor => 'El conductor',
            self::Tercero => 'Un tercero',
            self::FuerzaMayor => 'Fuerza mayor',
        };
    }
}
