<?php

namespace App\Modulos\Maestros\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;

/** Distrito del Perú según el INEI. Es igual para todas las empresas y la app solo lo lee. */
class Ubigeo extends Model
{
    protected $table = 'ubigeo';

    protected $primaryKey = 'codigo';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /** «Ate, Lima, Lima». */
    public function completo(): string
    {
        return "{$this->distrito}, {$this->provincia}, {$this->departamento}";
    }
}
