<?php

namespace App\Modulos\Documentos\Infraestructura;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Documentos\Dominio\EstadoDeVencimiento;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class DocumentoAdjunto extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'documento_adjunto';

    protected $fillable = [
        'entidad', 'entidad_id', 'tipo', 'numero', 'categoria', 'fecha_emision', 'fecha_vencimiento',
        'nombre_archivo', 'ruta_s3', 'tipo_mime', 'tamano_bytes', 'huella_sha256', 'subido_por',
    ];

    protected $casts = [
        'tipo' => TipoDeDocumento::class, 'fecha_emision' => 'date:Y-m-d', 'fecha_vencimiento' => 'date:Y-m-d',
        'archivado_en' => 'datetime', 'tamano_bytes' => 'integer',
    ];

    /** «SOAT», «Licencia de conducir A-IIIb». */
    public function nombre(): string
    {
        return trim($this->tipo->nombre().' '.$this->categoria);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'subido_por')->withTrashed();
    }

    /** Días que faltan contando desde hoy en Lima; negativo si ya venció. */
    public function diasQueFaltan(): ?int
    {
        return $this->fecha_vencimiento === null ? null
            : (int) Carbon::parse(now('America/Lima')->toDateString())->diffInDays($this->fecha_vencimiento, false);
    }

    public function estadoDeVencimiento(): EstadoDeVencimiento
    {
        return EstadoDeVencimiento::segun($this->diasQueFaltan());
    }
}
