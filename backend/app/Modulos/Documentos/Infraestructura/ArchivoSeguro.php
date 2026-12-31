<?php

namespace App\Modulos\Documentos\Infraestructura;

use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Viajes\Infraestructura\Modelos\Evidencia;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Guarda y entrega archivos privados. El tipo se decide por el contenido, nunca por el nombre que trae. */
final class ArchivoSeguro
{
    public const MAXIMO_MB = 10;

    private const TIPOS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(private readonly ContextoTenant $contexto) {}

    /** Qué tiene de malo el archivo, o null si se puede guardar. */
    public static function problema(UploadedFile $archivo): ?string
    {
        if (! $archivo->isValid()) {
            return in_array($archivo->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'El archivo es demasiado grande. El máximo es '.self::MAXIMO_MB.' MB.'
                : 'El archivo no llegó completo. Vuelva a subirlo.';
        }
        $tipo = self::tipo($archivo);

        return match (true) {
            $archivo->getSize() === 0 => 'El archivo está vacío. Elija otro.',
            $archivo->getSize() > self::MAXIMO_MB * 1024 * 1024 => 'El archivo pesa '.number_format($archivo->getSize() / 1024 / 1024, 1).' MB y el máximo es '.self::MAXIMO_MB.' MB.',
            ! isset(self::TIPOS[$tipo]) => 'Solo se aceptan archivos PDF, JPG o PNG. Este es de otro tipo, aunque su nombre diga otra cosa.',
            $tipo !== 'application/pdf' && @getimagesize($archivo->getPathname()) === false => 'La imagen está dañada y no se puede abrir. Suba otra.',
            default => null,
        };
    }

    private static function tipo(UploadedFile $archivo): string
    {
        return (new finfo(FILEINFO_MIME_TYPE))->file($archivo->getPathname()) ?: '';
    }

    /** @return array{nombre_archivo: string, ruta_s3: string, tipo_mime: string, tamano_bytes: int, huella_sha256: string} */
    public function guardar(UploadedFile $archivo): array
    {
        $tipo = self::tipo($archivo);
        // La ruta no lleva nada escrito por la persona.
        $ruta = "{$this->contexto->idObligatorio()}/documentos/".Str::ulid().'.'.self::TIPOS[$tipo];
        $contenido = fopen($archivo->getPathname(), 'rb');
        $guardado = Storage::disk()->put($ruta, $contenido, ['ContentType' => $tipo]);
        if (is_resource($contenido)) {
            fclose($contenido);
        }
        if (! $guardado) {
            throw new ErrorDeNegocio('ARCHIVO_NO_GUARDADO', 'No se pudo guardar el archivo. No se registró ningún cambio: intente de nuevo en unos minutos.', 503);
        }
        $nombre = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', $archivo->getClientOriginalName()) ?: 'documento.'.self::TIPOS[$tipo];

        return [
            'nombre_archivo' => mb_substr($nombre, -150), 'ruta_s3' => $ruta, 'tipo_mime' => $tipo,
            'tamano_bytes' => $archivo->getSize(), 'huella_sha256' => hash_file('sha256', $archivo->getPathname()),
        ];
    }

    /** Solo para un archivo recién subido cuyo registro no se llegó a guardar. */
    public function descartar(string $ruta): void
    {
        Storage::disk()->delete($ruta);
    }

    /** Enlace firmado que deja de funcionar a los 2 minutos. */
    public function enlace(DocumentoAdjunto|Evidencia $documento, string $nombre): string
    {
        return Storage::disk()->temporaryUrl($documento->ruta_s3, now()->addMinutes(2), [
            'ResponseContentType' => $documento->tipo_mime,
            'ResponseContentDisposition' => 'inline; filename="'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii($nombre)), '-').'.'.self::TIPOS[$documento->tipo_mime].'"',
        ]);
    }
}
