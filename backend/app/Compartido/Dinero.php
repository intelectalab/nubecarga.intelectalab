<?php

namespace App\Compartido;

/** Importes escritos para la persona. Se guardan siempre en céntimos enteros. */
final class Dinero
{
    /** «S/ 4,800.00» */
    public static function escrito(int $centimos): string
    {
        return 'S/ '.($centimos < 0 ? '-' : '').number_format(intdiv(abs($centimos), 100)).sprintf('.%02d', abs($centimos) % 100);
    }
}
