<?php

namespace App\Modulos\Maestros\Dominio;

/** El tracto y el camión tienen motor; la carreta se engancha y lleva placa propia. */
enum TipoDeUnidad: string
{
    case Tracto = 'TRACTO';
    case Camion = 'CAMION';
    case Carreta = 'CARRETA';

    public function nombre(): string
    {
        return match ($this) {
            self::Tracto => 'Tracto',
            self::Camion => 'Camión',
            self::Carreta => 'Carreta',
        };
    }

    public function tieneMotor(): bool
    {
        return $this !== self::Carreta;
    }

    /** El tracto jala la carga: la capacidad la pone la carreta. */
    public function exigeCargaUtil(): bool
    {
        return $this !== self::Tracto;
    }
}
