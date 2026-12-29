<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Excepción de una persona sobre los permisos de su rol. */
class UsuarioPermiso extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'usuario_permiso';

    protected $fillable = ['usuario_id', 'permiso', 'permitido'];

    protected $casts = ['permitido' => 'boolean'];
}
