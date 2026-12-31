<?php

namespace App\Modulos\Guias\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Guias\Dominio\DocumentoRelacionado;
use App\Modulos\Tarifario\Infraestructura\Modelos\DatosDocumento;
use App\Modulos\Viajes\Dominio\EstadoDeViaje;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Lo que la guía pide y no está en la orden: los documentos que sustentan la carga y el registro del MTC. */
final class SustentoDeLaCarga
{
    public function __construct(private readonly Auditoria $auditoria, private readonly ContextoTenant $contexto) {}

    /** @param list<array{tipo: string, numero: string}> $documentos ya validados */
    public function guardar(string $viajeId, array $documentos, bool $remitenteSinGuia, Request $request): void
    {
        DB::transaction(function () use ($viajeId, $documentos, $remitenteSinGuia, $request): void {
            $v = Viaje::query()->visiblePara($request->user())->lockForUpdate()->findOrFail($viajeId);
            if ($v->esDeTercero()) {
                throw new ErrorDeNegocio('ES_DE_TERCERO', 'La guía la emite el transportista contratado: aquí no se anotan los documentos de la carga.', 409);
            }
            if (! $v->estado->seEdita() && ! EmisionDeGuias::emiteOtraEnCamino($v)) {
                throw new ErrorDeNegocio('ESTADO_NO_PERMITE', "La {$v->nombre()} está en «{$v->estado->nombre()}» y sus documentos ya no se cambian.", 409);
            }
            if ($v->carga_propia && ($remitenteSinGuia || in_array(DocumentoRelacionado::GuiaRemitente->value, array_column($documentos, 'tipo'), true))) {
                throw new ErrorDeNegocio('ES_CARGA_PROPIA', 'La carga es de su empresa: la guía del remitente es la que emite aquí. Anote solo los otros documentos.', 422, 'documentos');
            }
            EmisionDeGuias::exigirSinGuia($v, 'cambiar');
            $antes = $this->foto($v);
            $v->forceFill(['documentos_relacionados' => $documentos, 'remitente_sin_guia' => $remitenteSinGuia])->save();
            if ($antes !== ($despues = $this->foto($v)) && $v->estado !== EstadoDeViaje::Borrador) {
                $this->auditoria->registrar('MODIFICO', 'viaje', $v->id, $request->user()->id, $antes, $despues, $request);
            }
        });
    }

    public function guardarRegistroMtc(?string $registro, Request $request): void
    {
        DB::transaction(function () use ($registro, $request): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['datos-documento:'.$this->contexto->idObligatorio()]);
            $propios = DatosDocumento::first() ?? new DatosDocumento;
            $antes = $propios->registro_mtc;
            $propios->forceFill(['registro_mtc' => $registro])->save();
            if ($antes !== $registro) {
                $this->auditoria->registrar('MODIFICO', 'datos_documento', $propios->id, $request->user()->id, ['registro_mtc' => $antes], ['registro_mtc' => $registro], $request);
            }
        });
    }

    private function foto(Viaje $v): array
    {
        $escritos = array_map(fn (array $d) => DocumentoRelacionado::from($d['tipo'])->nombre()." {$d['numero']}", $v->documentos_relacionados ?? []);

        return ['nombre' => $v->nombre(), 'documentos' => implode(', ', $escritos) ?: null, 'remitente_sin_guia' => $v->remitente_sin_guia];
    }
}
