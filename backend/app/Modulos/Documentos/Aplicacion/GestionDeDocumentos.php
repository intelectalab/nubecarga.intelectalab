<?php

namespace App\Modulos\Documentos\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Documentos\Infraestructura\ArchivoSeguro;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Maestros\Aplicacion\GestionDeUnidades;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Subir, renovar, corregir y retirar documentos de una unidad o un conductor (docs 06, 41 y 45). Nada se borra: lo anterior se archiva. */
final class GestionDeDocumentos
{
    public function __construct(private readonly Auditoria $auditoria, private readonly GestionDeUnidades $unidades, private readonly ArchivoSeguro $archivos) {}

    /** De quién es el documento: una unidad o un conductor de esta empresa. */
    public function titular(string $entidad, string $id, bool $bloquear = false): Vehiculo|Remolque|Conductor
    {
        return $entidad === 'conductor'
            ? Conductor::query()->when($bloquear, fn ($c) => $c->lockForUpdate())->findOrFail($id)
            : $this->unidades->buscar($id, $bloquear);
    }

    public static function nombreDe(Vehiculo|Remolque|Conductor $titular): string
    {
        return $titular instanceof Conductor ? $titular->nombreCompleto() : Placa::mostrar($titular->placa);
    }

    /** @param array{tipo: string, numero: string, categoria: ?string, fecha_emision: ?string, fecha_vencimiento: ?string} $datos ya validados */
    public function subir(Vehiculo|Remolque|Conductor $de, array $datos, UploadedFile $archivo, Request $request): DocumentoAdjunto
    {
        return $this->guardar(fn () => [$this->titular($de->getTable(), $de->id, true)], $datos, $archivo, $request)[0];
    }

    /**
     * Una póliza de SCTR para varios conductores: se guarda para todos o para ninguno.
     *
     * @param  list<string>  $ids  sin repetir
     * @param  array{numero: string, categoria: ?string, fecha_emision: ?string, fecha_vencimiento: ?string}  $datos  ya validados
     * @return int a cuántos cubre
     */
    public function subirSctr(array $ids, array $datos, UploadedFile $archivo, Request $request): int
    {
        return count($this->guardar(function () use ($ids, $datos): array {
            // Siempre en el mismo orden: dos pólizas a la vez no se traban entre sí.
            $conductores = Conductor::whereIn('id', $ids)->where('estado', 'ACTIVO')->orderBy('id')->lockForUpdate()->get();
            if ($conductores->count() !== count($ids)) {
                throw new ErrorDeNegocio('CONDUCTORES_CAMBIARON', 'Alguno de los conductores marcados ya no está activo. No se guardó nada: cierre esta ventana, ábrala de nuevo y vuelva a marcarlos.', 422, 'conductores');
            }
            $this->comprobarQueNingunoVenceDespues($conductores, $datos['fecha_vencimiento']);

            return $conductores->all();
        }, ['tipo' => TipoDeDocumento::Sctr->value] + $datos, $archivo, $request));
    }

    /**
     * @param  Closure(): list<Vehiculo|Remolque|Conductor>  $bloquear  bloquear a los titulares evita que dos personas renueven lo mismo a la vez
     * @return list<DocumentoAdjunto>
     */
    private function guardar(Closure $bloquear, array $datos, UploadedFile $archivo, Request $request): array
    {
        $guardado = $this->archivos->guardar($archivo);
        try {
            return DB::transaction(fn (): array => array_map(function (Vehiculo|Remolque|Conductor $titular) use ($datos, $guardado, $request): DocumentoAdjunto {
                $anterior = DocumentoAdjunto::where('entidad_id', $titular->id)->where('tipo', $datos['tipo'])->whereNull('archivado_en')->first();
                $this->comprobarQueRenueva($anterior, $datos['fecha_vencimiento']);
                $anterior?->forceFill(['archivado_en' => now(), 'archivado_motivo' => 'RENOVADO'])->save();

                $nuevo = DocumentoAdjunto::create($datos + $guardado + ['entidad' => $titular->getTable(), 'entidad_id' => $titular->id, 'subido_por' => $request->user()->id]);
                $this->registrar($anterior === null ? 'SUBIO_DOCUMENTO' : 'RENOVO_DOCUMENTO', $nuevo, $anterior === null ? null : $this->foto($anterior, $titular), $this->foto($nuevo, $titular), $request);

                return $nuevo;
            }, $bloquear()));
        } catch (Throwable $e) {
            $this->archivos->descartar($guardado['ruta_s3']);
            throw $e;
        }
    }

