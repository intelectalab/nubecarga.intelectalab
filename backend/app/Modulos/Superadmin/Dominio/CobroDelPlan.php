<?php

namespace App\Modulos\Superadmin\Dominio;

/** Cuánto corresponde al mes por un plan. Todo en céntimos enteros. */
final class CobroDelPlan
{
    public const MODALIDADES = ['MES' => 'al mes', 'VEHICULO_MES' => 'por vehículo activo al mes'];

    public static function alMes(int $precio, string $modalidad, int $vehiculosActivos): int
    {
        return $modalidad === 'VEHICULO_MES' ? $precio * $vehiculosActivos : $precio;
    }

    /** «S/ 1,240.50 por vehículo activo al mes». */
    public static function enPalabras(int $precio, string $modalidad): string
    {
        return self::soles($precio).' '.self::MODALIDADES[$modalidad];
    }

    public static function soles(int $centimos): string
    {
        return 'S/ '.number_format(intdiv($centimos, 100)).($centimos % 100 === 0 ? '' : '.'.str_pad((string) ($centimos % 100), 2, '0', STR_PAD_LEFT));
    }
}
