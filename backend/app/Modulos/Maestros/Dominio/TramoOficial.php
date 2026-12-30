<?php

namespace App\Modulos\Maestros\Dominio;

/** Tramo del Anexo II del D.S. 020-2021-MTC: siempre parte de Lima. */
final class TramoOficial
{
    /** Provincias que cuentan como Lima: Lima y Callao, que son una misma ciudad. */
    public const ORIGENES = ['1501', '0701'];

    public static function saleDe(string $ubigeo): bool
    {
        return in_array(substr($ubigeo, 0, 4), self::ORIGENES, true);
    }

    /** Un destino puede tener varios valores según el camino: por eso siempre se dice la carretera. */
    public static function nombre(string $destino, string $carretera): string
    {
        return "{$destino}, por ".preg_replace('/^Lima - /', '', $carretera);
    }
}
