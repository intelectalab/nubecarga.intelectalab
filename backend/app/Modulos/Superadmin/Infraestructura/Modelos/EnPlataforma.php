<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;

/** Usa el acceso propio del superadmin a la base: PostgreSQL no le deja ver viajes, tarifas ni clientes de una empresa. */
trait EnPlataforma
{
    use ConUlid;

    public function getConnectionName(): string
    {
        return 'pgsql_plataforma';
    }
}
