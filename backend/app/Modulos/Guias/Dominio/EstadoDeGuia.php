<?php

namespace App\Modulos\Guias\Dominio;

/** Doc 12. El borrador se usará cuando una guía se prepare sin enviarla. */
enum EstadoDeGuia: string
{
    case Borrador = 'BORRADOR';
    case Pendiente = 'PENDIENTE_ENVIO';
    case Aceptada = 'ACEPTADA';
    case Rechazada = 'RECHAZADA';
    case Anulada = 'ANULADA';

    public function nombre(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Pendiente => 'En espera',
            self::Aceptada => 'Aceptada',
            self::Rechazada => 'Rechazada',
            self::Anulada => 'Anulada',
        };
    }

    /** Ampara el traslado o puede llegar a hacerlo: mientras tanto, la orden no cambia. */
    public function vigente(): bool
    {
        return $this === self::Pendiente || $this === self::Aceptada;
    }
}
