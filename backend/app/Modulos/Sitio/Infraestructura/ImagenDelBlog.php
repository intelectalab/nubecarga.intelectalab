<?php

namespace App\Modulos\Sitio\Infraestructura;

use App\Compartido\Http\ErrorDeNegocio;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** La foto se vuelve a dibujar: se recorta a un tamaño único y pierde sus datos ocultos, como el lugar donde se tomó. */
final class ImagenDelBlog
{
    public const MAXIMO_MB = 8;

    private const ANCHO = 1200;

    private const ALTO = 630;

    private const CARPETA = 'sitio/blog/';

    public static function guardar(UploadedFile $archivo): string
    {
        $falla = fn (string $m) => throw new ErrorDeNegocio('IMAGEN_NO_VALIDA', $m, 422, 'imagen');
        if (! $archivo->isValid() || $archivo->getSize() > self::MAXIMO_MB * 1024 * 1024) {
            $falla('La imagen no llegó completa o pesa más de '.self::MAXIMO_MB.' MB.');
        }
        $ruta = $archivo->getPathname();
        $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
        if (! in_array($tipo, ['image/jpeg', 'image/png'], true)) {
            $falla('Solo se aceptan imágenes JPG o PNG.');
        }
        [$ancho, $alto] = @getimagesize($ruta) ?: [0, 0];
        // Abrir una imagen enorme agota la memoria del servidor, aunque el archivo pese poco.
        if ($ancho * $alto > 40_000_000) {
            $falla("La imagen mide {$ancho} × {$alto} y es demasiado grande. Use una de hasta 40 megapíxeles.");
        }
        if ($ancho < 600 || $alto < 315) {
            $falla($ancho === 0 ? 'La imagen está dañada. Suba otra.' : "La imagen mide {$ancho} × {$alto} y se vería borrosa. Use una de al menos 600 × 315.");
        }
        ini_set('memory_limit', '512M');
        $original = @($tipo === 'image/png' ? imagecreatefrompng($ruta) : imagecreatefromjpeg($ruta)) ?: $falla('La imagen está dañada. Suba otra.');
        if ($tipo === 'image/jpeg') {
            $giro = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($ruta)['Orientation'] ?? 1] ?? 0;
            $original = $giro === 0 ? $original : imagerotate($original, $giro, 0);
            [$ancho, $alto] = [imagesx($original), imagesy($original)];
        }

        $escala = min($ancho / self::ANCHO, $alto / self::ALTO);
        [$w, $h] = [(int) (self::ANCHO * $escala), (int) (self::ALTO * $escala)];
        $final = imagecreatetruecolor(self::ANCHO, self::ALTO);
        imagefill($final, 0, 0, imagecolorallocate($final, 255, 255, 255));
        imagecopyresampled($final, $original, 0, 0, intdiv($ancho - $w, 2), intdiv($alto - $h, 2), self::ANCHO, self::ALTO, $w, $h);
        ob_start();
        imagejpeg($final, null, 82);
        $nombre = strtolower((string) Str::ulid()).'.jpg';
        if (! Storage::disk()->put(self::CARPETA.$nombre, ob_get_clean(), ['ContentType' => 'image/jpeg'])) {
            throw new ErrorDeNegocio('ARCHIVO_NO_GUARDADO', 'No se pudo guardar la imagen. Intente de nuevo en unos minutos.', 503);
        }

        return $nombre;
    }

    public static function leer(string $nombre): ?string
    {
        return Storage::disk()->get(self::CARPETA.$nombre);
    }
}
