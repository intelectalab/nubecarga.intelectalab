<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UsuarioSucursal extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'usuario_sucursal';

    protected $fillable = ['usuario_id', 'sucursal_id'];
}
