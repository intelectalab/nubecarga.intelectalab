<?php

namespace App\Compartido\Http;

use RuntimeException;

/** Un error que la persona puede entender y resolver. El mensaje empieza con qué pasó y sigue con qué hacer. */
class ErrorDeNegocio extends RuntimeException
{
    public function __construct(
        public readonly string $codigo,
        string $mensaje,
        public readonly int $estado = 422,
        public readonly ?string $campo = null,
        public readonly array $cabeceras = [],
    ) {
        parent::__construct($mensaje);
    }
}
