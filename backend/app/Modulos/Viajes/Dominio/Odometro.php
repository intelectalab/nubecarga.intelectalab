<?php

namespace App\Modulos\Viajes\Dominio;

/** Cuánto se puede confiar en los kilómetros de un tramo (doc 49, reglas K1, K2 y K5). Todavía no hay GPS. */
final class Odometro
{
    /** Si las reglas cambian, sube: los tramos se vuelven a evaluar. */
    public const VERSION = 1;

    /** K1: es imposible y casi siempre es un dígito cambiado. */
    public static function imposible(?int $inicial, ?int $final): bool
    {
        return $inicial !== null && $final !== null && $final <= $inicial;
    }

    /** @return array{nivel_confianza: string, incluir_en_indicadores: bool, motivo_exclusion: ?string} */
    public static function evaluar(?int $inicial, ?int $final, int $kmDeReferencia): array
    {
        [$nivel, $motivo] = match (true) {
            $inicial === null || $final === null => ['DECLARADO', 'SIN_ODOMETRO'],
            self::imposible($inicial, $final) => ['SOSPECHOSO', 'ODOMETRO_IMPOSIBLE'],
            // Fuera de ±25 %, en enteros para no depender de decimales.
            abs($final - $inicial - $kmDeReferencia) * 100 > $kmDeReferencia * 25 => ['SOSPECHOSO', 'KM_FUERA_DE_RANGO'],
            default => ['VALIDADO_ODOMETRO', null],
        };

        return ['nivel_confianza' => $nivel, 'incluir_en_indicadores' => $motivo === null, 'motivo_exclusion' => $motivo];
    }
}
