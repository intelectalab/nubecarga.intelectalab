<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Modulos\Tarifario\Infraestructura\Modelos\Recargo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** @extends GestionDeVigencias<Recargo> */
final class GestionDeRecargos extends GestionDeVigencias
{
    protected function modelo(): string
    {
        return Recargo::class;
    }

    protected function que(): string
    {
        return 'precio';
    }

    protected function sufijo(): string
    {
        return 'RECARGO';
    }

    protected function valores(): array
    {
        return ['forma', 'precio_centimos', 'porcentaje_centesimos'];
    }

    protected function foto(Model $r): array
    {
        return [
            'nombre' => DB::table('tipo_recargo')->where('codigo', $r->tipo)->value('nombre'), 'forma' => $r->forma->value,
            ...($r->porcentaje_centesimos === null ? ['precio' => $r->precio_centimos] : ['porcentaje' => $r->porcentaje_centesimos]),
            'desde' => $r->vigencia_desde, 'hasta' => $r->vigencia_hasta,
        ];
    }
}