    /**
     * Una póliza compartida es un solo documento: se corrige para todos los que cubre.
     *
     * @param  array{numero: string, categoria: ?string, fecha_emision: ?string, fecha_vencimiento: ?string}  $datos  ya validados
     */
    public function corregir(string $id, array $datos, Request $request): void
    {
        DB::transaction(function () use ($id, $datos, $request): void {
            $ruta = DocumentoAdjunto::findOrFail($id)->ruta_s3;
            Conductor::whereIn('id', $this->conElMismoArchivo($ruta)->where('entidad', 'conductor')->select('entidad_id'))->orderBy('id')->lockForUpdate()->get();
            $this->enUso($id);
            foreach ($this->conElMismoArchivo($ruta)->orderBy('id')->lockForUpdate()->get() as $documento) {
                $titular = $this->titular($documento->entidad, $documento->entidad_id);
                $antes = $this->foto($documento, $titular);
                $documento->update($datos);
                if ($antes !== $this->foto($documento, $titular)) {
                    $this->registrar('MODIFICO', $documento, $antes, $this->foto($documento, $titular), $request);
                }
            }
        });
    }

    /** Cuántos tienen en uso este mismo archivo. */
    public function cubre(DocumentoAdjunto $documento): int
    {
        return $this->conElMismoArchivo($documento->ruta_s3)->count();
    }

    /** @return Builder<DocumentoAdjunto> */
    private function conElMismoArchivo(string $ruta): Builder
    {
        return DocumentoAdjunto::query()->where('ruta_s3', $ruta)->whereNull('archivado_en');
    }

    public function retirar(string $id, Request $request): void
    {
        DB::transaction(function () use ($id, $request): void {
            [$documento, $titular] = $this->enUso($id);
            $documento->forceFill(['archivado_en' => now(), 'archivado_motivo' => 'RETIRADO'])->save();
            $this->registrar('QUITO', $documento, $this->foto($documento, $titular), null, $request);
        });
    }

    /** @return array{DocumentoAdjunto, Vehiculo|Remolque|Conductor} */
    private function enUso(string $id): array
    {
        $suelto = DocumentoAdjunto::findOrFail($id);
        $titular = $this->titular($suelto->entidad, $suelto->entidad_id, true);
        $documento = DocumentoAdjunto::lockForUpdate()->findOrFail($id);
        if ($documento->archivado_en !== null) {
            throw new ErrorDeNegocio('DOCUMENTO_ARCHIVADO', 'Este documento ya está en el historial y no se puede cambiar. Recargue la página para ver el que está en uso.', 409);
        }

        return [$documento, $titular];
    }

    /** Subir por error uno más antiguo escondería el que de verdad vale. */
    private function comprobarQueRenueva(?DocumentoAdjunto $anterior, ?string $vence): void
    {
        if ($anterior?->fecha_vencimiento !== null && $vence !== null && Carbon::parse($vence)->lt($anterior->fecha_vencimiento)) {
            throw new ErrorDeNegocio('VENCE_ANTES', "El que está en uso vence después, el {$anterior->fecha_vencimiento->format('d/m/Y')}. Revise la fecha; si el que está en uso tiene un error, corríjalo o retírelo primero.", 422, 'fecha_vencimiento');
        }
    }

    /** @param Collection<int, Conductor> $conductores */
    private function comprobarQueNingunoVenceDespues(Collection $conductores, ?string $vence): void
    {
        $con = DocumentoAdjunto::whereIn('entidad_id', $conductores->modelKeys())->where('tipo', TipoDeDocumento::Sctr)->whereNull('archivado_en')->where('fecha_vencimiento', '>', $vence)->pluck('entidad_id');
        if ($con->isEmpty()) {
            return;
        }
        $nombres = $conductores->whereIn('id', $con)->sortBy('apellidos')->map(fn (Conductor $c) => $c->nombreCompleto())->values();
        $quienes = $nombres->take(3)->implode(', ').($nombres->count() > 3 ? ' y '.($nombres->count() - 3).' más' : '');
        throw new ErrorDeNegocio('VENCE_ANTES', 'No se guardó nada: '.($con->count() === 1 ? 'un conductor marcado ya tiene' : "{$con->count()} conductores marcados ya tienen")." un SCTR que vence después del {$this->dia($vence)}: {$quienes}. Desmárquelos o revise la fecha de vencimiento.", 422, 'conductores');
    }

    private function dia(string $fecha): string
    {
        return Carbon::parse($fecha)->format('d/m/Y');
    }

    private function foto(DocumentoAdjunto $d, Vehiculo|Remolque|Conductor $titular): array
    {
        return [
            'documento' => $d->tipo->value, ...($titular instanceof Conductor ? ['conductor' => $titular->nombreCompleto()] : ['placa' => $titular->placa]),
            'numero' => $d->numero, ...($d->categoria === null ? [] : ['categoria' => $d->categoria]),
            'fecha_emision' => $d->fecha_emision?->toDateString(), 'fecha_vencimiento' => $d->fecha_vencimiento?->toDateString(), 'archivo' => $d->nombre_archivo,
        ];
    }

    private function registrar(string $accion, DocumentoAdjunto $d, ?array $antes, ?array $despues, Request $request): void
    {
        $this->auditoria->registrar($accion, 'documento_adjunto', $d->id, $request->user()->id, $antes, $despues, $request);
    }
}
