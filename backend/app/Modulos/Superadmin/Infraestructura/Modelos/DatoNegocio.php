<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;

/** Una sola fila: quién es NubeCarga ante el público. */
class DatoNegocio extends Model
{
    public const CREATED_AT = null;

    protected $connection = 'pgsql_plataforma';

    protected $table = 'dato_negocio';

    public $incrementing = false;

    protected $guarded = [];
}
