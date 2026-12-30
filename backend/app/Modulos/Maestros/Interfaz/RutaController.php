<?php

namespace App\Modulos\Maestros\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Aplicacion\GestionDeRutas;
use App\Modulos\Maestros\Infraestructura\ListaDeRutas;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class RutaController
{
    private const NOMBRES = ['nombre' => 'el nombre', 'origen_ubigeo' => 'el distrito de origen', 'destino_ubigeo' => 'el distrito de destino', 'km_reales' => 'los kilómetros reales'];

    public function __construct(private readonly GestionDeRutas $gestion, private readonly ListaDeRutas $lista) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($filtros), $filtros, $this->fila(...));
    }

    public function resumen(): JsonResponse
    {
        return $this->datos($this->lista->resumen());
    }

    public function ver(string $id): JsonResponse
    {
        return $this->datos($this->fila(Ruta::with(['origen', 'destino'])->findOrFail($id)));
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->datos(['id' => $this->gestion->crear($this->recibir($request), $request)->id], 201);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        $this->gestion->editar($id, $this->recibir($request, Ruta::findOrFail($id)), $request);

        return $this->datos((object) []);
    }

    public function desactivar(Request $request, string $id): JsonResponse
    {
        $this->gestion->cambiarEstado($id, false, $request);

        return $this->datos((object) []);
    }

    public function activar(Request $request, string $id): JsonResponse
    {
        $this->gestion->cambiarEstado($id, true, $request);

        return $this->datos((object) []);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $rutas = $this->lista->consulta($this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'ruta', null, $actor->id, despues: ['filas' => $rutas->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "rutas-{$hoy->format('Y-m-d')}.xlsx",
            'Rutas',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($rutas->count() === 1 ? '1 ruta' : "{$rutas->count()} rutas").'.',
            ['Ruta' => 38, 'Distrito de origen' => 24, 'Provincia de origen' => 22, 'Departamento de origen' => 25, 'Distrito de destino' => 24, 'Provincia de destino' => 22, 'Departamento de destino' => 25, 'Km reales' => 13, 'Estado' => 14],
            $rutas->map(fn (Ruta $r) => [
                $r->nombre, $r->origen->distrito, $r->origen->provincia, $r->origen->departamento,
                $r->destino->distrito, $r->destino->provincia, $r->destino->departamento, $r->km_reales,
                $r->estado === 'ACTIVO' ? new Marca('Activa', 'ok') : new Marca('Inactiva', 'neutro'),
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeRutas::ORDENES)) + [
            'origen' => ['nullable', 'string', 'regex:/^\d{2}$/'],
            'destino' => ['nullable', 'string', 'regex:/^\d{2}$/'],
            'estado' => ['nullable', Rule::in(['ACTIVO', 'INACTIVO'])],
        ]);
    }

    /** @return array{nombre: string, origen_ubigeo: string, destino_ubigeo: string, km_reales: int} */
    private function recibir(Request $request, ?Ruta $actual = null): array
    {
        // Un distrito que dejó de existir no se elige de nuevo, pero no impide corregir otro dato de la ruta.
        $distrito = fn (string $campo) => ['required', 'string', Rule::exists('ubigeo', 'codigo')->where(
            fn ($c) => $c->where(fn ($c) => $c->whereNull('vigente_hasta')->orWhere('codigo', $actual?->$campo ?? '')))];
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'origen_ubigeo' => $distrito('origen_ubigeo'),
            'destino_ubigeo' => $distrito('destino_ubigeo'),
            'km_reales' => ['bail', 'required', 'integer', 'between:1,5000'],
        ], ['km_reales.*' => 'Escriba los kilómetros reales sin decimales, entre 1 y 5,000.'], self::NOMBRES);

        return ['nombre' => preg_replace('/\s+/u', ' ', trim($datos['nombre'])), 'km_reales' => (int) $datos['km_reales']] + $datos;
    }

    private function fila(Ruta $r): array
    {
        return $r->only(['id', ...Ruta::DATOS, 'estado']) + [
            'origen' => $r->origen->only(['distrito', 'provincia', 'departamento']),
            'destino' => $r->destino->only(['distrito', 'provincia', 'departamento']),
            'registrado' => $r->created_at->toIso8601String(),
        ];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
