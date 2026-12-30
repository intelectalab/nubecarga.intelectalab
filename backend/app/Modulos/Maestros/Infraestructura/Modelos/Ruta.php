<?php

namespace App\Modulos\Maestros\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ruta extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'ruta';

    /** Lo que se escribe en el formulario. El estado cambia aparte. */
    public const DATOS = ['nombre', 'origen_ubigeo', 'destino_ubigeo', 'km_reales', 'tramo_anexo_ii_id'];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'ACTIVO'];

    protected $casts = ['km_reales' => 'integer'];

    public function origen(): BelongsTo
    {
        return $this->belongsTo(Ubigeo::class, 'origen_ubigeo', 'codigo');
    }

    public function destino(): BelongsTo
    {
        return $this->belongsTo(Ubigeo::class, 'destino_ubigeo', 'codigo');
    }
}
