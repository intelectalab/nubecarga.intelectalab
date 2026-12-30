<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;

/** Lo que le cuesta a la empresa recorrer un kilómetro con un tipo de unidad, todo incluido. Solo lo ve quien puede ver márgenes. */
class CostoKm extends Model
{
    use ConVigencia;

    public const CLAVE = ['unidad'];

    protected $table = 'costo_km';
}
