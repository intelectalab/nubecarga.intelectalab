<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentoLegal extends Model
{
    use EnPlataforma;

    protected $table = 'documento_legal';

    protected $guarded = [];

    protected $casts = ['version' => 'integer', 'revisado' => 'boolean', 'publicado_at' => 'datetime'];

    public function publicador(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class, 'publicado_por');
    }
}
