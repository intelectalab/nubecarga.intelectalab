<?php

namespace App\Modulos\Maestros\Infraestructura;

use App\Compartido\Http\Lista;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use Illuminate\Database\Eloquent\Builder;

/** Los clientes son de toda la empresa: no se separan por sucursal. */
final class ListaDeClientes
{
    public const ORDENES = ['nombre' => 'razon_social', 'documento' => 'numero_documento', 'plazo' => 'condicion_pago_dias', 'estado' => 'estado'];

    /** @param array{buscar?: ?string, documento?: ?string, departamento?: ?string, estado?: ?string, orden?: ?string, direccion?: ?string} $filtros */
    public function consulta(array $filtros): Builder
    {
        $consulta = Cliente::query()->with('distrito')
            ->when($filtros['documento'] ?? null, fn (Builder $c, string $tipo) => $c->where('tipo_documento', $tipo))
            ->when($filtros['departamento'] ?? null, fn (Builder $c, string $codigo) => $c->where('ubigeo', 'like', "{$codigo}%"))
            ->when($filtros['estado'] ?? null, fn (Builder $c, string $estado) => $c->where('estado', $estado));

        Lista::buscar($consulta, $filtros['buscar'] ?? null, ['razon_social', 'numero_documento', "coalesce(contacto_nombre, '')"]);
        Lista::ordenar($consulta, self::ORDENES[$filtros['orden'] ?? 'nombre'], $filtros['direccion'] ?? 'asc', 'id');

        return $consulta;
    }

    public function resumen(): array
    {
        $porEstado = Cliente::query()->toBase()->selectRaw('estado, count(*) AS cuantos')->groupBy('estado')->pluck('cuantos', 'estado');

        return ['activos' => (int) ($porEstado['ACTIVO'] ?? 0), 'inactivos' => (int) ($porEstado['INACTIVO'] ?? 0)];
    }
}
