<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Código de un solo uso para entrar sin el celular. */
class CodigoRespaldo extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'codigo_respaldo';

    protected $fillable = ['segundo_factor_id', 'codigo_hash'];

    protected $hidden = ['codigo_hash'];
}
