<?php

namespace App\Modulos\Documentos\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Modulos\Acceso\Interfaz\ExigirPermiso;
use App\Modulos\Documentos\Aplicacion\GestionDeDocumentos;
use App\Modulos\Documentos\Dominio\CategoriaDeLicencia;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Documentos\Infraestructura\ArchivoSeguro;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

final class DocumentoController
{
    private const NOMBRES = ['tipo' => 'el tipo de documento', 'numero' => 'el número', 'categoria' => 'la categoría', 'fecha_emision' => 'la fecha de emisión', 'fecha_vencimiento' => 'la fecha de vencimiento', 'archivo' => 'el archivo'];

    public function __construct(private readonly GestionDeDocumentos $gestion, private readonly ExigirPermiso $permiso) {}

    public function deUnidad(string $id): JsonResponse
    {
        return $this->listar($this->gestion->titular('unidad', $id));
    }

    public function deConductor(string $id): JsonResponse
    {
        return $this->listar($this->gestion->titular('conductor', $id));
    }

    public function subirAUnidad(Request $request, string $id): JsonResponse
    {
        return $this->subir($request, $this->gestion->titular('unidad', $id));
    }

    public function subirAConductor(Request $request, string $id): JsonResponse
    {
        return $this->subir($request, $this->gestion->titular('conductor', $id));
    }

    /** Cada documento que debe tener, con el que está en uso si ya se subió, y el historial. */
    private function listar(Vehiculo|Remolque|Conductor $titular): JsonResponse
    {
        $todos = DocumentoAdjunto::with('autor')->where('entidad_id', $titular->id)->orderByDesc('created_at')->orderByDesc('id')->get();
        $tipos = $this->tipos($titular);

        return $this->datos([
            'documentos' => array_map(fn (TipoDeDocumento $t) => [
                'tipo' => $t->value, 'nombre' => $t->nombre(), 'vence' => $t->vence(),
                'en_uso' => ($d = $todos->first(fn (DocumentoAdjunto $d) => $d->tipo === $t && $d->archivado_en === null)) ? $this->fila($d) : null,
            ], $tipos),
            'historial' => $todos->whereNotNull('archivado_en')->sortByDesc('archivado_en')->map($this->fila(...))->values()->all(),
        ]);
    }

    private function subir(Request $request, Vehiculo|Remolque|Conductor $titular): JsonResponse
    {
        $tipos = array_column($this->tipos($titular), 'value');
        $request->validate(['tipo' => ['bail', 'required', 'string', Rule::in($tipos)]], attributes: self::NOMBRES);
        $tipo = TipoDeDocumento::from($request->input('tipo'));
        $datos = $this->recibir($request, $tipo, $this->reglaDelArchivo());

        return $this->datos(['id' => $this->gestion->subir($titular, ['tipo' => $tipo->value] + $datos, $request->file('archivo'), $request)->id], 201);
    }

    /** Una sola póliza para los conductores marcados. */
    public function subirSctr(Request $request): JsonResponse
    {
        $conductores = array_values($request->validate([
            'conductores' => ['bail', 'required', 'array', 'max:500'],
            'conductores.*' => ['bail', 'required', 'uuid', 'distinct:ignore_case'],
        ], [
            'conductores.required' => 'Marque al menos un conductor.',
            'conductores.max' => 'Marque como máximo 500 conductores por vez.',
            'conductores.*' => 'La lista de conductores no es válida. Cierre esta ventana y ábrala de nuevo.',
        ])['conductores']);
        $datos = $this->recibir($request, TipoDeDocumento::Sctr, $this->reglaDelArchivo());

        return $this->datos(['conductores' => $this->gestion->subirSctr($conductores, $datos, $request->file('archivo'), $request)], 201);
    }

    private function reglaDelArchivo(): array
    {
        return ['archivo' => ['bail', 'required', function (string $campo, mixed $valor, Closure $falla): void {
            $problema = $valor instanceof UploadedFile ? ArchivoSeguro::problema($valor) : 'Elija el archivo que quiere subir.';
            if ($problema !== null) {
                $falla($problema);
            }
        }]];
    }

    public function corregir(Request $request, string $id): JsonResponse
    {
        $this->gestion->corregir($id, $this->recibir($request, $this->permitido($request, $id, true)->tipo), $request);

        return $this->datos((object) []);
    }

    public function retirar(Request $request, string $id): JsonResponse
    {
        $this->permitido($request, $id, true);
        $this->gestion->retirar($id, $request);

        return $this->datos((object) []);
    }

