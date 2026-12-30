<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SesionDeSuperadmin extends Model
{
    use EnPlataforma;

    protected $table = 'superadmin_sesion';

    protected $guarded = [];

    protected $hidden = ['codigo_hash'];

    protected $casts = ['ultimo_uso' => 'datetime', 'vence' => 'datetime', 'revocada_en' => 'datetime'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class);
    }
}
