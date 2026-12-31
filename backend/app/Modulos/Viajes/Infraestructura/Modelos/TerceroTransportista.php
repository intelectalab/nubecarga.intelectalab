<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Transportista al que se le encargan viajes. Es de toda la empresa: no se separa por sucursal. */
class TerceroTransportista extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'tercero_transportista';

    /** Lo que se escribe. El estado cambia aparte. */
    public const DATOS = ['ruc', 'razon_social', 'contacto_nombre', 'contacto_telefono', 'contacto_email'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'ACTIVO'];
}
