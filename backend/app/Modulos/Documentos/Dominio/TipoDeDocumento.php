<?php

namespace App\Modulos\Documentos\Dominio;

use App\Modulos\Maestros\Dominio\TipoDeUnidad;

/** Los documentos de cada unidad (doc 06) y los que habilitan a un conductor (doc 45). */
enum TipoDeDocumento: string
{
    case Soat = 'SOAT';
    case Citv = 'CITV';
    case Habilitacion = 'HABILITACION';
    case TarjetaDePropiedad = 'TARJETA_PROPIEDAD';
    case Poliza = 'POLIZA';
    case Licencia = 'LICENCIA';
    case Sctr = 'SCTR';

    public function nombre(): string
    {
        return match ($this) {
            self::Soat => 'SOAT',
            self::Citv => 'Revisión técnica (CITV)',
            self::Habilitacion => 'Habilitación MTC',
            self::TarjetaDePropiedad => 'Tarjeta de propiedad',
            self::Poliza => 'Póliza',
            self::Licencia => 'Licencia de conducir',
            self::Sctr => 'SCTR',
        };
    }

    public function vence(): bool
    {
        return $this !== self::TarjetaDePropiedad;
    }

    /** A quién le toca renovarlo. */
    public function responsable(): string
    {
        return $this->esDeConductor() ? 'RR. HH.' : 'Administración';
    }

    public function esDeConductor(): bool
    {
        return in_array($this, self::deConductor(), true);
    }

    /** @return list<self> */
    public static function deConductor(): array
    {
        return [self::Licencia, self::Sctr];
    }

    /** @return list<self> */
    public static function de(TipoDeUnidad $unidad): array
    {
        return $unidad->tieneMotor() ? [self::Soat, self::Citv, self::Habilitacion, self::TarjetaDePropiedad, self::Poliza] : [self::Citv, self::Habilitacion, self::TarjetaDePropiedad];
    }
}
