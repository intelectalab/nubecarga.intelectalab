<?php

namespace App\Modulos\Sitio\Dominio;

/** Avance de una solicitud de demostración, en el orden del tablero (doc 25). */
enum Etapa: string
{
    case Nuevo = 'NUEVO';
    case Contactado = 'CONTACTADO';
    case Demostracion = 'DEMOSTRACION';
    case Propuesta = 'PROPUESTA';
    case Cerrado = 'CERRADO';

    public function nombre(): string
    {
        return $this === self::Demostracion ? 'Demostración' : ucfirst(strtolower($this->value));
    }
}
