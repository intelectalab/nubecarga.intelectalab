<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotaDeSolicitud extends Model
{
    use EnPlataforma;

    public const UPDATED_AT = null;

    protected $table = 'solicitud_nota';

    // Con fracción de segundo: dos hechos seguidos conservan su orden.
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $guarded = [];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class);
    }
}
