<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use App\Modulos\Sitio\Dominio\Etapa;
use App\Modulos\Sitio\Dominio\Flota;
use App\Modulos\Sitio\Dominio\PlanDeInteres;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Una solicitud de demostración. Archivarla es su baja: no se borra. */
class Solicitud extends Model
{
    use EnPlataforma, SoftDeletes;

    protected $table = 'solicitud_demo';

    protected $guarded = [];

    protected $casts = ['etapa' => Etapa::class, 'flota' => Flota::class, 'plan_interes' => PlanDeInteres::class, 'consentimiento_at' => 'datetime'];

    public function notas(): HasMany
    {
        return $this->hasMany(NotaDeSolicitud::class);
    }
}
