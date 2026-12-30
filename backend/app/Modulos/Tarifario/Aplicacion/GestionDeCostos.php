<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Modulos\Tarifario\Infraestructura\Modelos\CostoKm;
use Illuminate\Database\Eloquent\Model;

/** @extends GestionDeVigencias<CostoKm> */
final class GestionDeCostos extends GestionDeVigencias
{
    protected function modelo(): string
    {
        return CostoKm::class;
    }

    protected function que(): string
    {
        return 'costo';
    }

    protected function sufijo(): string
    {
        return 'COSTO';
    }

    protected function valores(): array
    {
        return ['precio_centimos'];
    }

    protected function foto(Model $r): array
    {
        return ['nombre' => $r->unidad, 'costo' => $r->precio_centimos, 'desde' => $r->vigencia_desde, 'hasta' => $r->vigencia_hasta];
    }
}
