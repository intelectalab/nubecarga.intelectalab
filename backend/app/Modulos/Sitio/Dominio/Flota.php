<?php

namespace App\Modulos\Sitio\Dominio;

enum Flota: string
{
    case De1a4 = '1_4';
    case De5a10 = '5_10';
    case De11a25 = '11_25';
    case De26a50 = '26_50';
    case MasDe50 = 'MAS_50';

    public function nombre(): string
    {
        return $this === self::MasDe50 ? 'Más de 50' : str_replace('_', ' a ', $this->value);
    }
}
