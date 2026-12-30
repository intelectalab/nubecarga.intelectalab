<?php

namespace App\Modulos\Sitio\Dominio;

/** Tema de un artículo del blog. */
enum Categoria: string
{
    case Normativa = 'NORMATIVA';
    case Tributario = 'TRIBUTARIO';
    case Operacion = 'OPERACION';
    case Costos = 'COSTOS';

    public function nombre(): string
    {
        return match ($this) {
            self::Normativa => 'Normativa',
            self::Tributario => 'Tributario',
            self::Operacion => 'Operación',
            self::Costos => 'Costos',
        };
    }
}
