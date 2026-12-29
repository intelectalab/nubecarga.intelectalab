<?php

namespace App\Compartido\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Todo error de la API sale como { error: { codigo, mensaje, campo } } (doc 18). */
final class RespuestaDeError
{
    private const MENSAJES = [
        400 => ['PETICION_INVALIDA', 'La petición no se pudo entender. Revisa los datos enviados.'],
        401 => ['SESION_REQUERIDA', 'Tu sesión no está iniciada o ya venció. Vuelve a ingresar.'],
        403 => ['SIN_PERMISO', 'No tienes permiso para hacer esto. Pídelo al administrador de tu empresa.'],
        404 => ['NO_ENCONTRADO', 'No encontramos lo que buscas. Puede que ya no exista.'],
        405 => ['METODO_NO_PERMITIDO', 'Esta acción no está disponible en esta dirección.'],
        413 => ['ARCHIVO_MUY_GRANDE', 'Lo que enviaste supera el tamaño permitido.'],
        429 => ['DEMASIADAS_PETICIONES', 'Hiciste demasiados intentos seguidos. Espera un momento y vuelve a probar.'],
        503 => ['SERVICIO_NO_DISPONIBLE', 'El servicio no está disponible en este momento. Intenta de nuevo en unos minutos.'],
    ];

    public static function desde(Throwable $e): ?JsonResponse
    {
        if ($e instanceof HttpResponseException) {
            return null;
        }

        if ($e instanceof ValidationException) {
            $campo = array_key_first($e->errors());

            return self::crear('DATOS_INVALIDOS', $e->errors()[$campo][0] ?? $e->getMessage(), $campo, $e->status);
        }

        $estado = match (true) {
            $e instanceof AuthenticationException => 401,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
        [$codigo, $mensaje] = self::MENSAJES[$estado]
            ?? ['ERROR_INTERNO', 'Ocurrió un error de nuestro lado y ya quedó registrado. Intenta de nuevo.'];

        // El detalle técnico va solo al registro, nunca en la respuesta.
        return self::crear($codigo, $mensaje, null, $estado, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
    }

    /** @param array<string, string> $cabeceras */
    public static function crear(string $codigo, string $mensaje, ?string $campo = null, int $estado = 422, array $cabeceras = []): JsonResponse
    {
        return new JsonResponse(
            ['error' => ['codigo' => $codigo, 'mensaje' => $mensaje, 'campo' => $campo]],
            $estado,
            $cabeceras,
        );
    }
}
