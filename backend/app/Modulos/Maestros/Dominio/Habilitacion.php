<?php

namespace App\Modulos\Maestros\Dominio;

/**
 * Si un conductor puede salir, según lo que bloquea (doc 45): licencia y SCTR vigentes, sin excepción.
 * La categoría contra la unidad se comprueba al asignar el viaje, que es cuando se conoce la unidad.
 */
final class Habilitacion
{
    /**
     * Fechas como «2027-01-10». El día que vence todavía vale.
     *
     * @return list<string> lo que le impide salir; vacío si está habilitado
     */
    public static function problemas(?string $licenciaVence, ?string $sctrVence, string $hoy): array
    {
        return array_values(array_filter([
            match (true) {
                $licenciaVence === null => 'Falta la licencia',
                $licenciaVence < $hoy => 'Licencia vencida',
                default => null,
            },
            match (true) {
                $sctrVence === null => 'Falta el SCTR',
                $sctrVence < $hoy => 'SCTR vencido',
                default => null,
            },
        ]));
    }
}
