<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SegundoFactor extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'segundo_factor';

    protected $fillable = ['usuario_id', 'secreto'];

    protected $hidden = ['secreto'];

    protected $casts = ['secreto' => 'encrypted', 'confirmado_en' => 'datetime', 'ultimo_paso' => 'integer'];

    public function respaldos(): HasMany
    {
        return $this->hasMany(CodigoRespaldo::class);
    }
}
