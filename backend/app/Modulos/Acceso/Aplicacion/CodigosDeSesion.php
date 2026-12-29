<?php

namespace App\Modulos\Acceso\Aplicacion;

use Illuminate\Support\Carbon;

final readonly class CodigosDeSesion
{
    public function __construct(
        #[\SensitiveParameter] public string $acceso,
        #[\SensitiveParameter] public string $refresco,
        public Carbon $vence,
    ) {}
}
