<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Guias\Dominio\ArchivoDeGuia;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pide los archivos al emisor, los guarda en el almacenamiento privado y los entrega. Una guía sin aceptar no se imprime ni se entrega. */
final class ArchivosDeGuia
{
    private const NO_ESTA = 'El archivo todavía no está disponible. La guía sigue aceptada: vuelva a intentar en unos minutos.';

    public function __construct(private readonly EmisorDeGuias $emisor) {}

    /** Se puede repetir: lo que ya está guardado no se toca. */
    public function guardar(string $guiaId): Guia
    {
        $guia = Guia::findOrFail($guiaId);
        $faltan = array_filter(ArchivoDeGuia::cases(), fn (ArchivoDeGuia $a) => $guia->{$a->columna()} === null);
        // Una guía de prueba nunca se le pide al emisor de verdad, ni al revés.
        if ($faltan === [] || $guia->estado !== EstadoDeGuia::Aceptada || $guia->prueba !== $this->emisor->esDePrueba()) {
            return $guia;
        }
        $recibidos = $this->emisor->archivos($guia);
        $rutas = [];
        foreach ($faltan as $a) {
            $ruta = "{$guia->tenant_id}/guias/{$guia->id}/".$a->nombre($guia->nombre());
            if (($recibidos[$a->value] ?? null) !== null && Storage::disk()->put($ruta, $recibidos[$a->value], ['ContentType' => $a->mime()])) {
                $rutas[$a->columna()] = $ruta;
            }
        }

        return DB::transaction(function () use ($guiaId, $rutas): Guia {
            $guia = Guia::lockForUpdate()->findOrFail($guiaId);
            // Mientras tanto pudo guardarlos otro intento, o anularse la guía.
            $guia->forceFill($guia->estado === EstadoDeGuia::Aceptada ? array_filter($rutas, fn (string $columna) => $guia->{$columna} === null, ARRAY_FILTER_USE_KEY) : [])->save();

            return $guia;
        });
    }

    public function contenido(Guia $guia, ArchivoDeGuia $archivo): string
    {
        if ($guia->estado !== EstadoDeGuia::Aceptada) {
            throw new ErrorDeNegocio('GUIA_SIN_ACEPTAR', "La guía está en «{$guia->estado->nombre()}». Solo se descarga e imprime una guía aceptada.", 409);
        }
        try {
            $guia = $guia->{$archivo->columna()} === null ? $this->guardar($guia->id) : $guia;
        } catch (EmisorNoResponde) {
            throw new ErrorDeNegocio('ARCHIVO_NO_DISPONIBLE', self::NO_ESTA, 503);
        }
        $ruta = $guia->{$archivo->columna()};

        return ($ruta === null ? null : Storage::disk()->get($ruta)) ?? throw new ErrorDeNegocio('ARCHIVO_NO_DISPONIBLE', self::NO_ESTA, 503);
    }
}
