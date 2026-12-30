<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use App\Modulos\Superadmin\Dominio\Accion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una línea de la auditoría. La base no deja corregirla ni borrarla. */
class Evento extends Model
{
    use EnPlataforma;

    protected $table = 'superadmin_auditoria';

    public $timestamps = false;

    // Con fracción de segundo: dos hechos seguidos conservan su orden.
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $guarded = [];

    protected $casts = ['fecha_hora' => 'datetime', 'accion' => Accion::class];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class);
    }
}
