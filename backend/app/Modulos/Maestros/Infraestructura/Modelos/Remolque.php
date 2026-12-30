<?php

namespace App\Modulos\Maestros\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** La carreta: entidad aparte, con placa y carga útil propias (doc 05). */
class Remolque extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'remolque';

    /** Lo que se escribe en el formulario. El estado cambia aparte. */
    public const DATOS = ['placa', 'tipo', 'configuracion', 'carroceria', 'carga_util_kg', 'marca', 'modelo', 'anio', 'propio'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'ACTIVO', 'tipo' => 'CARRETA', 'propio' => true];

    protected $casts = ['carga_util_kg' => 'integer', 'anio' => 'integer', 'propio' => 'boolean'];
}
