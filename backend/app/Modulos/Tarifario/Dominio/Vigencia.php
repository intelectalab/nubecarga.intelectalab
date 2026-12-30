<?php

namespace App\Modulos\Tarifario\Dominio;

use DateTimeImmutable;

/** Días en que rige una tarifa, los dos incluidos. Las fechas van como «2027-01-31» y son días del Perú. */
final readonly class Vigencia
{
    public function __construct(public string $desde, public ?string $hasta = null) {}

    public function cruza(self $otra): bool
    {
        return ($otra->hasta === null || $this->desde <= $otra->hasta) && ($this->hasta === null || $otra->desde <= $this->hasta);
    }

    public static function diaAntes(string $dia): string
    {
        return (new DateTimeImmutable($dia))->modify('-1 day')->format('Y-m-d');
    }

    /** «31/01/2027», para los mensajes. */
    public static function escrita(string $dia): string
    {
        return (new DateTimeImmutable($dia))->format('d/m/Y');
    }
}
