<?php

namespace App\Modulos\Viajes\Dominio;

/** Lo que un conductor necesita para una salida: licencia y SCTR vigentes hasta que termine, y la categoría de la unidad (doc 45). */
final class RequisitosDelConductor
{
    /** Las que permiten llevar camiones de más de 12 toneladas y cualquier carreta. D.S. 007-2016-MTC, artículo 9.1. */
    private const PESADAS = ['A-IIIb', 'A-IIIc'];

    /**
     * Fechas como «2027-01-10». El día que vence todavía vale.
     *
     * @return list<string>
     */
    public static function problemas(?string $licenciaVence, ?string $sctrVence, string $hoy, string $fin): array
    {
        $revisar = fn (string $nombre, string $falta, ?string $vence) => match (true) {
            $vence === null => $falta,
            $vence < $hoy => "{$nombre} venció el ".self::dia($vence),
            $vence < $fin => "{$nombre} vence el ".self::dia($vence).', antes de que termine el viaje',
            default => null,
        };

        return array_values(array_filter([
            $revisar('Su licencia', 'No tiene licencia registrada', $licenciaVence),
            $revisar('Su SCTR', 'No tiene SCTR registrado', $sctrVence),
        ]));
    }

    /** Con el camión de dos ejes depende de su peso, que no se registra: ese caso solo se avisa. */
    public static function categoriaInsuficiente(?string $categoria, string $combinacion): bool
    {
        return $categoria !== null && $combinacion !== 'C2' && ! in_array($categoria, self::PESADAS, true);
    }

    public static function categoriaDudosa(?string $categoria, string $combinacion): bool
    {
        return $categoria !== null && $combinacion === 'C2' && ! in_array($categoria, self::PESADAS, true);
    }

    private static function dia(string $fecha): string
    {
        return implode('/', array_reverse(explode('-', $fecha)));
    }
}
