<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** El plan que una empresa contrató desde una fecha. La base solo deja anularlo. */
class PlanDeEmpresa extends Model
{
    use EnPlataforma;

    public const UPDATED_AT = null;

    protected $table = 'empresa_plan';

    protected $guarded = [];

    protected $casts = ['precio_centimos' => 'integer', 'desde' => 'date:Y-m-d', 'anulado_at' => 'datetime'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class, 'plan_version_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Superadmin::class);
    }
}
