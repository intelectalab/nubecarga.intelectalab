<?php

namespace App\Modulos\Maestros\Dominio;

/** DNI, o carné de extranjería si no es peruano. */
enum DocumentoDeConductor: string
{
    case Dni = 'DNI';
    case CarneDeExtranjeria = 'CE';

    /** Qué tiene de malo el número, o null si está bien. No confirma que exista en RENIEC o Migraciones. */
    public function problema(string $numero): ?string
    {
        if ($this === self::Dni) {
            return DocumentoDeCliente::Dni->problema($numero);
        }

        return preg_match('/^[0-9A-Z]{8,12}$/', $numero) === 1 ? null : 'El carné de extranjería tiene entre 8 y 12 números o letras, sin guiones.';
    }
}
