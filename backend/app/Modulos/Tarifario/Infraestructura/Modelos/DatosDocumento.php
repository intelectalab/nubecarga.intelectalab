<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Lo que la empresa quiere que salga impreso en sus cotizaciones. */
class DatosDocumento extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'datos_documento';

    public const TEXTOS = ['direccion', 'telefono', 'correo', 'condiciones'];

    protected $fillable = [...self::TEXTOS, 'logo_s3'];
}
