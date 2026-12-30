<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;

/** Una fila de la lista de recargos o de costos: aquello que lleva precio, lo tenga o no. No es una tabla. */
class Concepto extends Model
{
    protected $table = 'concepto';
}
