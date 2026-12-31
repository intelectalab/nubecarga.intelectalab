<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Http\ErrorDeNegocio;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Support\Collection;

/** En qué sucursales puede registrar algo una persona (doc 17). */
final class SucursalesDeLaPersona
{
    /** @return Collection<int, Sucursal> */
    public function de(Usuario $actor): Collection
    {
        return ($actor->todas_las_sucursales ? Sucursal::query() : $actor->sucursales())->orderBy('sucursal.nombre')->get();
    }

    /** Solo una de las suyas. Con una sola no hace falta elegir. */
    public function elegir(Usuario $actor, ?string $elegida, string $siFalta): ?string
    {
        $suyas = $this->de($actor);
        if ($elegida !== null && ! $suyas->contains('id', $elegida)) {
            throw new ErrorDeNegocio('SUCURSAL_NO_DISPONIBLE', 'Esa sucursal no existe o no está entre las suyas. Elija otra.', 422, 'sucursal_id');
        }
        if ($elegida === null && ! $actor->todas_las_sucursales) {
            return $suyas->count() === 1 ? $suyas->first()->id : throw new ErrorDeNegocio('FALTA_LA_SUCURSAL', $siFalta, 422, 'sucursal_id');
        }

        return $elegida;
    }
}
