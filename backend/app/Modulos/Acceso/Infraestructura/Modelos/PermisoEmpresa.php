<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Lo que la empresa decidió sobre un permiso configurable. */
class PermisoEmpresa extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'permiso_empresa';

    protected $fillable = ['rol_codigo', 'permiso', 'permitido'];

    protected $casts = ['permitido' => 'boolean'];
}
