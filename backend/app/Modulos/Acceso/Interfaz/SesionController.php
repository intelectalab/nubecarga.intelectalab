<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\RespuestaDeError;
use App\Modulos\Acceso\Aplicacion\CodigosDeSesion;
use App\Modulos\Acceso\Aplicacion\Ingresar;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Aplicacion\ResultadoDeRenovacion;
use App\Modulos\Acceso\Aplicacion\SegundosFactores;
use App\Modulos\Acceso\Aplicacion\Sesiones;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class SesionController
{
    public const ACCESO = 'nubecarga_acceso';

    /** Contraseña correcta a la espera del segundo factor. */
    public const PENDIENTE = 'nubecarga_ingreso';

    public const REFRESCO = 'nubecarga_refresco';

    public function __construct(private readonly Sesiones $sesiones) {}

    public function ingresar(Request $request, Ingresar $ingresar): JsonResponse
    {
        $datos = $request->validate([
            'correo' => ['required', 'string', 'max:254', 'email'],
            'clave' => ['required', 'string', 'max:1000'],
        ]);

        $resultado = $ingresar->ejecutar($datos['correo'], $datos['clave'], $request);
        if ($resultado instanceof CodigosDeSesion) {
            return $this->conCodigos($resultado);
        }

        return (new JsonResponse(['data' => ['falta_segundo_factor' => true], 'meta' => (object) []]))
            ->withCookie($this->cookie(self::PENDIENTE, $resultado->codigo, now()->addMinutes(config('acceso.segundo_factor_minutos'))->getTimestamp()));
    }

    public function segundoFactor(Request $request, SegundosFactores $factores): JsonResponse
    {
        $codigo = $request->validate(['codigo' => ['required', 'string', 'max:40']])['codigo'];
        $pendiente = $request->cookie(self::PENDIENTE);

        return $this->conCodigos($factores->completarIngreso(is_string($pendiente) ? $pendiente : '', $codigo, $request))
            ->withCookie($this->cookie(self::PENDIENTE, '', 1));
    }

    public function renovar(Request $request): JsonResponse
    {
        $refresco = $request->cookie(self::REFRESCO);
        $resultado = is_string($refresco) ? $this->sesiones->renovar($refresco, $request) : ResultadoDeRenovacion::Rechazada;

        return match (true) {
            $resultado instanceof CodigosDeSesion => $this->conCodigos($resultado),
            $resultado === ResultadoDeRenovacion::YaRenovada => throw new ErrorDeNegocio('SESION_YA_RENOVADA', 'La sesión se acaba de renovar en otra pestaña. Vuelva a intentar.', 409),
            default => $this->sinCodigos(RespuestaDeError::crear('SESION_REQUERIDA', 'Su sesión venció. Vuelva a ingresar.', null, 401)),
        };
    }

    public function actual(Request $request, Permisos $permisos): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return new JsonResponse(['data' => [
            'usuario' => [
                'id' => $usuario->id,
                'nombre' => $usuario->nombre,
                'correo' => $usuario->email,
                'rol' => ['codigo' => $usuario->rol->codigo, 'nombre' => $usuario->rol->nombre],
                'todas_las_sucursales' => $usuario->todas_las_sucursales,
                'sucursales' => $usuario->sucursales()->orderBy('nombre')->pluck('nombre'),
            ],
            'permisos' => $permisos->de($usuario),
            'empresa' => ['nombre' => $usuario->tenant->nombre(), 'ruc' => $usuario->tenant->ruc],
        ], 'meta' => (object) []]);
    }

    public function salir(Request $request): JsonResponse
    {
        $this->sesiones->cerrar($request->attributes->get('sesion'), $request);

        return $this->sinCodigos(new JsonResponse(['data' => (object) [], 'meta' => (object) []]));
    }

    private function conCodigos(CodigosDeSesion $codigos): JsonResponse
    {
        return (new JsonResponse(['data' => (object) [], 'meta' => (object) []]))
            ->withCookie($this->cookie(self::ACCESO, $codigos->acceso, now()->addMinutes(config('acceso.acceso_minutos'))->getTimestamp()))
            ->withCookie($this->cookie(self::REFRESCO, $codigos->refresco, $codigos->vence->getTimestamp()));
    }

    private function sinCodigos(JsonResponse $respuesta): JsonResponse
    {
        return $respuesta->withCookie($this->cookie(self::ACCESO, '', 1))->withCookie($this->cookie(self::REFRESCO, '', 1));
    }

    /** El código de la página no puede leerlas y otros sitios no pueden usarlas. */
    private function cookie(string $nombre, #[\SensitiveParameter] string $valor, int $vence): Cookie
    {
        $ruta = $nombre !== self::ACCESO ? '/api/v1/sesiones' : '/api/v1';

        return new Cookie($nombre, $valor, $vence, $ruta, null, config('acceso.cookie_segura'), true, false, Cookie::SAMESITE_STRICT);
    }
}
