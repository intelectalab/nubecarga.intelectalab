<?php

namespace App\Modulos\Tarifario\Dominio;

enum FormaDeRecargo: string
{
    case Fijo = 'FIJO';
    case Hora = 'HORA';
    case Porcentaje = 'PORCENTAJE';

    public function nombre(): string
    {
        return match ($this) {
            self::Fijo => 'Monto fijo por viaje',
            self::Hora => 'Por hora',
            self::Porcentaje => 'Porcentaje del flete',
        };
    }

    /**
     * Recargo en céntimos, sin IGV. El porcentaje es solo sobre el flete, nunca sobre otros recargos; medio céntimo sube.
     *
     * @param  int  $valor  céntimos, o centésimas de porcentaje: 15.5 % es 1550
     */
    public function monto(int $valor, int $flete, int $horas = 1): int
    {
        return match ($this) {
            self::Fijo => $valor,
            self::Hora => $valor * $horas,
            self::Porcentaje => intdiv($flete * $valor + 5000, 10_000),
        };
    }
}
