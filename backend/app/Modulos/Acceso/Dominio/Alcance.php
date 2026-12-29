<?php

namespace App\Modulos\Acceso\Dominio;

enum Alcance: string
{
    case Si = 'SI';
    case No = 'NO';
    /** Cada empresa decide. */
    case Configurable = 'CONFIGURABLE';
    /** Solo sobre lo que le pertenece. */
    case Propio = 'PROPIO';
    /** Lo registra, pero otra persona lo valida. */
    case PorValidar = 'POR_VALIDAR';
}
