<?php

namespace App\Modulos\Viajes\Dominio;

/** Lo que queda de un viaje que hace otro transportista: solo cuenta lo que se le paga, sin costos de la flota propia (docs 10 y 20, caso I). */
final class MargenConTercero
{
    /** @return array{monto: int, porcentaje: float}|null en céntimos sin IGV, y sobre el flete con dos decimales */
    public static function de(?int $subtotal, ?int $costo): ?array
    {
        return $subtotal === null || $costo === null ? null : ['monto' => $subtotal - $costo, 'porcentaje' => round(($subtotal - $costo) * 100 / $subtotal, 2)];
    }
}
