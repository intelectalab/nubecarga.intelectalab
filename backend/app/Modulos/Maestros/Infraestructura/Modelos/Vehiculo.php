<?php

namespace App\Modulos\Maestros\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tracto o camión. */
class Vehiculo extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'vehiculo';

    /** Lo que se escribe en el formulario. El estado cambia aparte. */
    public const DATOS = ['placa', 'tipo', 'configuracion', 'carga_util_kg', 'marca', 'modelo', 'anio', 'propio'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'ACTIVO', 'propio' => true];

    protected $casts = ['carga_util_kg' => 'integer', 'anio' => 'integer', 'propio' => 'boolean'];
}
