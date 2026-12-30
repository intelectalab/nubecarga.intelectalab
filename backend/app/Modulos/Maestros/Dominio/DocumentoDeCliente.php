<?php

namespace App\Modulos\Maestros\Dominio;

use App\Modulos\Acceso\Dominio\Ruc;

/** Con qué se identifica un cliente: RUC, o DNI si es una persona sin RUC. */
enum DocumentoDeCliente: string
{
    case Ruc = 'RUC';
    case Dni = 'DNI';

    /** Qué tiene de malo el número, o null si está bien. No confirma que exista en SUNAT o RENIEC. */
    public function problema(string $numero): ?string
    {
        $largo = $this === self::Ruc ? 11 : 8;

        return match (true) {
            preg_match('/^\d+$/', $numero) !== 1 => "El {$this->value} solo lleva números.",
            strlen($numero) !== $largo => "El {$this->value} tiene {$largo} dígitos y escribió ".strlen($numero).'.',
            $this === self::Ruc && ! Ruc::esValido($numero) => 'Ese RUC no existe: su último dígito no corresponde. Revise si falta o sobra algún número.',
            default => null,
        };
    }
}
