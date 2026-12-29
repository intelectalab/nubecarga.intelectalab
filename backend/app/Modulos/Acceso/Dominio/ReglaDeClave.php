<?php

namespace App\Modulos\Acceso\Dominio;

final class ReglaDeClave
{
    private const TRILLADAS = ['contraseña', 'contrasena', 'password', 'nubecarga', 'qwerty', '123456', 'abcdef'];

    /** Qué le falta a la contraseña, o null si sirve. */
    public static function problema(string $clave, string $correo, int $minimo, int $maximo): ?string
    {
        $largo = mb_strlen($clave);
        if ($largo < $minimo) {
            return "Tiene {$largo} de los {$minimo} caracteres que necesita.";
        }
        if ($largo > $maximo) {
            return "Tiene {$largo} caracteres y el máximo es {$maximo}.";
        }

        $minusculas = mb_strtolower($clave);
        if (count(array_unique(mb_str_split($minusculas))) < 5) {
            return 'Repite muy pocos caracteres. Use al menos 5 distintos.';
        }

        $usuario = mb_strtolower(strstr($correo, '@', true) ?: $correo);
        if (mb_strlen($usuario) >= 4 && str_contains($minusculas, $usuario)) {
            return 'No use su correo dentro de la contraseña.';
        }

        // Se permite una palabra trillada solo si lo demás alcanza por sí mismo.
        $resto = str_replace(self::TRILLADAS, '', $minusculas);
        if ($resto !== $minusculas && mb_strlen($resto) < 8) {
            return 'Es muy fácil de adivinar. Pruebe con una frase de varias palabras.';
        }

        return null;
    }
}
