<?php

namespace App\Modulos\Acceso\Dominio;

enum RolBase: string
{
    case Administrador = 'ADMINISTRADOR';
    case Operaciones = 'OPERACIONES';
    case Contabilidad = 'CONTABILIDAD';
    case Taller = 'TALLER';
    case Conductor = 'CONDUCTOR';
    case Cliente = 'CLIENTE';

    /** El conductor entra por la app y el cliente por el portal, no por el panel. */
    public function usaPanel(): bool
    {
        return ! in_array($this, [self::Conductor, self::Cliente], true);
    }
}
