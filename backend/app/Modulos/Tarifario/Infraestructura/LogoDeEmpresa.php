<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** El logo que sale en los documentos. Se guarda siempre una copia nueva y pequeña, nunca el archivo recibido. */
final class LogoDeEmpresa
{
    public const MAXIMO_MB = 2;

    private const LADO_MAXIMO = 4000;

    public function __construct(private readonly ContextoTenant $contexto) {}

    public static function problema(UploadedFile $archivo): ?string
    {
        if (! $archivo->isValid() || $archivo->getSize() > self::MAXIMO_MB * 1024 * 1024) {
            return in_array($archivo->getError(), [UPLOAD_ERR_OK, UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'El logo es demasiado grande. El máximo es '.self::MAXIMO_MB.' MB.'
                : 'El logo no llegó completo. Vuelva a subirlo.';
        }
        // El tipo y las medidas salen del contenido, no del nombre.
        $medidas = @getimagesize($archivo->getPathname());

        return match (true) {
            $medidas === false || ! in_array($medidas[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) => 'El logo debe ser una imagen PNG o JPG.',
            // Una imagen pequeña en peso puede ocupar mucha memoria al abrirse.
            $medidas[0] > self::LADO_MAXIMO || $medidas[1] > self::LADO_MAXIMO => "El logo mide {$medidas[0]} × {$medidas[1]} puntos y el máximo es ".self::LADO_MAXIMO.' por lado. Suba uno más pequeño.',
            default => null,
        };
    }

    /** @return string dónde quedó */
    public function guardar(UploadedFile $archivo): string
    {
        $original = @imagecreatefromstring((string) file_get_contents($archivo->getPathname()))
            ?: throw new ErrorDeNegocio('LOGO_DANADO', 'La imagen está dañada y no se puede abrir. Suba otra.', 422, 'logo');
        // Alcanza para imprimirlo nítido.
        $escala = min(1, 600 / imagesx($original), 300 / imagesy($original));
        [$ancho, $alto] = [max(1, (int) round(imagesx($original) * $escala)), max(1, (int) round(imagesy($original) * $escala))];
        $copia = imagecreatetruecolor($ancho, $alto);
        // Sobre blanco, como el papel: así un PNG transparente se ve igual en el PDF.
        imagefill($copia, 0, 0, (int) imagecolorallocate($copia, 255, 255, 255));
        imagecopyresampled($copia, $original, 0, 0, 0, 0, $ancho, $alto, imagesx($original), imagesy($original));
        ob_start();
        imagepng($copia, null, 9);
        $png = (string) ob_get_clean();

        $ruta = "{$this->contexto->idObligatorio()}/logos/".Str::ulid().'.png';
        if (! Storage::disk()->put($ruta, $png, ['ContentType' => 'image/png'])) {
            throw new ErrorDeNegocio('ARCHIVO_NO_GUARDADO', 'No se pudo guardar el logo. No se registró ningún cambio: intente de nuevo en unos minutos.', 503);
        }

        return $ruta;
    }

    /** Para un logo recién subido cuyos datos no se llegaron a guardar. */
    public function descartar(string $ruta): void
    {
        Storage::disk()->delete($ruta);
    }

    /** Incrustado, para no depender de enlaces. Null si no hay o si el archivo no se puede leer. */
    public function incrustado(?string $ruta): ?string
    {
        // Solo los de esta empresa, venga de donde venga la ruta.
        $png = $ruta === null || ! str_starts_with($ruta, "{$this->contexto->idObligatorio()}/logos/") ? null : Storage::disk()->get($ruta);

        return $png === null ? null : 'data:image/png;base64,'.base64_encode($png);
    }
}
