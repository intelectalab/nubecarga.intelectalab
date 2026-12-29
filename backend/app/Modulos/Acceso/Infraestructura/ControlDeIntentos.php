<?php

namespace App\Modulos\Acceso\Infraestructura;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pausa el ingreso tras varios intentos fallidos. Cuenta igual para correos que no existen, para no revelarlos.
 * El límite corto va por correo y lugar, así un extraño no deja fuera a la persona con solo saber su correo;
 * el largo va por correo desde cualquier lugar.
 */
final class ControlDeIntentos
{
    private const UN_DIA = 86400;

    /** Segundos que faltan para poder intentar, o 0. */
    public function pausa(string $correo, ?string $ip): int
    {
        $hasta = max(array_map(fn (string $c) => (int) Cache::get("ingreso:pausa:{$c}", 0), array_keys($this->limites($correo, $ip))));

        return max(0, $hasta - now()->getTimestamp());
    }

    /** Se cuenta antes de revisar la contraseña: así varios intentos a la vez no pasan el límite. */
    public function contar(string $correo, ?string $ip): bool
    {
        $permitido = true;
        foreach ($this->limites($correo, $ip) as $clave => $limite) {
            $permitido = RateLimiter::hit("ingreso:intentos:{$clave}", self::UN_DIA) <= $limite && $permitido;
        }

        return $permitido;
    }

    /** Tras un fallo: inicia la pausa si se llegó al límite y devuelve cuántos intentos quedan. */
    public function fallo(string $correo, ?string $ip): int
    {
        $quedan = PHP_INT_MAX;
        foreach ($this->limites($correo, $ip) as $clave => $limite) {
            $restan = $limite - RateLimiter::attempts("ingreso:intentos:{$clave}");
            $quedan = min($quedan, max(0, $restan));
            if ($restan <= 0) {
                $this->pausar($clave);
            }
        }

        return $quedan;
    }

    public function limpiar(string $correo, ?string $ip): void
    {
        foreach (array_keys($this->limites($correo, $ip)) as $clave) {
            RateLimiter::clear("ingreso:intentos:{$clave}");
            Cache::forget("ingreso:pausa:{$clave}");
            Cache::forget("ingreso:nivel:{$clave}");
        }
    }

    /** Minutos de la pausa que vendría si se llega al límite ahora. */
    public function proximaPausa(string $correo, ?string $ip): int
    {
        return $this->minutos((int) Cache::get('ingreso:nivel:'.array_key_first($this->limites($correo, $ip)), 0));
    }

    private function pausar(string $clave): void
    {
        Cache::add("ingreso:nivel:{$clave}", 0, self::UN_DIA);
        $segundos = $this->minutos((int) Cache::increment("ingreso:nivel:{$clave}") - 1) * 60;
        Cache::put("ingreso:pausa:{$clave}", now()->getTimestamp() + $segundos, $segundos);
        RateLimiter::clear("ingreso:intentos:{$clave}");
    }

    private function minutos(int $nivel): int
    {
        $pausas = config('acceso.pausas_minutos');

        return $pausas[min($nivel, count($pausas) - 1)];
    }

    /** @return array<string, int> huella => límite. El correo no se guarda en claro. */
    private function limites(string $correo, ?string $ip): array
    {
        return [
            hash('sha256', "{$correo}|{$ip}") => config('acceso.intentos'),
            hash('sha256', $correo) => config('acceso.intentos_por_correo'),
        ];
    }
}
