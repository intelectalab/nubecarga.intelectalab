<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Modulos\Guias\Dominio\EstadoDeGuia;

/** Lo que contesta el emisor. Pendiente: la recibió y SUNAT todavía no resuelve. */
final class Respuesta
{
    public function __construct(
        public readonly EstadoDeGuia $estado,
        public readonly string $emisorId,
        public readonly ?string $serie = null,
        public readonly ?int $numero = null,
        public readonly ?string $codigo = null,
        public readonly ?string $mensaje = null,
    ) {}
}
