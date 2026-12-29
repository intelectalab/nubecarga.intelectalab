<?php

namespace App\Modulos\Acceso\Dominio;

/** Código secreto de una sesión o de un enlace. Se entrega una vez; en la base queda solo su huella. */
final readonly class Codigo
{
    private function __construct(public string $texto, public string $huella) {}

    public static function nuevo(): self
    {
        return self::desde(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }

    public static function desde(string $texto): self
    {
        return new self($texto, hash('sha256', $texto));
    }
}
