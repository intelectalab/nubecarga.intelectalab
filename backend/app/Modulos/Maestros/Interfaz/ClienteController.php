<?php

namespace App\Modulos\Maestros\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Excel\LibroExcel;
use App\Compartido\Excel\Marca;
use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Aplicacion\GestionDeClientes;
use App\Modulos\Maestros\Dominio\DocumentoDeCliente;
use App\Modulos\Maestros\Infraestructura\ListaDeClientes;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClienteController
{
    private const NOMBRES = [
        'tipo_documento' => 'el tipo de documento', 'numero_documento' => 'el número de documento', 'razon_social' => 'el nombre o razón social',
        'direccion' => 'la dirección', 'ubigeo' => 'el distrito', 'contacto_nombre' => 'el nombre del contacto',
        'contacto_telefono' => 'el teléfono', 'contacto_email' => 'el correo', 'condicion_pago_dias' => 'el plazo de pago',
    ];

    public function __construct(private readonly GestionDeClientes $gestion, private readonly ListaDeClientes $lista) {}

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
        return $this->datos($this->fila(Cliente::with('distrito')->findOrFail($id)));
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
        $clientes = $this->lista->consulta($this->filtros($request))->get();
        $auditoria->registrar('EXPORTO', 'cliente', null, $actor->id, despues: ['filas' => $clientes->count()], request: $request);
        $hoy = now('America/Lima');

        return LibroExcel::descargar(
            "clientes-{$hoy->format('Y-m-d')}.xlsx",
            'Clientes',
            "{$actor->tenant->nombre()}, {$hoy->format('d/m/Y H:i')}. ".($clientes->count() === 1 ? '1 cliente' : "{$clientes->count()} clientes").'.',
            ['Cliente' => 38, 'Documento' => 14, 'Número' => 16, 'Dirección' => 40, 'Distrito' => 22, 'Provincia' => 20, 'Departamento' => 18, 'Contacto' => 26, 'Teléfono' => 17, 'Correo' => 32, 'Días de plazo' => 17, 'Estado' => 14],
            $clientes->map(fn (Cliente $c) => [
                $c->razon_social, $c->tipo_documento, $c->numero_documento, $c->direccion,
                $c->distrito?->distrito, $c->distrito?->provincia, $c->distrito?->departamento,
                $c->contacto_nombre, $c->contacto_telefono, $c->contacto_email, $c->condicion_pago_dias,
                $c->estado === 'ACTIVO' ? new Marca('Activo', 'ok') : new Marca('Inactivo', 'neutro'),
            ]),
        );
    }

    private function filtros(Request $request): array
    {
        return $request->validate(Lista::reglas(array_keys(ListaDeClientes::ORDENES)) + [
            'documento' => ['nullable', Rule::enum(DocumentoDeCliente::class)],
            'departamento' => ['nullable', 'string', 'regex:/^\d{2}$/'],
            'estado' => ['nullable', Rule::in(['ACTIVO', 'INACTIVO'])],
        ]);
    }

    /** @return array<string, string|int|null> */
    private function recibir(Request $request): array
    {
        $datos = $request->validate([
            'tipo_documento' => ['required', Rule::enum(DocumentoDeCliente::class)],
            'numero_documento' => ['bail', 'required', 'string', function (string $campo, mixed $valor, Closure $falla) use ($request): void {
                $tipo = $request->input('tipo_documento');
                $problema = is_string($tipo) ? DocumentoDeCliente::tryFrom($tipo)?->problema($valor) : null;
                if ($problema !== null) {
                    $falla($problema);
                }
            }],
            'razon_social' => ['required', 'string', 'max:200'],
            'direccion' => ['nullable', 'string', 'max:250'],
            'ubigeo' => ['nullable', 'string', Rule::exists('ubigeo', 'codigo')->whereNull('vigente_hasta')],
            'contacto_nombre' => ['nullable', 'string', 'max:120'],
            'contacto_telefono' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s()-]{6,}$/'],
            'contacto_email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'condicion_pago_dias' => ['required', 'integer', 'min:0', 'max:365'],
        ], attributes: self::NOMBRES);

        // Sin espacios de más, para que un mismo nombre no quede escrito de dos formas.
        return array_map(
            fn (mixed $v) => is_string($v) ? preg_replace('/\s+/u', ' ', trim($v)) : $v,
            array_merge(array_fill_keys(Cliente::DATOS, null), $datos, ['condicion_pago_dias' => (int) $datos['condicion_pago_dias']]),
        );
    }

    private function fila(Cliente $c): array
    {
        return $c->only(['id', ...Cliente::DATOS, 'estado']) + [
            'distrito' => $c->distrito?->only(['distrito', 'provincia', 'departamento']),
            'registrado' => $c->created_at->toIso8601String(),
        ];
    }

    private function datos(array|object $datos, int $estado = 200): JsonResponse
    {
        return new JsonResponse(['data' => $datos, 'meta' => (object) []], $estado);
    }
}
