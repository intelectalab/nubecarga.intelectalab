<?php

namespace App\Modulos\Tarifario\Infraestructura;

use App\Modulos\Tarifario\Infraestructura\Modelos\Recargo;
use Illuminate\Support\Facades\DB;

final class ListaDeRecargos extends ListaDeConceptos
{
    protected function modelo(): string
    {
        return Recargo::class;
    }

    protected function conceptos(): mixed
    {
        return DB::table('tipo_recargo')->select('codigo', 'nombre', 'orden');
    }
}
