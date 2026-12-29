<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** La empresa cliente. No usa PerteneceATenant: PostgreSQL solo deja ver la propia. */
class Tenant extends Model
{
    use ConUlid, SoftDeletes;

    protected $table = 'tenant';

    protected $fillable = ['ruc', 'razon_social', 'nombre_comercial', 'fecha_alta'];

    protected $casts = ['fecha_alta' => 'datetime'];

    public function nombre(): string
    {
        return $this->nombre_comercial ?: $this->razon_social;
    }
}
