<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Modulos\Documentos\Infraestructura\ArchivoSeguro;
use App\Modulos\Viajes\Aplicacion\GestionDeIncidencias;
use App\Modulos\Viajes\Aplicacion\RevisionDeViaje;
use App\Modulos\Viajes\Dominio\Responsable;
use App\Modulos\Viajes\Dominio\TipoDeIncidencia;
use App\Modulos\Viajes\Infraestructura\Modelos\Evidencia;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** El costo va en céntimos de sol. */
final class IncidenciaController
{
    public function __construct(private readonly GestionDeIncidencias $gestion) {}

    public function registrar(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'tipo' => ['required', Rule::enum(TipoDeIncidencia::class)->except(TipoDeIncidencia::CambioDeConductor)],
            'fecha' => ['required', SeguimientoController::FECHA], 'ubicacion' => ['nullable', 'string', 'max:200'], 'descripcion' => ['required', 'string', 'max:1000'],
            'detuvo' => ['required', 'boolean'], 'retomo' => ['nullable', SeguimientoController::FECHA, 'prohibited_if:detuvo,false,0'],
        ], [
            'tipo.*' => 'Elija qué pasó.', 'fecha.*' => 'Elija el día y la hora en que ocurrió.', 'descripcion.required' => 'Cuente qué pasó.',
            'detuvo.*' => 'Indique si la unidad se detuvo.', 'retomo.*' => 'Elija el día y la hora en que la unidad retomó el viaje.',
        ], ['ubicacion' => 'el lugar', 'descripcion' => 'el detalle']);
        $i = $this->gestion->registrar($id, ['tipo' => TipoDeIncidencia::from($d['tipo']), 'fecha' => RevisionDeViaje::momento($d['fecha']), 'ubicacion' => $d['ubicacion'] ?? null, 'descripcion' => $d['descripcion'],
            'detuvo' => (bool) $d['detuvo'], 'retomo' => RevisionDeViaje::momento($d['retomo'] ?? null)], $request);

        return $this->datos(['id' => $i->id, 'numero' => $i->nombre()], 201);
    }

    public function retomar(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['fecha' => ['required', SeguimientoController::FECHA]], ['fecha.*' => 'Elija el día y la hora en que la unidad retomó el viaje.']);
        $this->gestion->retomar($id, RevisionDeViaje::momento($d['fecha']), $request);

        return $this->datos((object) []);
    }

    public function cerrar(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['responsable' => ['required', Rule::enum(Responsable::class)], 'costo_centimos' => ['required', 'integer', 'between:0,1000000000']],
            ['responsable.*' => 'Elija por causa de quién ocurrió.', 'costo_centimos.*' => 'Escriba el costo en soles. Si no hubo, escriba 0.']);
        $this->gestion->cerrar($id, Responsable::from($d['responsable']), (int) $d['costo_centimos'], $request);

        return $this->datos((object) []);
    }

    public function anular(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:300']], ['motivo.required' => 'Escriba por qué se anula.'], ['motivo' => 'el motivo']);
        $this->gestion->anular($id, $d['motivo'], $request);

        return $this->datos((object) []);
    }

    public function subirEvidencia(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'tipo' => ['required', 'string', Rule::in(array_keys(Evidencia::TIPOS))],
            'archivo' => ['bail', 'required', function (string $campo, mixed $valor, Closure $falla) use ($request): void {
                $problema = $valor instanceof UploadedFile ? ArchivoSeguro::problema($valor) : 'Elija el archivo que quiere subir.';
                if ($problema === null && $request->input('tipo') === 'FOTO' && @getimagesize($valor->getPathname()) === false) {
                    $problema = 'Una foto debe ser JPG o PNG. Si es un documento, elija otro tipo.';
                }
                if ($problema !== null) {
                    $falla($problema);
                }
            }],
        ], ['tipo.*' => 'Elija qué es el archivo.', 'archivo.required' => 'Elija el archivo que quiere subir.']);

        return $this->datos(['id' => $this->gestion->subirEvidencia($id, $d['tipo'], $request->file('archivo'), $request)->id], 201);
    }

    public function enlace(Request $request, string $id, string $evidencia): JsonResponse
    {
        return $this->datos(['url' => $this->gestion->enlace($id, $evidencia, $request)]);
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
