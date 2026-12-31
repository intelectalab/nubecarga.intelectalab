<?php

namespace App\Modulos\Viajes\Dominio;

/** La unidad completa que sale: el camión, o el tracto con su carreta. De aquí salen «T3S3» y cuánto puede llevar. */
final readonly class Combinacion
{
    private function __construct(public string $codigo, public int $cargaUtilKg) {}

    /**
     * Qué impide armarla, o null si se puede.
     *
     * @param  string|null  $carreta  configuración de la carreta: S3, R2, B1
     */
    public static function problema(string $tipo, ?string $carreta): ?string
    {
        $semirremolque = $carreta !== null && preg_match('/^(S|B)/', $carreta) === 1;

        return match (true) {
            $tipo === 'TRACTO' && $carreta === null => 'Un tracto no lleva carga por sí solo. Elija también la carreta.',
            $tipo === 'TRACTO' && ! $semirremolque => "Un tracto jala semirremolques, y esa carreta es {$carreta}. Elija otra.",
            $tipo === 'CAMION' && $semirremolque => "Esa carreta es {$carreta} y necesita un tracto. Un camión jala remolques, como R2.",
            default => null,
        };
    }

    /** Un camión con remolque lleva carga en los dos; el tracto, solo en la carreta. */
    public static function de(string $tipo, string $configuracion, ?int $cargaKg, ?string $carreta, ?int $cargaDeCarretaKg): self
    {
        return new self($configuracion.$carreta, ($tipo === 'TRACTO' ? 0 : (int) $cargaKg) + (int) $cargaDeCarretaKg);
    }
}
