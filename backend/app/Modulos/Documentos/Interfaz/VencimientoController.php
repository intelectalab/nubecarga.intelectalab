<?php

namespace App\Modulos\Documentos\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\Dia;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Documentos\Dominio\EstadoDeVencimiento;
use App\Modulos\Documentos\Dominio\TipoDeDocumento;
use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Documentos\Infraestructura\ListaDeVencimientos;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class VencimientoController
{
    private const TONOS = ['VENCIDO' => 'critico', 'CRITICO' => 'critico', 'PROXIMO' => 'alerta', 'VIGENTE' => 'ok'];

    public function __construct(private readonly ListaDeVencimientos $lista, private readonly Permisos $permisos) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($this->origenes($request), $filtros), $filtros, fn (DocumentoAdjunto $d) => [
            'id' => $d->id, 'nombre' => $d->nombre(), 'titular_id' => $d->entidad_id, 'titular' => $this->titular($d),
            'clase' => $this->clase($d), 'es_conductor' => $d->entidad === 'conductor', 'numero' => $d->numero, 'fecha_vencimiento' => $d->fecha_vencimiento->toDateString(),
            'dias' => $d->diasQueFaltan(), 'responsable' => $d->tipo->responsable(), 'estado' => $d->estadoDeVencimiento()->value,
        ]);
    }

    public function resumen(Request $request): JsonResponse
    {
        $origenes = $this->origenes($request);
        $visible = fn (TipoDeDocumento $t) => $t->vence() && ($t->esDeConductor() ? in_array('CONDUCTOR', $origenes, true) : in_array('VEHICULO', $origenes, true));

        return new JsonResponse(['data' => $this->lista->resumen($origenes) + [
            'origenes' => $origenes,
            'tipos' => array_map(fn (TipoDeDocumento $t) => ['codigo' => $t->value, 'nombre' => $t->nombre()], array_values(array_filter(TipoDeDocumento::cases(), $visible))),
        ], 'meta' => (object) []]);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $documentos = $this->lista->consulta($this->origenes($request), $this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'documento_adjunto', null, $actor->id, despues: ['filas' => $documentos->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "vencimientos-{$hoy->format('Y-m-d')}.xlsx",
            'Vencimientos',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($documentos->count() === 1 ? '1 documento' : "{$documentos->count()} documentos").'.',
            ['Documento' => 30, 'Pertenece a' => 32, 'Tipo' => 14, 'Número' => 22, 'Emitido' => 15, 'Vence' => 15, 'Faltan (días)' => 17, 'Responsable' => 20, 'Estado' => 14],
            $documentos->map(fn (DocumentoAdjunto $d) => [
                $d->nombre(), $this->titular($d), $this->clase($d), $d->numero,
                new Dia($d->fecha_emision), new Dia($d->fecha_vencimiento), $d->diasQueFaltan(), $d->tipo->responsable(),
                new Marca($d->estadoDeVencimiento()->nombre(), self::TONOS[$d->estadoDeVencimiento()->value]),
            ]),
        );
    }

    /** @return list<string> */
    private function origenes(Request $request): array
    {
        return [
            ...($this->permisos->tiene($request->user(), Permiso::VerUnidades) ? ['VEHICULO', 'CARRETA'] : []),
            ...($this->permisos->tiene($request->user(), Permiso::GestionarConductores) ? ['CONDUCTOR'] : []),
        ];
    }

    private function titular(DocumentoAdjunto $d): string
    {
        return $d->entidad === 'conductor' ? $d->conductor : Placa::mostrar($d->placa);
    }

    private function clase(DocumentoAdjunto $d): string
    {
        return $d->entidad === 'conductor' ? 'Conductor' : TipoDeUnidad::from($d->tipo_de_unidad)->nombre();
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeVencimientos::ORDENES)) + [
            'origen' => ['nullable', Rule::in(['VEHICULO', 'CARRETA', 'CONDUCTOR'])],
            'tipo' => ['nullable', Rule::enum(TipoDeDocumento::class)],
            'plazo' => ['nullable', Rule::in(['30', '60', '90'])],
            'estado' => ['nullable', Rule::enum(EstadoDeVencimiento::class)],
        ]);
    }
}
