<?php

namespace App\Modulos\Tarifario\Aplicacion;

use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Infraestructura\Modelos\Tarifa;
use Illuminate\Database\Eloquent\Model;

/** @extends GestionDeVigencias<Tarifa> */
final class GestionDeTarifas extends GestionDeVigencias
{
    protected function modelo(): string
    {
        return Tarifa::class;
    }

    protected function que(): string
    {
        return 'precio';
    }

    protected function sufijo(): string
    {
        return 'TARIFA';
    }

    protected function valores(): array
    {
        return ['modelo', 'precio_centimos'];
    }

    protected function foto(Model $t): array
    {
        return [
            'nombre' => ($t->ruta_id === null ? 'cualquier ruta' : Ruta::withTrashed()->whereKey($t->ruta_id)->value('nombre')).', '.$t->unidad,
            'convenio' => $t->cliente_id === null ? null : Cliente::withTrashed()->whereKey($t->cliente_id)->value('razon_social'),
            'tipo_carga' => $t->tipo_carga, 'cobro' => $t->modelo->value, 'precio' => $t->precio_centimos,
            'desde' => $t->vigencia_desde, 'hasta' => $t->vigencia_hasta,
        ];
    }
}
