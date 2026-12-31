<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Maestros\Infraestructura\ListaDeConductores;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use App\Modulos\Viajes\Aplicacion\RevisionDeViaje;
use App\Modulos\Viajes\Aplicacion\SeguimientoDeViaje;
use App\Modulos\Viajes\Dominio\RequisitosDelConductor;
use App\Modulos\Viajes\Dominio\Responsable;
use App\Modulos\Viajes\Dominio\TipoDeHito;
use App\Modulos\Viajes\Infraestructura\LecturaDeSeguimiento;
use App\Modulos\Viajes\Infraestructura\Modelos\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lo que pasa con una orden desde que sale. Las horas llegan y se leen en hora del Perú. */
final class SeguimientoController
{
    public const FECHA = 'date_format:Y-m-d\TH:i';

    public function __construct(private readonly SeguimientoDeViaje $seguimiento, private readonly Permisos $permisos) {}

    public function ver(Request $request, string $id, LecturaDeSeguimiento $lectura): JsonResponse
    {
        $v = $this->visible($request, $id);

        return $this->datos($lectura->de($v, $this->seguimiento->sigueOcupando($v), $this->permisos->tiene($request->user(), Permiso::ProgramarViajes) || $this->permisos->tiene($request->user(), Permiso::VerMargenes)));
    }

    public function registrarPaso(Request $request, string $id, string $tipo): JsonResponse
    {
        $d = $request->validate([
            'fecha' => ['required', self::FECHA], 'ubicacion' => ['nullable', 'string', 'max:200'], 'observacion' => ['nullable', 'string', 'max:300'],
            'odometro' => ['nullable', 'integer', 'between:0,9999999'],
            'guia_numero' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{4}-\d{1,8}$/'],
            'guia_excepcion' => ['nullable', 'string', 'max:300'],
        ], [
            'fecha.*' => 'Elija el día y la hora en que ocurrió.', 'odometro.*' => 'Escriba los kilómetros en números enteros, hasta 9,999,999.',
            'guia_numero.*' => 'Escriba la serie y el número de la guía, por ejemplo V001-1234.',
        ], ['ubicacion' => 'el lugar', 'observacion' => 'la observación', 'guia_excepcion' => 'el motivo']);
        $excepcion = $d['guia_excepcion'] ?? null;
        // El doc 12 pide un permiso propio para salir sin guía. Conservar la que ya estaba no lo necesita.
        if ($excepcion !== null && $excepcion !== $this->visible($request, $id)->guia_excepcion && ! $this->permisos->tiene($request->user(), Permiso::EmitirGre)) {
            throw new ErrorDeNegocio('SIN_PERMISO', 'No tiene permiso para registrar una salida sin guía. Pídaselo a su administrador.', 403);
        }
        $this->seguimiento->registrar($id, TipoDeHito::from($tipo), [
            'fecha' => RevisionDeViaje::momento($d['fecha']), 'ubicacion' => $d['ubicacion'] ?? null, 'observacion' => $d['observacion'] ?? null, 'odometro' => isset($d['odometro']) ? (int) $d['odometro'] : null,
            'guia_numero' => isset($d['guia_numero']) ? strtoupper($d['guia_numero']) : null, 'guia_excepcion' => $excepcion,
        ], $request);

        return $this->datos((object) []);
    }

    /** Quién puede reemplazar al conductor ahora, y por qué no los demás. */
    public function relevos(Request $request, string $id, RevisionDeViaje $revision, ListaDeConductores $conductores): JsonResponse
    {
        $v = $this->visible($request, $id);
        if (! $v->estado->vaEnCamino() || $v->esDeTercero()) {
            return $this->datos([]);
        }
        $datos = $v->paraRevisar(['fecha_programada' => now()->toImmutable(), 'precio_centimos' => $v->flete_centimos, 'recargos' => []]);
        $motivos = $revision->revisar($request->user(), $datos, $v->km, null, $v->id)['no_disponibles']['conductor_id'];

        return $this->datos($conductores->activos()->get()->where('id', '<>', $v->conductor_id)->map(fn (Conductor $c) => [
            'id' => $c->id, 'nombre' => $c->nombreCompleto(), 'licencia' => $c->licencia_categoria,
            'motivo' => $motivos[$c->id] ?? (RequisitosDelConductor::categoriaInsuficiente($c->licencia_categoria, $v->configuracion) ? "su licencia no alcanza para {$v->configuracion}" : null),
        ])->values()->all());
    }

    public function cambiarConductor(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'conductor_id' => ['required', 'uuid'], 'fecha' => ['required', self::FECHA], 'ubicacion' => ['nullable', 'string', 'max:200'], 'motivo' => ['required', 'string', 'max:300'], 'responsable' => ['required', Rule::enum(Responsable::class)],
        ], ['conductor_id.*' => 'Elija quién sigue el viaje.', 'fecha.*' => 'Elija el día y la hora del cambio.', 'motivo.required' => 'Escriba por qué se cambia.', 'responsable.*' => 'Elija por causa de quién.'], ['ubicacion' => 'el lugar', 'motivo' => 'el motivo']);
        $this->seguimiento->cambiarConductor($id, $d['conductor_id'], RevisionDeViaje::momento($d['fecha']), $d['ubicacion'] ?? null, $d['motivo'], Responsable::from($d['responsable']), $request);

        return $this->datos((object) []);
    }

    public function cambiarTermino(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['fin' => ['required', self::FECHA, 'before:+3 years']], ['fin.*' => 'Elija el día y la hora en que termina.']);
        $this->seguimiento->cambiarTermino($id, RevisionDeViaje::momento($d['fin']), $request);

        return $this->datos((object) []);
    }

    public function anular(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escriba por qué se anula.'], ['motivo' => 'el motivo']);
        $this->seguimiento->anular($id, $d['motivo'], $request);

        return $this->datos((object) []);
    }

    private function visible(Request $request, string $id): Viaje
    {
        return Viaje::query()->visiblePara($request->user())->findOrFail($id);
    }

    private function datos(array|object $datos): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []]);
    }
}
