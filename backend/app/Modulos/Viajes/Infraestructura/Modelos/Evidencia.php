<?php

namespace App\Modulos\Viajes\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Archivo privado que sustenta una incidencia. */
class Evidencia extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    public const TIPOS = ['FOTO' => 'Foto', 'ACTA' => 'Acta', 'DENUNCIA' => 'Denuncia policial', 'PARTE' => 'Parte'];

    protected $table = 'incidencia_evidencia';

    protected $fillable = ['incidencia_id', 'tipo', 'nombre_archivo', 'ruta_s3', 'tipo_mime', 'tamano_bytes', 'huella_sha256', 'subida_por'];

    protected $casts = ['tamano_bytes' => 'integer'];
}
