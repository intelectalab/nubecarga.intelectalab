<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sucursal extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'sucursal';

    protected $fillable = ['nombre', 'direccion', 'ubigeo', 'codigo_sunat'];

    public function usuarios(): HasMany
    {
        return $this->hasMany(UsuarioSucursal::class);
    }
}
