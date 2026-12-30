<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Una empresa cliente vista desde el superadmin: sus datos de alta y su estado, no su operación. */
class Empresa extends Model
{
    use EnPlataforma, SoftDeletes;

    protected $table = 'tenant';

    protected $guarded = [];

    protected $casts = ['fecha_alta' => 'datetime'];
}
