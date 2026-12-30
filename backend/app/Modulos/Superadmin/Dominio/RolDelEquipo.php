<?php

namespace App\Modulos\Superadmin\Dominio;

enum RolDelEquipo: string
{
    case Administrador = 'ADMINISTRADOR';
    case Colaborador = 'COLABORADOR';

    public function nombre(): string
    {
        return ucfirst(strtolower($this->value));
    }
}
