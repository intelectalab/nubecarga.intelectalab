<?php

namespace App\Modulos\Maestros\Infraestructura;

use App\Modulos\Maestros\Dominio\TipoDeUnidad;
use Illuminate\Support\Facades\DB;

/** Listas cerradas del producto: la empresa no agrega valores (doc 48). */
final class CatalogoDeUnidades
{
    /** @var array<string, string>|null */
    private ?array $carrocerias = null;

    /** @return list<array{codigo: string, tipo: string}> */
    public function configuraciones(): array
    {
        return DB::table('pieza_vehicular')->orderBy('tipo')->orderBy('orden')->get(['codigo', 'tipo'])->map(fn (object $p) => (array) $p)->all();
    }

    /** @return array<string, string> código => nombre */
    public function carrocerias(): array
    {
        return $this->carrocerias ??= DB::table('tipo_carroceria')->orderBy('nombre')->pluck('nombre', 'codigo')->all();
    }

    public function sirvePara(string $configuracion, TipoDeUnidad $tipo): bool
    {
        return DB::table('pieza_vehicular')->where('codigo', $configuracion)->where('tipo', $tipo->value)->exists();
    }
}
