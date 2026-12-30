<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use App\Modulos\Sitio\Dominio\HojaDeReclamacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una hoja del libro. La base solo deja agregarle la respuesta. */
class Reclamacion extends Model
{
    use EnPlataforma;

    protected $table = 'reclamacion';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['correlativo' => 'integer', 'menor' => 'boolean', 'monto_centimos' => 'integer', 'vence' => 'date:Y-m-d', 'created_at' => 'datetime', 'respondida_at' => 'datetime', 'respuesta_enviada_at' => 'datetime'];

    public function numero(): string
    {
        return HojaDeReclamacion::numero($this->correlativo, $this->created_at);
    }

    public function situacion(): string
    {
        return match (true) {
            $this->respuesta !== null => 'RESPONDIDA',
            $this->vence->format('Y-m-d') < now('America/Lima')->format('Y-m-d') => 'VENCIDA',
            default => 'PENDIENTE',
        };
    }

    public function respondio(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class, 'respondida_por');
    }
}
