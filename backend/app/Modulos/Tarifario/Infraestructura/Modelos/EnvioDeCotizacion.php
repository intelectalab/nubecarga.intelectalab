<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EnvioDeCotizacion extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'cotizacion_envio';

    protected $fillable = ['cotizacion_id', 'para', 'copia', 'mensaje', 'enviado_por'];

    protected $attributes = ['estado' => 'EN_COLA'];

    protected $casts = ['enviado_en' => 'datetime'];

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'enviado_por')->withTrashed();
    }
}
