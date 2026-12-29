<?php

namespace App\Modulos\Acceso\Aplicacion;

/** La contraseña fue correcta, pero falta el segundo factor. Todavía no hay sesión. */
final readonly class IngresoPendiente
{
    public function __construct(#[\SensitiveParameter] public string $codigo) {}
}
