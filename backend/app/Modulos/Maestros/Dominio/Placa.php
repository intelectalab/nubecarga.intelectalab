<?php

namespace App\Modulos\Maestros\Dominio;

/** Placa peruana: se guarda en mayúsculas y sin guion, y se muestra con guion (doc 06). */
final class Placa
{
    public static function normalizar(string $placa): string
    {
        return preg_replace('/[\s\-–—]+/u', '', mb_strtoupper($placa));
    }

    /** Qué tiene de malo una placa ya normalizada, o null si está bien. No confirma que exista en SUNARP. */
    public static function problema(string $placa): ?string
    {
        return match (true) {
            preg_match('/^[A-Z0-9]*$/D', $placa) !== 1 => 'La placa solo lleva letras y números, por ejemplo V2J-841.',
            strlen($placa) !== 6 => 'La placa tiene 6 letras y números, y escribió '.strlen($placa).'.',
            preg_match('/[A-Z]/', $placa) !== 1 || preg_match('/\d/', $placa) !== 1 => 'La placa combina letras y números, por ejemplo V2J-841.',
            default => null,
        };
    }

    public static function mostrar(string $placa): string
    {
        return substr($placa, 0, 3).'-'.substr($placa, 3);
    }
}
