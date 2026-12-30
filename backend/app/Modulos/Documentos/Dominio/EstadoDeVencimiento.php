<?php

namespace App\Modulos\Documentos\Dominio;

/** Los cuatro estados del doc 41, según los días que faltan. */
enum EstadoDeVencimiento: string
{
    case Vencido = 'VENCIDO';
    case Critico = 'CRITICO';
    case Proximo = 'PROXIMO';
    case Vigente = 'VIGENTE';

    /** El día que vence todavía vale. Sin fecha de vencimiento, siempre está vigente. */
    public static function segun(?int $dias): self
    {
        return match (true) {
            $dias === null, $dias > 30 => self::Vigente,
            $dias > 7 => self::Proximo,
            $dias >= 0 => self::Critico,
            default => self::Vencido,
        };
    }

    /** @return array{?int, ?int} desde y hasta cuántos días faltan */
    public function dias(): array
    {
        return match ($this) {
            self::Vencido => [null, -1],
            self::Critico => [0, 7],
            self::Proximo => [8, 30],
            self::Vigente => [31, null],
        };
    }

    public function nombre(): string
    {
        return match ($this) {
            self::Vencido => 'Vencido',
            self::Critico => 'Crítico',
            self::Proximo => 'Próximo',
            self::Vigente => 'Vigente',
        };
    }
}
