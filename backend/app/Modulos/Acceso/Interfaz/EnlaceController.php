<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Modulos\Acceso\Aplicacion\Enlaces;
use App\Modulos\Acceso\Infraestructura\EnviarRecuperacion;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class EnlaceController
{
    private const POR_CORREO = 3;

    public function recuperar(Request $request): JsonResponse
    {
        $correo = Usuario::normalizarCorreo($request->validate(['correo' => ['required', 'string', 'max:254', 'email']])['correo']);

        // Pasado el límite se responde igual, para no revelar nada ni llenar de correos a la persona.
        RateLimiter::attempt('recuperar:'.hash('sha256', $correo), self::POR_CORREO, fn () => EnviarRecuperacion::dispatch($correo), 3600);

        return new JsonResponse(['data' => (object) [], 'meta' => (object) []], 202);
    }

    public function consultar(Request $request, Enlaces $enlaces): JsonResponse
    {
        $enlace = $enlaces->consultar($request->validate(['codigo' => ['required', 'string', 'max:100']])['codigo']);
        $usuario = $enlace->usuario;

        return new JsonResponse(['data' => [
            'tipo' => $enlace->tipo,
            'correo' => $usuario->email,
            'nombre' => $usuario->nombre,
            'empresa' => $usuario->tenant->nombre(),
            'rol' => $usuario->rol->nombre,
        ], 'meta' => (object) []]);
    }

    public function crearClave(Request $request, Enlaces $enlaces): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:100'],
            'clave' => ['required', 'string', 'max:1000'],
        ]);
        $enlaces->crearClave($datos['codigo'], $datos['clave'], $request);

        return new JsonResponse(['data' => (object) [], 'meta' => (object) []]);
    }
}
