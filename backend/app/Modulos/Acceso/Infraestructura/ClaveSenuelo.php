<?php

namespace App\Modulos\Acceso\Infraestructura;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Contraseña que nadie conoce. Se revisa cuando el correo no existe: así la demora no lo revela. */
final class ClaveSenuelo
{
    public static function huella(): string
    {
        return Cache::rememberForever('ingreso:senuelo:'.md5(serialize(config('hashing'))), fn () => Hash::make(Str::random(40)));
    }
}
