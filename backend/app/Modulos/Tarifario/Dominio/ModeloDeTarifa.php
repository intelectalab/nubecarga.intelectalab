<?php

namespace App\Modulos\Tarifario\Dominio;

/** Cómo se cobra el flete (doc 11). Por kilo o volumen llega con courier. */
enum ModeloDeTarifa: string
{
    case Viaje = 'VIAJE';
    case Tonelada = 'TONELADA';
    case Kilometro = 'KILOMETRO';
    case Paleta = 'PALETA';
    case Bulto = 'BULTO';

    public function nombre(): string
    {
        return match ($this) {
            self::Viaje => 'Por viaje completo',
            self::Tonelada => 'Por tonelada',
            self::Kilometro => 'Por kilómetro',
            self::Paleta => 'Por paleta',
            self::Bulto => 'Por bulto',
        };
    }

    /**
     * Flete en céntimos, sin IGV. Todo en enteros; medio céntimo sube.
     *
     * @param  int  $cantidad  kilos si es por tonelada; kilómetros, paletas o bultos en los demás. Por viaje no se usa.
     */
    public function flete(int $precio, int $cantidad): int
    {
        return match ($this) {
            self::Viaje => $precio,
            self::Tonelada => intdiv($precio * $cantidad + 500, 1000),
            self::Kilometro, self::Paleta, self::Bulto => $precio * $cantidad,
        };
    }

    /** Cantidad de muestra, para que se note un cero de más al escribir el precio. */
    public function cantidadDeEjemplo(?int $kmDeLaRuta): int
    {
        return match ($this) {
            self::Viaje => 1,
            self::Tonelada => 28_000,
            self::Kilometro => $kmDeLaRuta ?? 100,
            self::Paleta => 20,
            self::Bulto => 300,
        };
    }
}
