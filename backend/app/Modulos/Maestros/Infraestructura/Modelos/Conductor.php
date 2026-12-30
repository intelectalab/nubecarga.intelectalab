<?php

namespace App\Modulos\Maestros\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Conductor extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'conductor';

    /** Lo que se escribe en el formulario. El estado cambia aparte. */
    public const DATOS = ['nombres', 'apellidos', 'tipo_documento', 'numero_documento', 'telefono'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'ACTIVO'];

    public function nombreCompleto(): string
    {
        return "{$this->nombres} {$this->apellidos}";
    }
}
