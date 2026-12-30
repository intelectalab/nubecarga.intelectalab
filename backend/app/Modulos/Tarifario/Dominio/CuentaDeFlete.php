<?php

namespace App\Modulos\Tarifario\Dominio;

/** Las sumas de un flete y su comparación con el costo. Todo en céntimos enteros. */
final readonly class CuentaDeFlete
{
    /** Porcentaje vigente en el Perú, con el impuesto municipal incluido. */
    public const IGV = 18;

    public int $subtotal;

    public int $igv;

    public int $total;

    /** @param list<int> $recargos */
    public function __construct(int $flete, array $recargos)
    {
        $this->subtotal = $flete + array_sum($recargos);
        $this->igv = intdiv($this->subtotal * self::IGV + 50, 100);
        $this->total = $this->subtotal + $this->igv;
    }

    /** Si vuelve vacío se cuentan también los kilómetros de regreso. */
    public static function kmACostear(int $km, bool $vuelveVacio): int
    {
        return $vuelveVacio ? $km * 2 : $km;
    }

    /** Lo que queda después del costo, sin IGV. Negativo si se pierde. */
    public function margen(int $costo): int
    {
        return $this->subtotal - $costo;
    }

    /** Margen sobre lo que se cobra, con un decimal. */
    public function porcentaje(int $costo): float
    {
        return round($this->margen($costo) * 100 / $this->subtotal, 1);
    }

    /** Solo para lo que se puede comparar sin saber cuánta carga va: por viaje o por kilómetro. */
    public static function tarifaBajoCosto(ModeloDeTarifa $modelo, int $precio, ?int $km, ?int $costoKm): bool
    {
        return $costoKm !== null && match ($modelo) {
            ModeloDeTarifa::Viaje => $km !== null && $precio < $km * $costoKm,
            ModeloDeTarifa::Kilometro => $precio < $costoKm,
            default => false,
        };
    }
}
