<?php

namespace App\Modulos\Acceso\Dominio;

/** Código de 6 dígitos que cambia cada 30 segundos (RFC 6238), igual en todas las apps autenticadoras. */
final class CodigoTemporal
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const SEGUNDOS = 30;

    public static function secretoNuevo(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function paso(int $hora): int
    {
        return intdiv($hora, self::SEGUNDOS);
    }

    public static function calcular(#[\SensitiveParameter] string $secreto, int $paso): string
    {
        $huella = hash_hmac('sha1', pack('J', $paso), self::desdeBase32($secreto), true);
        $desde = ord($huella[19]) & 0xF;
        $numero = unpack('N', substr($huella, $desde, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($numero % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Paso del código si sirve, o null. Acepta el anterior y el siguiente por si el reloj del celular difiere. */
    public static function pasoValido(#[\SensitiveParameter] string $secreto, #[\SensitiveParameter] string $codigo, int $hora): ?int
    {
        $encontrado = null;
        foreach ([-1, 0, 1] as $diferencia) {
            $paso = self::paso($hora) + $diferencia;
            if (hash_equals(self::calcular($secreto, $paso), $codigo)) {
                $encontrado = $paso;
            }
        }

        return $encontrado;
    }

    /** Lo que lee la cámara de la app. */
    public static function direccion(#[\SensitiveParameter] string $secreto, string $correo, string $emisor = 'NubeCarga'): string
    {
        return 'otpauth://totp/'.rawurlencode($emisor).':'.rawurlencode($correo).'?'.http_build_query(['secret' => $secreto, 'issuer' => $emisor], encoding_type: PHP_QUERY_RFC3986);
    }

    public static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $b) => self::ALFABETO[bindec(str_pad($b, 5, '0'))], str_split($bits, 5)));
    }

    private static function desdeBase32(string $texto): string
    {
        $bits = implode('', array_map(fn (string $c) => str_pad(decbin((int) strpos(self::ALFABETO, $c)), 5, '0', STR_PAD_LEFT), str_split($texto)));

        return implode('', array_map(fn (string $b) => chr(bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
