<?php

namespace App\Modulos\Tarifario\Infraestructura;

use Illuminate\Support\Facades\DB;

/** Listas cerradas del producto: la empresa no agrega valores (doc 48). */
final class CatalogoDeTarifas
{
    /** @var array<string, string>|null */
    private ?array $cargas = null;

    /** @var array<string, object>|null */
    private ?array $recargos = null;

    /** @return array<string, object{codigo: string, nombre: string, tipo_carga: ?string}> por código */
    public function recargos(): array
    {
        return $this->recargos ??= DB::table('tipo_recargo')->orderBy('orden')->get()->keyBy('codigo')->all();
    }

    /** @return array<string, string> código => nombre */
    public function cargas(): array
    {
        return $this->cargas ??= DB::table('tipo_carga')->orderBy('orden')->pluck('nombre', 'codigo')->all();
    }

    /** @return list<string> combinaciones de la norma vigente, como T3S3 */
    public function unidades(): array
    {
        $hoy = now('America/Lima')->toDateString();

        return DB::table('configuracion_vehicular AS c')->join('tarifario_referencial_mtc AS n', 'n.id', '=', 'c.tarifario_id')
            ->where('n.anexo', 3)->where('n.estado', '<>', 'BORRADOR')->where('n.fecha_inicio_vigencia', '<=', $hoy)
            ->where(fn ($c) => $c->whereNull('n.fecha_fin_vigencia')->orWhere('n.fecha_fin_vigencia', '>=', $hoy))
            ->orderBy('c.codigo')->pluck('c.codigo')->all();
    }
}
