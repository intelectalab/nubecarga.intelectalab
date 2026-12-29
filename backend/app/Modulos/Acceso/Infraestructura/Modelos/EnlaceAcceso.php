<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Enlace de un solo uso para crear la contraseña: por invitación o por olvido. */
class EnlaceAcceso extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'enlace_acceso';

    // Solo lo llena el servicio Enlaces.
    protected $guarded = [];

    protected $hidden = ['codigo_hash'];

    protected $casts = ['vence' => 'datetime', 'usado_en' => 'datetime'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
