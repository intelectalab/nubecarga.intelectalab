<?php

namespace App\Modulos\Acceso\Dominio;

final class Ruc
{
    private const PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    /** Comprueba el dígito verificador. No confirma que SUNAT lo tenga activo. */
    public static function esValido(string $ruc): bool
    {
        return preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc) === 1 && (int) $ruc[10] === self::digito($ruc);
    }

    public static function digito(string $base): int
    {
        $suma = 0;
        foreach (self::PESOS as $i => $peso) {
            $suma += $peso * (int) $base[$i];
        }

        return (11 - $suma % 11) % 10;
    }
}
