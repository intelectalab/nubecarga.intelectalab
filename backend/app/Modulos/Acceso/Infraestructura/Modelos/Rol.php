<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use Illuminate\Database\Eloquent\Model;

/** Perfil base, igual para todas las empresas. */
class Rol extends Model
{
    use ConUlid;

    protected $table = 'rol';

    public $timestamps = false;
}
