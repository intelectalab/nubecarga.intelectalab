<?php

namespace App\Modulos\Tarifario\Dominio;

/** Cómo se ve hoy una cotización. «Enviada» y «Vencida» no se guardan: salen del envío y de la fecha. */
enum EstadoDeCotizacion: string
{
    case Borrador = 'BORRADOR';
    case Emitida = 'EMITIDA';
    case Enviada = 'ENVIADA';
    case Vencida = 'VENCIDA';
    case Aceptada = 'ACEPTADA';
    case Rechazada = 'RECHAZADA';

    public const DIAS_DE_VALIDEZ = 30;

    /** Desde cuántos días antes se avisa que vence. */
    public const AVISO_DIAS = 7;

    public function nombre(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Emitida => 'Emitida, sin enviar',
            self::Enviada => 'Enviada',
            self::Vencida => 'Vencida',
            self::Aceptada => 'Aceptada',
            self::Rechazada => 'Rechazada',
        };
    }

    public function esperaRespuesta(): bool
    {
        return $this === self::Emitida || $this === self::Enviada;
    }

    /** Por qué no se puede marcar como aceptada, o null si se puede. */
    public function impideAceptar(): ?string
    {
        return match ($this) {
            self::Borrador => 'Todavía es un borrador. Emítala primero.',
            self::Vencida => 'Esta cotización ya venció. Duplíquela para cotizar con el precio de hoy.',
            self::Aceptada, self::Rechazada => 'El cliente ya respondió esta cotización.',
            default => null,
        };
    }

    /** Una vencida sí se puede marcar como rechazada: así se sabe por qué no se cerró. */
    public function impideRechazar(): ?string
    {
        return $this === self::Vencida ? null : $this->impideAceptar();
    }

    public function impideEnviar(): ?string
    {
        return match ($this) {
            self::Borrador => 'Todavía es un borrador. Emítala primero.',
            self::Vencida => 'Esta cotización ya venció. Duplíquela para cotizar con el precio de hoy.',
            self::Rechazada => 'El cliente rechazó esta cotización. Duplíquela para enviarle otra.',
            default => null,
        };
    }

    /** «COT-0042». El borrador todavía no tiene número. */
    public static function numero(?int $numero): ?string
    {
        return $numero === null ? null : sprintf('COT-%04d', $numero);
    }
}
