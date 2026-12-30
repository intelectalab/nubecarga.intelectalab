<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Modulos\Acceso\Infraestructura\CodigoQr;
use App\Modulos\Superadmin\Aplicacion\Cuentas;
use App\Modulos\Superadmin\Aplicacion\Ingreso;
use App\Modulos\Superadmin\Dominio\RolDelEquipo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class SesionController
{
    public const COOKIE = 'nubecarga_superadmin';

    /** Contraseña correcta a la espera del código. */
    public const PENDIENTE = 'nubecarga_superadmin_ingreso';

    public function __construct(private readonly Ingreso $ingreso, private readonly Cuentas $cuentas) {}

    public function comprobarClave(Request $request): JsonResponse
    {
        $datos = $request->validate(['correo' => ['required', 'string', 'max:254', 'email'], 'clave' => ['required', 'string', 'max:1000']]);
        $pendiente = $this->ingreso->comprobarClave($datos['correo'], $datos['clave'], $request);

        return $this->responder()->withCookie($this->cookie(self::PENDIENTE, $pendiente, now()->addMinutes(config('acceso.segundo_factor_minutos'))->getTimestamp()));
    }

    public function comprobarCodigo(Request $request): JsonResponse
    {
        $codigo = $request->validate(['codigo' => ['required', 'string', 'max:20']])['codigo'];
        $pendiente = $request->cookie(self::PENDIENTE);
        $sesion = $this->ingreso->comprobarCodigo(is_string($pendiente) ? $pendiente : '', $codigo, $request);

        return $this->responder()
            ->withCookie($this->cookie(self::COOKIE, $sesion, now()->addHours(config('superadmin.sesion_horas'))->getTimestamp()))
            ->withCookie($this->cookie(self::PENDIENTE, '', 1));
    }

    public function actual(Request $request): JsonResponse
    {
        $yo = $request->attributes->get('superadmin');

        return $this->responder(['id' => $yo->id, 'nombre' => $yo->nombre, 'correo' => $yo->email, 'administra' => $yo->rol === RolDelEquipo::Administrador]);
    }

    public function salir(Request $request): JsonResponse
    {
        $this->ingreso->salir($request->attributes->get('superadmin_sesion'), $request);

        return $this->responder()->withCookie($this->cookie(self::COOKIE, '', 1));
    }

    public function consultarActivacion(Request $request): JsonResponse
    {
        $cuenta = $this->cuentas->porActivar($request->validate(['enlace' => ['required', 'string', 'max:100']])['enlace']);

        return $this->responder([
            'nombre' => $cuenta->nombre,
            'correo' => $cuenta->email,
            'secreto' => $cuenta->secreto,
            'imagen' => CodigoQr::imagen($cuenta->secreto, $cuenta->email, 'NubeCarga superadmin'),
        ]);
    }

    public function activar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'enlace' => ['required', 'string', 'max:100'],
            'clave' => ['required', 'string', 'max:1000'],
            'codigo' => ['required', 'string', 'max:20'],
        ]);
        $this->cuentas->activar($datos['enlace'], $datos['clave'], $datos['codigo'], $request);

        return $this->responder();
    }

    private function responder(array $datos = []): JsonResponse
    {
        return new JsonResponse(['data' => (object) $datos, 'meta' => (object) []], 200, ['Cache-Control' => 'no-store, private']);
    }

    /** El código de la página no puede leerla, otros sitios no pueden usarla y solo viaja a las direcciones del superadmin. */
    private function cookie(string $nombre, #[\SensitiveParameter] string $valor, int $vence): Cookie
    {
        return new Cookie($nombre, $valor, $vence, '/api/v1/superadmin', null, config('acceso.cookie_segura'), true, false, Cookie::SAMESITE_STRICT);
    }
}
