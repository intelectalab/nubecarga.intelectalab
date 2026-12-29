<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Infraestructura\ControlDeIntentos;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Closure;
use Illuminate\Http\Request;

/** Pausa a quien prueba códigos o contraseñas de una persona ya identificada, desde cualquier lugar. */
final class IntentosDeCodigo
{
    public function __construct(private readonly ControlDeIntentos $intentos, private readonly Auditoria $auditoria) {}

    /** @param  Closure(): bool  $comprobar */
    public function exigir(Usuario $usuario, string $campo, string $mensaje, Request $request, Closure $comprobar): void
    {
        $clave = "comprobar:{$usuario->id}";
        $this->rechazarSiHayPausa($clave);
        $permitido = $this->intentos->contar($clave, null);

        if ($permitido && $comprobar()) {
            $this->intentos->limpiar($clave, null);

            return;
        }

        $quedan = $this->intentos->fallo($clave, null);
        $this->auditoria->registrar('SEGUNDO_FACTOR_FALLIDO', 'usuario', $usuario->id, $usuario->id, request: $request);
        $this->rechazarSiHayPausa($clave);
        throw new ErrorDeNegocio('CODIGO_INCORRECTO', $mensaje.' '.($quedan === 1 ? 'Le queda 1 intento.' : "Le quedan {$quedan} intentos."), 422, $campo);
    }

    private function rechazarSiHayPausa(string $clave): void
    {
        $segundos = $this->intentos->pausa($clave, null);
        if ($segundos > 0) {
            $minutos = (int) ceil($segundos / 60);
            throw new ErrorDeNegocio('INGRESO_EN_PAUSA', 'Comprobación en pausa por '.($minutos === 1 ? '1 minuto' : "{$minutos} minutos").'. Hubo demasiados intentos fallidos seguidos. Espere y vuelva a intentar.', 429, cabeceras: ['Retry-After' => $segundos]);
        }
    }
}
