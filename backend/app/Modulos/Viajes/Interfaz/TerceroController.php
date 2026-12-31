<?php

namespace App\Modulos\Viajes\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Dominio\DocumentoDeCliente;
use App\Modulos\Viajes\Aplicacion\GestionDeTerceros;
use App\Modulos\Viajes\Infraestructura\ListaDeTerceros;
use App\Modulos\Viajes\Infraestructura\Modelos\TerceroTransportista;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class TerceroController
{
    public const COSTO = ['integer', 'between:1,100000000'];

    public const COSTO_MAL = 'Escriba cuánto se le paga en soles, entre 0.01 y 1,000,000.';

    public function __construct(private readonly GestionDeTerceros $gestion, private readonly ListaDeTerceros $lista) {}

    public function listar(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);

        return Lista::responder($this->lista->consulta($request->user(), $filtros), $filtros,
            fn (TerceroTransportista $t) => $t->only(['id', ...TerceroTransportista::DATOS, 'estado']) + ['viajes' => (int) $t->viajes, 'sin_comprobante' => (int) $t->sin_comprobante]);
    }

    public function crear(Request $request): JsonResponse
    {
        return $this->datos(['id' => $this->gestion->crear($this->recibir($request), $request)->id], 201);
    }

    public function editar(Request $request, string $id): JsonResponse
    {
        $this->gestion->editar($id, $this->recibir($request), $request);

        return $this->datos((object) []);
    }

    public function activar(Request $request, string $id): JsonResponse
    {
        $this->gestion->cambiarEstado($id, true, $request);

        return $this->datos((object) []);
    }

    public function desactivar(Request $request, string $id): JsonResponse
    {
        $this->gestion->cambiarEstado($id, false, $request);

        return $this->datos((object) []);
    }

    public function anotarEnViaje(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'costo_tercero_centimos' => ['required', ...self::COSTO],
            'comprobante' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{4}-\d{1,8}$/D'],
        ], ['costo_tercero_centimos.*' => self::COSTO_MAL, 'comprobante.*' => 'Escriba la serie y el número, por ejemplo F001-118.']);
        $this->gestion->anotarEnViaje($id, (int) $d['costo_tercero_centimos'], isset($d['comprobante']) ? strtoupper($d['comprobante']) : null, $request);

        return $this->datos((object) []);
    }

    public function exportar(Request $request, Auditoria $auditoria): BinaryFileResponse
    {
        $actor = $request->user();
        $filas = $this->lista->consulta($actor, $this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'tercero_transportista', null, $actor->id, despues: ['filas' => $filas->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "transportistas-{$hoy->format('Y-m-d')}.xlsx", 'Transportistas contratados',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($filas->count() === 1 ? '1 transportista' : "{$filas->count()} transportistas").'.',
            ['Transportista' => 40, 'RUC' => 16, 'Contacto' => 28, 'Teléfono' => 18, 'Correo' => 32, 'Viajes' => 12, 'Sin comprobante' => 18, 'Estado' => 14],
            $filas->map(fn (TerceroTransportista $t) => [$t->razon_social, $t->ruc, $t->contacto_nombre, $t->contacto_telefono, $t->contacto_email, (int) $t->viajes, (int) $t->sin_comprobante,
                $t->estado === 'ACTIVO' ? new Marca('Activo', 'ok') : new Marca('Inactivo', 'neutro')]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeTerceros::ORDENES)) + ['estado' => ['nullable', Rule::in(['ACTIVO', 'INACTIVO'])]]);
    }

    /** @return array<string, ?string> */
    private function recibir(Request $request): array
    {
        $datos = $request->validate([
            'ruc' => ['bail', 'required', 'string', function (string $campo, mixed $valor, Closure $falla): void {
                if ($problema = DocumentoDeCliente::Ruc->problema($valor)) {
                    $falla($problema);
                }
            }],
            'razon_social' => ['required', 'string', 'max:200'],
            'contacto_nombre' => ['nullable', 'string', 'max:120'],
            'contacto_telefono' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s()-]{6,}$/'],
            'contacto_email' => ['nullable', 'string', 'max:254', 'email:rfc'],
        ], attributes: ['ruc' => 'el RUC', 'razon_social' => 'la razón social', 'contacto_nombre' => 'el nombre del contacto', 'contacto_telefono' => 'el teléfono', 'contacto_email' => 'el correo']);

        // Sin espacios de más, para que un mismo nombre no quede escrito de dos formas.
        return array_map(fn (?string $x) => $x === null ? null : preg_replace('/\s+/u', ' ', trim($x)), array_merge(array_fill_keys(TerceroTransportista::DATOS, null), $datos));
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
