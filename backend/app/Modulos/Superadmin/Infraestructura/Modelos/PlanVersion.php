<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una versión de un plan. La base no deja corregirla: cada cambio agrega otra. */
class PlanVersion extends Model
{
    use EnPlataforma;

    public const UPDATED_AT = null;

    protected $table = 'plan_version';

    protected $guarded = [];

    protected $casts = ['incluye' => 'array', 'version' => 'integer', 'precio_centimos' => 'integer', 'precio_visible' => 'boolean'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class);
    }
}
