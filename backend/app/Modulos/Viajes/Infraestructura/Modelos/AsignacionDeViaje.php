<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Qué unidad, carreta y conductor ocupa un viaje, y entre qué fechas. La base impide que se crucen. */
class AsignacionDeViaje extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'viaje_asignacion';

    protected $fillable = ['viaje_id', 'vehiculo_id', 'remolque_id', 'conductor_id', 'desde', 'hasta'];

    protected $casts = ['desde' => 'immutable_datetime', 'hasta' => 'immutable_datetime', 'activa' => 'boolean'];
}
