<?php

namespace App\Modulos\Guias\Dominio;

/** Doc 12. El borrador es solo de la guía por evento: se prepara aquí y se emite en SUNAT. */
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
            self::Borrador => 'Por emitir',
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
