<?php

namespace App\Modulos\Acceso\Infraestructura\Modelos;

use App\Compartido\Modelos\ConUlid;
use App\Compartido\Tenencia\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sesion extends Model
{
    use ConUlid, PerteneceATenant, SoftDeletes;

    protected $table = 'sesion';

    // Solo la llena el servicio Sesiones; nunca recibe datos del navegador en bloque.
    protected $guarded = [];

    protected $hidden = ['acceso_hash', 'refresco_hash', 'refresco_anterior_hash'];

    protected $casts = [
        'acceso_vence' => 'datetime', 'renovada_en' => 'datetime', 'vence' => 'datetime',
        'vence_maximo' => 'datetime', 'revocada_en' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function estaAbierta(): bool
    {
        return $this->revocada_en === null && $this->vence->isFuture();
    }
}
