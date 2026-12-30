<?php

namespace App\Modulos\Maestros\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Alta y cambios de clientes (docs 05 y 06). No se borran: se desactivan y conservan su historial. */
final class GestionDeClientes
{
    public function __construct(private readonly Auditoria $auditoria) {}

    /** @param array<string, string|int|null> $datos ya validados */
    public function crear(array $datos, Request $request): Cliente
    {
        return $this->sinRepetir($datos, function () use ($datos, $request): Cliente {
            $cliente = Cliente::create($datos);
            $this->registrar('CREO', $cliente, null, $this->foto($cliente), $request);

            return $cliente;
        });
    }

    /** @param array<string, string|int|null> $datos ya validados */
    public function editar(string $id, array $datos, Request $request): void
    {
        $this->sinRepetir($datos, function () use ($id, $datos, $request): void {
            $cliente = Cliente::lockForUpdate()->findOrFail($id);
            $antes = $this->foto($cliente);
            $cliente->update($datos);
            if ($antes !== $this->foto($cliente)) {
                $this->registrar('MODIFICO', $cliente, $antes, $this->foto($cliente), $request);
            }
        });
    }

    public function cambiarEstado(string $id, bool $activo, Request $request): void
    {
        DB::transaction(function () use ($id, $activo, $request): void {
            $cliente = Cliente::lockForUpdate()->findOrFail($id);
            $nuevo = $activo ? 'ACTIVO' : 'INACTIVO';
            if ($cliente->estado === $nuevo) {
                return;
            }
            $antes = $this->foto($cliente);
            $cliente->forceFill(['estado' => $nuevo])->save();
            $this->registrar($activo ? 'ACTIVO' : 'DESACTIVO', $cliente, $antes, $this->foto($cliente), $request);
        });
    }

    /** La base decide si el documento se repite, aunque dos personas guarden a la vez. */
    private function sinRepetir(array $datos, Closure $accion): mixed
    {
        try {
            return DB::transaction($accion);
        } catch (UniqueConstraintViolationException) {
            $otro = Cliente::where('tipo_documento', $datos['tipo_documento'])->where('numero_documento', $datos['numero_documento'])->first();
            $quien = "Ya tiene registrado el {$datos['tipo_documento']} {$datos['numero_documento']}: {$otro?->razon_social}.";
            throw new ErrorDeNegocio('CLIENTE_REPETIDO', $quien.($otro?->estado === 'INACTIVO'
                ? ' Está inactivo. Búsquelo en la lista y actívelo en vez de crear otro.'
                : ' Búsquelo en la lista en vez de crear otro.'), 422, 'numero_documento');
        }
    }

    private function foto(Cliente $cliente): array
    {
        return $cliente->only([...Cliente::DATOS, 'estado']);
    }

    private function registrar(string $accion, Cliente $cliente, ?array $antes, ?array $despues, Request $request): void
    {
        $this->auditoria->registrar($accion, 'cliente', $cliente->id, $request->user()->id, $antes, $despues, $request);
    }
}
