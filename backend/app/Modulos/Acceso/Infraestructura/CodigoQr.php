<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Modulos\Acceso\Dominio\CodigoTemporal;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** El dibujo que escanea la app autenticadora, listo para mostrarse sin guardarse en ningún archivo. */
final class CodigoQr
{
    public static function imagen(#[\SensitiveParameter] string $secreto, string $correo, string $emisor = 'NubeCarga'): string
    {
        $dibujo = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))
            ->writeString(CodigoTemporal::direccion($secreto, $correo, $emisor));

        return 'data:image/svg+xml;base64,'.base64_encode($dibujo);
    }
}
