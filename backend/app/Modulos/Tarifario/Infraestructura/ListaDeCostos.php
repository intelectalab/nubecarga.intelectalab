<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Modulos\Tarifario\Infraestructura\Modelos\CostoKm;
use App\Modulos\Tarifario\Infraestructura\Modelos\Tarifa;

final class ListaDeCostos extends ListaDeConceptos
{
    protected function modelo(): string
    {
        return CostoKm::class;
    }

    /** Las unidades que la empresa usa: las que tienen un costo o una tarifa. Así se ve a cuáles les falta. */
    protected function conceptos(): mixed
    {
        $de = fn ($consulta) => $consulta->select('unidad AS codigo', 'unidad AS nombre', 'unidad AS orden')->whereNull('anulada_en');

        return $de(CostoKm::query())->union($de(Tarifa::query()));
    }
}
