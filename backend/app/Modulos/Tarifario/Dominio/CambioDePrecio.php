<?php

namespace App\Modulos\Tarifario\Dominio;

/** Cuánto subió o bajó un precio frente al anterior. */
final class CambioDePrecio
{
    /** Con un decimal: 5.3 es que subió 5.3 %. Null si se cobran distinto y no se pueden comparar. */
    public static function porcentaje(ModeloDeTarifa $antes, int $precioAntes, ModeloDeTarifa $ahora, int $precioAhora): ?float
    {
        return $antes === $ahora ? round(($precioAhora - $precioAntes) * 100 / $precioAntes, 1) : null;
    }
}
