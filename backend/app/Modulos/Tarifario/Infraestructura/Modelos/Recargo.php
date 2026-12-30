<?php

namespace App\Modulos\Tarifario\Infraestructura\Modelos;

use App\Modulos\Tarifario\Dominio\FormaDeRecargo;
use Illuminate\Database\Eloquent\Model;

/** Lo que se suma al flete por un servicio adicional. Lleva precio o porcentaje, según cómo se cobra. */
class Recargo extends Model
{
    use ConVigencia;

    public const CLAVE = ['tipo'];

    protected $table = 'recargo';

    protected $fillable = ['forma', 'porcentaje_centesimos'];

    protected $casts = ['forma' => FormaDeRecargo::class, 'porcentaje_centesimos' => 'integer'];

    /** Céntimos, o centésimas de porcentaje. */
    public function valor(): int
    {
        return $this->precio_centimos ?? $this->porcentaje_centesimos;
    }
}
