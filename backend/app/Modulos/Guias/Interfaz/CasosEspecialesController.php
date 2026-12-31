<?php

namespace App\Modulos\Guias\Interfaz;

use App\Modulos\Guias\Aplicacion\EventosDeGuia;
use App\Modulos\Guias\Aplicacion\SustentoDeLaCarga;
use App\Modulos\Guias\Dominio\DocumentoRelacionado;
use App\Modulos\Guias\Dominio\TipoDeEvento;
use App\Modulos\Maestros\Dominio\Placa;
use App\Modulos\Maestros\Infraestructura\Modelos\Remolque;
use App\Modulos\Maestros\Infraestructura\Modelos\Vehiculo;
use App\Modulos\Viajes\Aplicacion\RevisionDeViaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Documentos de la carga, registro del MTC y guías por evento. */
final class CasosEspecialesController
{
    public function __construct(private readonly SustentoDeLaCarga $sustento, private readonly EventosDeGuia $eventos) {}

    public function guardarDocumentos(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'documentos' => ['present', 'array', 'max:'.DocumentoRelacionado::MAXIMO], 'documentos.*.tipo' => ['required', Rule::enum(DocumentoRelacionado::class)], 'documentos.*.numero' => ['required', 'string', 'max:40'],
            'remitente_sin_guia' => ['required', 'boolean'],
        ], ['documentos.max' => 'Se pueden anotar hasta '.DocumentoRelacionado::MAXIMO.' documentos.', 'documentos.*.tipo.*' => 'Elija el tipo de documento.', 'documentos.*.numero.*' => 'Escriba el número del documento.']);
        $documentos = [];
        foreach (array_values($d['documentos']) as $i => $x) {
            $numero = Str::upper(preg_replace('/\s+/u', '', $x['numero']));
            $tipo = DocumentoRelacionado::from($x['tipo']);
            $problema = $tipo->problema($numero) ?? (isset($documentos["{$tipo->value} {$numero}"]) ? 'Ese documento está repetido.' : null);
            if ($problema !== null) {
                throw ValidationException::withMessages(["documentos.{$i}.numero" => $problema]);
            }
            $documentos["{$tipo->value} {$numero}"] = ['tipo' => $tipo->value, 'numero' => $numero];
        }
        // Si anotó la guía del remitente, es que sí la emite.
        $hayGuia = in_array(DocumentoRelacionado::GuiaRemitente->value, array_column($documentos, 'tipo'), true);
        $this->sustento->guardar($id, array_values($documentos), (bool) $d['remitente_sin_guia'] && ! $hayGuia, $request);

        return $this->datos((object) []);
    }

    public function guardarRegistroMtc(Request $request): JsonResponse
    {
        $request->merge(['registro_mtc' => Str::upper(preg_replace('/\s+/u', '', (string) $request->input('registro_mtc'))) ?: null]);
        $d = $request->validate(['registro_mtc' => ['nullable', 'string', 'regex:/^[A-Z0-9-]{5,20}$/']], ['registro_mtc.*' => 'Escriba el registro como figura en su constancia del MTC: letras y números, sin espacios.']);
        $this->sustento->guardarRegistroMtc($d['registro_mtc'], $request);

        return $this->datos((object) []);
    }

    /** A qué unidades se puede pasar la carga. */
    public function unidades(): JsonResponse
    {
        $lista = fn (string $modelo) => $modelo::where('estado', 'ACTIVO')->orderBy('placa')->get(['id', 'placa'])->map(fn ($x) => ['id' => $x->id, 'placa' => Placa::mostrar($x->placa)])->all();

        return $this->datos(['vehiculos' => $lista(Vehiculo::class), 'remolques' => $lista(Remolque::class)]);
    }

    public function registrarCambio(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'evento' => ['required', Rule::in([TipoDeEvento::CambioDeUnidad->value, TipoDeEvento::CambioDeLlegada->value])], 'fecha' => ['required', 'date_format:Y-m-d\TH:i'], 'lugar' => ['required', 'string', 'max:200'],
            'vehiculo_id' => ['nullable', 'required_if:evento,CAMBIO_UNIDAD', 'uuid'], 'remolque_id' => ['nullable', 'uuid'],
            'ubigeo' => ['nullable', 'required_if:evento,CAMBIO_LLEGADA', 'string', 'size:6', Rule::exists('ubigeo', 'codigo')->whereNull('vigente_hasta')], 'direccion' => ['nullable', 'required_if:evento,CAMBIO_LLEGADA', 'string', 'max:250'],
        ], ['evento.*' => 'Elija qué cambió.', 'fecha.*' => 'Elija el día y la hora en que pasó.', 'lugar.*' => 'Escriba desde dónde sigue el traslado.', 'vehiculo_id.*' => 'Elija a qué unidad se pasó la carga.', 'ubigeo.*' => 'Elija el distrito de llegada.', 'direccion.*' => 'Escriba la nueva dirección de llegada.']);
        $g = $this->eventos->registrarCambio($id, TipoDeEvento::from($d['evento']), RevisionDeViaje::momento($d['fecha']), $d + ['vehiculo_id' => null, 'remolque_id' => null, 'ubigeo' => null, 'direccion' => null], $request);

        return $this->datos(['id' => $g->id], 201);
    }

    public function anotarNumero(Request $request, string $id): JsonResponse
    {
        $request->merge(['numero' => Str::upper(trim((string) $request->input('numero')))]);
        $d = $request->validate(['numero' => ['required', 'regex:/^[A-Z0-9]{4}-0*[1-9]\d{0,7}$/', 'max:13'], 'fecha' => ['required', 'date_format:Y-m-d\TH:i']], ['numero.*' => 'Escriba la serie y el número, por ejemplo EV01-133.', 'fecha.*' => 'Elija el día y la hora en que la emitió.']);
        [$serie, $numero] = explode('-', $d['numero']);
        $this->eventos->anotarNumero($id, $serie, (int) $numero, RevisionDeViaje::momento($d['fecha']), $request);

        return $this->datos((object) []);
    }

    public function noCorresponde(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escriba por qué no corresponde.'], ['motivo' => 'el motivo']);
        $this->eventos->noCorresponde($id, $d['motivo'], $request);

        return $this->datos((object) []);
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
