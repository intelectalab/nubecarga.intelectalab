<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Modulos\Acceso\Aplicacion\SegundosFactores;
use App\Modulos\Acceso\Dominio\CodigoTemporal;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lo que cada persona maneja de su propia cuenta. */
final class MiCuentaController
{
    public function __construct(private readonly SegundosFactores $factores) {}

    public function ver(Request $request): JsonResponse
    {
        $factor = $this->factores->activo($request->user());

        return $this->datos([
            'activo' => $factor !== null,
            'desde' => $factor?->confirmado_en->toIso8601String(),
            'respaldos' => $factor?->respaldos()->whereNull('usado_en')->count() ?? 0,
        ]);
    }

    public function empezar(Request $request): JsonResponse
    {
        $clave = $request->validate(['clave' => ['required', 'string', 'max:1000']])['clave'];
        $secreto = $this->factores->empezar($request->user(), $clave, $request)->secreto;
        $dibujo = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))
            ->writeString(CodigoTemporal::direccion($secreto, $request->user()->email));

        return $this->datos(['secreto' => $secreto, 'imagen' => 'data:image/svg+xml;base64,'.base64_encode($dibujo)], 201);
    }

    public function confirmar(Request $request): JsonResponse
    {
        return $this->datos(['respaldos' => $this->factores->confirmar($request->user(), $request->attributes->get('sesion'), $this->codigo($request), $request)]);
    }

    public function renovarRespaldos(Request $request): JsonResponse
    {
        return $this->datos(['respaldos' => $this->factores->renovarRespaldos($request->user(), $this->codigo($request), $request)]);
    }

    public function desactivar(Request $request): JsonResponse
    {
        $this->factores->desactivar($request->user(), $this->codigo($request), $request);

        return $this->datos(['activo' => false]);
    }

    private function codigo(Request $request): string
    {
        return $request->validate(['codigo' => ['required', 'string', 'max:40']])['codigo'];
    }

    private function datos(array $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado, ['Cache-Control' => 'no-store, private']);
    }
}
