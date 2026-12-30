<?php

namespace App\Modulos\Superadmin\Infraestructura\Modelos;

use App\Modulos\Superadmin\Dominio\RolDelEquipo;
use Illuminate\Database\Eloquent\Model;

/** Una persona del equipo de NubeCarga. No pertenece a ninguna empresa cliente. */
class Superadmin extends Model
{
    use EnPlataforma;

    protected $table = 'superadmin_usuario';

    // Solo la llenan los servicios del módulo; nunca recibe datos del navegador en bloque.
    protected $guarded = [];

    protected $hidden = ['password_hash', 'secreto', 'activacion_hash'];

    protected $casts = ['rol' => RolDelEquipo::class, 'secreto' => 'encrypted', 'ultimo_paso' => 'integer', 'activacion_vence' => 'datetime', 'ultimo_acceso' => 'datetime'];
}
