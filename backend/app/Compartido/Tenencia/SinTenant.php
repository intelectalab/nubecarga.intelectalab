<?php

namespace App\Compartido\Tenencia;

use LogicException;

/** Se quiso leer o guardar datos de una empresa sin saber cuál. Es un error de programación, no del usuario. */
final class SinTenant extends LogicException
{
    public function __construct()
    {
        parent::__construct('No hay una empresa fijada para consultar o guardar estos datos.');
    }
}
