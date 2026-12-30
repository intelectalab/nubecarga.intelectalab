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
            $this === self::Ruc && ! Ruc::empiezaBien($numero) => 'El RUC empieza con 10, 15, 16, 17 o 20, y escribió '.substr($numero, 0, 2).'.',
            // No se sabe cuál está mal: por eso no se sugiere cambiar el último, que daría un RUC ajeno.
            $this === self::Ruc && ! Ruc::esValido($numero) => 'Hay un número mal escrito. Según los 10 primeros, el RUC debería terminar en '.Ruc::digito($numero).', y escribió '.$numero[10].'. Compare los 11 con la ficha RUC; el error puede estar en cualquiera.',
            default => null,
        };
    }
}
