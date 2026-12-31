<?php

namespace App\Modulos\Guias\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Http\Lista;
use App\Modulos\Guias\Aplicacion\ArchivosDeGuia;
use App\Modulos\Guias\Aplicacion\EmisionDeGuias;
use App\Modulos\Guias\Aplicacion\EmisorDeGuias;
use App\Modulos\Guias\Dominio\ArchivoDeGuia;
use App\Modulos\Guias\Dominio\EstadoDeGuia;
use App\Modulos\Guias\Infraestructura\ListaDeGuias;
use App\Modulos\Guias\Infraestructura\Modelos\Guia;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Infraestructura\ListaDeViajes;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** Todas las guías de la empresa: seguimiento, reintentos y descargas. */
final class ListaDeGuiasController
{
    /** Cuántas guías entran en una descarga: cada una se lee del almacenamiento. */
    private const MAXIMO_POR_DESCARGA = 100;

    private const TIPOS = ['REMITENTE' => 'Remitente', 'TRANSPORTISTA' => 'Transportista', 'POR_EVENTO' => 'Por evento'];

    public function __construct(private readonly ListaDeGuias $lista, private readonly ArchivosDeGuia $archivos, private readonly Auditoria $auditoria) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($request->user(), $filtros), $filtros, fn (Guia $g) => [
            'id' => $g->id, 'viaje_id' => $g->viaje_id, 'numero' => $g->nombre(), 'tipo' => self::tipo($g), 'orden' => $g->orden_numero, 'cliente' => $g->cliente_nombre, 'ruta' => $g->ruta_nombre,
            'unidad' => $g->vehiculo_placa ? Placa::mostrar($g->vehiculo_placa) : null, 'carreta' => $g->remolque_placa ? Placa::mostrar($g->remolque_placa) : null,
            'emitida' => $g->evento !== null && $g->numero === null ? null : $g->fecha_emision->toIso8601String(), 'estado' => $g->estado->value, 'por_evento' => $g->evento !== null, 'prueba' => $g->prueba, 'intentos' => $g->intentos,
            'rechazo' => $g->estado === EstadoDeGuia::Rechazada ? "Código {$g->codigo_respuesta_sunat}: {$g->mensaje_sunat}" : null,
        ]);
    }

    public function resumen(Request $request, EmisorDeGuias $emisor): JsonResponse
    {
        $actor = $request->user();
        $viajes = fn () => Viaje::query()->visiblePara($actor)->whereIn('viaje.id', $this->lista->suyas($actor)->select('guia_remision.viaje_id'));

        return $this->datos([
            'de_prueba' => $emisor->esDePrueba(), 'hay_carga_propia' => $viajes()->where('viaje.carga_propia', true)->exists(), 'cifras' => $this->lista->cifras($actor), 'por_atender' => $this->lista->porAtender($actor),
            'clientes' => Cliente::withTrashed()->whereIn('id', $viajes()->select('viaje.cliente_id'))->orderBy('razon_social')->get(['id', 'razon_social'])->map->only(['id', 'razon_social'])->all(),
            'unidades' => Vehiculo::withTrashed()->whereIn('id', $viajes()->select('viaje.vehiculo_id'))->orderBy('placa')->get(['id', 'placa'])->map(fn (Vehiculo $v) => ['id' => $v->id, 'placa' => Placa::mostrar($v->placa)])->all(),
        ]);
    }

    public function exportar(Request $request): BinaryFileResponse
    {
        $actor = $request->user();
        $filas = $this->lista->consulta($actor, $this->filtros($request))->get();
        $this->auditoria->registrar('EXPORTO', 'guia_remision', null, $actor->id, despues: ['filas' => $filas->count()], request: $request);
        $hoy = now('America/Lima');
        $hora = fn ($m) => $m?->setTimezone('America/Lima')->format('d/m/Y H:i');

        return LibroExcel::descargar(
            "guias-de-remision-{$hoy->format('Y-m-d')}.xlsx", 'Guías de remisión',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($filas->count() === 1 ? '1 guía' : "{$filas->count()} guías").'.'.($filas->contains('prueba', true) ? ' Las de prueba no tienen validez.' : ''),
            ['Documento' => 18, 'Tipo' => 34, 'Orden' => 10, 'Cliente' => 38, 'Ruta' => 34, 'Unidad' => 14, 'Carreta' => 14, 'Emitida' => 20, 'Inicio del traslado' => 20, 'Estado' => 16, 'Respuesta' => 50, 'Emitida por' => 26, 'Validez' => 32],
            $filas->map(fn (Guia $g) => [
                $g->nombre() ?? 'Sin número', self::tipo($g), $g->orden_numero, $g->cliente_nombre, $g->ruta_nombre, $g->vehiculo_placa ? Placa::mostrar($g->vehiculo_placa) : null, $g->remolque_placa ? Placa::mostrar($g->remolque_placa) : null,
                $hora($g->evento !== null && $g->numero === null ? null : $g->fecha_emision), $hora($g->fecha_inicio_traslado),
                new Marca($g->evento !== null && $g->estado === EstadoDeGuia::Anulada ? 'No corresponde' : $g->estado->nombre(), match ($g->estado) {
                    EstadoDeGuia::Aceptada => 'ok', EstadoDeGuia::Pendiente, EstadoDeGuia::Borrador => 'alerta', EstadoDeGuia::Rechazada => 'critico', default => 'neutro'
                }),
                $g->estado === EstadoDeGuia::Rechazada ? "{$g->codigo_respuesta_sunat}: {$g->mensaje_sunat}" : $g->motivo_anulacion, $g->autor_nombre, $g->prueba ? 'Prueba, sin validez' : match (true) {
                    $g->evento === null => 'Emitida ante SUNAT', $g->estado === EstadoDeGuia::Aceptada => 'Emitida en SUNAT, anotada aquí', default => null
                },
            ]),
        );
    }

    public function reintentar(Request $request, string $id, EmisionDeGuias $emision): JsonResponse
    {
        $guia = $emision->reintentar($id, $request);

        return $this->datos(['numero' => $guia->nombre(), 'estado' => $guia->estado->value, 'intentos' => $guia->intentos]);
    }

    public function descargar(Request $request, string $id, string $archivo): Response
    {
        $guia = $this->lista->suyas($request->user())->where('tipo', '<>', 'POR_EVENTO')->findOrFail($id);
        $archivo = ArchivoDeGuia::from($archivo);
        $contenido = $this->archivos->contenido($guia, $archivo);
        $this->auditoria->registrar('DESCARGO_GUIA', 'guia_remision', $guia->id, $request->user()->id, despues: ['nombre' => "Orden {$guia->contenido['orden']}", 'guia' => $guia->nombre(), 'archivo' => $archivo->nombre($guia->nombre())], request: $request);

        return new Response($contenido, 200, ['Content-Type' => $archivo->mime(), 'Content-Disposition' => "attachment; filename=\"{$archivo->nombre($guia->nombre())}\"", 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** XML y constancia de las aceptadas que muestra la lista, en un solo archivo comprimido. */
    public function descargarVarias(Request $request): BinaryFileResponse
    {
        $actor = $request->user();
        $guias = $this->lista->consulta($actor, $this->filtros($request))->where('guia_remision.tipo', '<>', 'POR_EVENTO')->where('guia_remision.estado', EstadoDeGuia::Aceptada)->limit(self::MAXIMO_POR_DESCARGA + 1)->get();
        if ($guias->isEmpty()) {
            throw new ErrorDeNegocio('SIN_GUIAS', 'No hay guías aceptadas en lo que muestra la lista. Cambie los filtros.', 409);
        }
        if ($guias->count() > self::MAXIMO_POR_DESCARGA) {
            throw new ErrorDeNegocio('DEMASIADAS_GUIAS', 'Son más de '.self::MAXIMO_POR_DESCARGA.' guías aceptadas. Elija menos días y descárguelas por partes.', 409);
        }
        $ruta = tempnam(sys_get_temp_dir(), 'guias');
        try {
            $zip = new ZipArchive;
            $zip->open($ruta, ZipArchive::OVERWRITE);
            foreach ($guias as $guia) {
                foreach ([ArchivoDeGuia::Xml, ArchivoDeGuia::Cdr] as $a) {
                    $zip->addFromString($a->nombre($guia->nombre()), $this->archivos->contenido($guia, $a));
                }
            }
            $zip->close();
        } catch (\Throwable $e) {
            @unlink($ruta);
            throw $e;
        }
        $this->auditoria->registrar('DESCARGO_GUIA', 'guia_remision', null, $actor->id, despues: ['filas' => $guias->count()], request: $request);

        return (new BinaryFileResponse($ruta, 200, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']))
            ->setContentDisposition('attachment', 'guias-xml-y-cdr-'.now('America/Lima')->format('Y-m-d').'.zip')->deleteFileAfterSend();
    }

    private static function tipo(Guia $g): string
    {
        return self::TIPOS[$g->tipo].($g->evento === null ? '' : ', '.mb_strtolower($g->evento->nombre()));
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeGuias::ORDENES)) + [
            'tipo' => ['nullable', Rule::in(array_keys(self::TIPOS))], 'estado' => ['nullable', Rule::enum(EstadoDeGuia::class)], 'cliente' => ['nullable', $request->query('cliente') === ListaDeViajes::CARGA_PROPIA ? 'string' : 'uuid'], 'unidad' => ['nullable', 'uuid'],
            'desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    private function datos(array $datos): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []]);
    }
}
