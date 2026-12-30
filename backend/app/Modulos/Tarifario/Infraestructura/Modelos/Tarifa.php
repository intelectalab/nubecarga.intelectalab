<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Modulos\Tarifario\Dominio\ModeloDeTarifa;
use Illuminate\Database\Eloquent\Model;

/** Con cliente es un convenio. Sin ruta es por kilómetro y sirve para cualquiera que no tenga precio propio. */
class Tarifa extends Model
{
    use ConVigencia;

    public const CLAVE = ['ruta_id', 'cliente_id', 'unidad', 'tipo_carga'];

    protected $table = 'tarifa';

    protected $fillable = ['modelo'];

    protected $casts = ['modelo' => ModeloDeTarifa::class];
}
