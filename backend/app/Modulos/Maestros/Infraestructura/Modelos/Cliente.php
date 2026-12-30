<?php

namespace App\Modulos\Maestros\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cliente extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'cliente';

    /** Lo que se escribe en el formulario. El estado cambia aparte. */
    public const DATOS = [
        'tipo_documento', 'numero_documento', 'razon_social', 'direccion', 'ubigeo',
        'contacto_nombre', 'contacto_telefono', 'contacto_email', 'condicion_pago_dias',
    ];

    protected $fillable = self::DATOS;

    protected $attributes = ['estado' => 'ACTIVO'];

    protected $casts = ['condicion_pago_dias' => 'integer'];

    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Ubigeo::class, 'ubigeo', 'codigo');
    }
}