    public function enlace(Request $request, string $id, ArchivoSeguro $archivos, Auditoria $auditoria): JsonResponse
    {
        $d = $this->permitido($request, $id);
        $de = GestionDeDocumentos::nombreDe($this->gestion->titular($d->entidad, $d->entidad_id));
        if ($d->entidad === 'conductor') {
            // Datos personales: queda quién abrió el archivo (doc 04).
            $auditoria->registrar('ABRIO_DOCUMENTO', 'documento_adjunto', $d->id, $request->user()->id, despues: ['documento' => $d->tipo->value, 'conductor' => $de, 'numero' => $d->numero], request: $request);
        }

        return $this->datos(['url' => $archivos->enlace($d, "{$d->tipo->value}-{$de}")]);
    }

    /** El permiso depende de si el documento es de una unidad o de un conductor. */
    private function permitido(Request $request, string $id, bool $cambia = false): DocumentoAdjunto
    {
        $d = DocumentoAdjunto::findOrFail($id);
        $this->permiso->comprobar($request, $d->entidad === 'conductor' ? 'GESTIONAR_CONDUCTORES' : ($cambia ? 'GESTIONAR_UNIDADES' : 'VER_UNIDADES'));

        return $d;
    }

    /** @return list<TipoDeDocumento> */
    private function tipos(Vehiculo|Remolque|Conductor $titular): array
    {
        return $titular instanceof Conductor ? TipoDeDocumento::deConductor() : TipoDeDocumento::de(TipoDeUnidad::from($titular->tipo));
    }

    /** @return array{numero: string, categoria: ?string, fecha_emision: ?string, fecha_vencimiento: ?string} */
    private function recibir(Request $request, TipoDeDocumento $tipo, array $mas = []): array
    {
        $fecha = [$tipo->vence() ? 'required' : 'nullable', 'string', 'date_format:Y-m-d'];
        $datos = $request->validate([
            'numero' => ['required', 'string', 'max:60'],
            'categoria' => $tipo === TipoDeDocumento::Licencia ? ['required', Rule::enum(CategoriaDeLicencia::class)] : ['prohibited'],
            'fecha_emision' => ['bail', ...$fecha, 'after:1950-01-01', 'before_or_equal:'.now('America/Lima')->toDateString()],
            'fecha_vencimiento' => $tipo->vence() ? ['bail', ...$fecha, 'before:2100-01-01', 'after:fecha_emision'] : ['prohibited'],
        ] + $mas, [
            'date_format' => ':Attribute no es una fecha válida.',
            'fecha_emision.after' => 'Revise el año de la fecha de emisión.',
            'fecha_emision.before_or_equal' => 'La fecha de emisión no puede ser después de hoy.',
            'fecha_vencimiento.before' => 'Revise el año de la fecha de vencimiento.',
            'fecha_vencimiento.after' => 'El vencimiento debe ser después de la emisión.',
            'categoria.prohibited' => 'Este documento no lleva categoría.',
            'fecha_vencimiento.prohibited' => 'Este documento no tiene fecha de vencimiento.',
        ], self::NOMBRES);

        return [
            'numero' => preg_replace('/\s+/u', ' ', trim($tipo === TipoDeDocumento::Licencia ? mb_strtoupper($datos['numero']) : $datos['numero'])),
            'categoria' => $datos['categoria'] ?? null,
            'fecha_emision' => $datos['fecha_emision'] ?? null, 'fecha_vencimiento' => $datos['fecha_vencimiento'] ?? null,
        ];
    }

    private function fila(DocumentoAdjunto $d): array
    {
        return [
            'id' => $d->id, 'tipo' => $d->tipo->value, 'nombre' => $d->tipo->nombre(), 'categoria' => $d->categoria, 'numero' => $d->numero,
            'fecha_emision' => $d->fecha_emision?->toDateString(), 'fecha_vencimiento' => $d->fecha_vencimiento?->toDateString(),
            'dias' => $d->diasQueFaltan(), 'estado' => $d->estadoDeVencimiento()->value,
            'cubre' => $d->tipo === TipoDeDocumento::Sctr && $d->archivado_en === null ? $this->gestion->cubre($d) : 1,
            'archivo' => $d->nombre_archivo, 'tamano_bytes' => $d->tamano_bytes,
            'subido' => $d->created_at->toIso8601String(), 'subido_por' => $d->autor?->nombre ?? 'Otra persona',
            'archivado' => $d->archivado_en?->toIso8601String(), 'motivo' => $d->archivado_motivo,
        ];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
