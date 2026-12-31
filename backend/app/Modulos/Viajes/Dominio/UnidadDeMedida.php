<?php

namespace App\Modulos\Viajes\Dominio;

/** Cómo declaró la carga el cliente (doc 48). Los cálculos usan siempre los kilos. */
enum UnidadDeMedida: string
{
    case Tonelada = 'TM';
    case Kilo = 'KG';
    case Paleta = 'PALLET';
    case Bulto = 'BULTO';
    case MetroCubico = 'M3';
    case Unidad = 'UNIDAD';

    public function nombre(): string
    {
        return match ($this) {
            self::Tonelada => 'Toneladas',
            self::Kilo => 'Kilos',
            self::Paleta => 'Paletas',
            self::Bulto => 'Bultos',
            self::MetroCubico => 'Metros cúbicos',
            self::Unidad => 'Unidades',
        };
    }

    public function esPeso(): bool
    {
        return $this === self::Tonelada || $this === self::Kilo;
    }

    public function admiteDecimales(): bool
    {
        return $this === self::Tonelada || $this === self::MetroCubico;
    }

    /** Los kilos salen de lo declarado, o se escriben aparte: 20 paletas no dicen cuánto pesan. */
    public function kilos(float $cantidad, ?int $pesoAparte): ?int
    {
        return match ($this) {
            self::Tonelada => (int) round($cantidad * 1000),
            self::Kilo => (int) $cantidad,
            default => $pesoAparte,
        };
    }
}
