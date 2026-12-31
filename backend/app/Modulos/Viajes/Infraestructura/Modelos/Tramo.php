<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** La ida cargada es el tramo 1; el regreso vacío, el 2. */
class Tramo extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'viaje_tramo';

    protected $fillable = ['viaje_id', 'orden', 'origen_ubigeo', 'destino_ubigeo', 'estado_carga', 'odometro_inicial', 'odometro_final'];

    protected $casts = ['orden' => 'integer', 'odometro_inicial' => 'integer', 'odometro_final' => 'integer', 'incluir_en_indicadores' => 'boolean', 'fecha_evaluacion' => 'datetime'];
}
