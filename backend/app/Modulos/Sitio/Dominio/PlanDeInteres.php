<?php

namespace App\Modulos\Sitio\Dominio;

enum PlanDeInteres: string
{
    case Cumplimiento = 'CUMPLIMIENTO';
    case Operacion = 'OPERACION';
    case Gestion = 'GESTION';
    case NoSabe = 'NO_SABE';

    public function nombre(): string
    {
        return match ($this) {
            self::Cumplimiento => 'Cumplimiento',
            self::Operacion => 'Operación',
            self::Gestion => 'Gestión',
            self::NoSabe => 'Aún no lo sabe',
        };
    }

    /** Céntimos de sol. Es el estimado por cliente del CRM del prototipo, no un precio: los planes todavía no tienen lista cerrada (doc 25). */
    public function valorMensualEstimado(): int
    {
        return match ($this) {
            self::Cumplimiento => 22_000,
            self::Operacion => 42_000,
            self::Gestion => 62_000,
            self::NoSabe => 35_000,
        };
    }
}
