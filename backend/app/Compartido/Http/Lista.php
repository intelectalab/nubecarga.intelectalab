<?php

namespace App\Compartido\Http;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Lo común a todas las listas: búsqueda sin tildes, orden permitido y paginación, sobre la tabla completa. */
final class Lista
{
    /** @param list<string> $ordenes */
    public static function reglas(array $ordenes): array
    {
        return [
            'buscar' => ['nullable', 'string', 'max:100'],
            'orden' => ['nullable', Rule::in($ordenes)],
            'direccion' => ['nullable', Rule::in(['asc', 'desc'])],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ];
    }

    /** @param list<string> $columnas escritas en el código, nunca recibidas */
    public static function buscar(Builder $consulta, ?string $texto, array $columnas): void
    {
        $texto = trim($texto ?? '');
        if ($texto === '') {
            return;
        }
        // «perez» encuentra a «Pérez».
        $patron = '%'.addcslashes($texto, '\\%_').'%';
        $limpio = fn (string $x) => "translate(lower({$x}), 'áéíóúüñ', 'aeiouun')";
        $consulta->where(function (Builder $c) use ($columnas, $limpio, $patron): void {
            foreach ($columnas as $columna) {
                $c->orWhereRaw($limpio($columna).' LIKE '.$limpio('?'), [$patron]);
            }
        });
    }

    /** El desempate evita que una fila se repita entre páginas. */
    public static function ordenar(Builder $consulta, string $columna, string $direccion, string $desempate): void
    {
        $consulta->orderByRaw($columna.' '.($direccion === 'desc' ? 'desc' : 'asc').' NULLS LAST')->orderBy($desempate);
    }

    public static function responder(Builder $consulta, array $filtros, Closure $fila, array $extra = []): JsonResponse
    {
        $pagina = $consulta->paginate($filtros['por_pagina'] ?? 20, page: $filtros['pagina'] ?? 1);

        return new JsonResponse([
            'data' => array_map($fila, $pagina->items()),
            'meta' => ['pagina' => $pagina->currentPage(), 'paginas' => $pagina->lastPage(), 'por_pagina' => $pagina->perPage(), 'total' => $pagina->total()] + $extra,
        ]);
    }
}
