<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Dominio\RolBase;
use App\Modulos\Acceso\Infraestructura\Modelos\PermisoEmpresa;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioPermiso;

/** Qué puede hacer cada persona. Se calcula en cada petición: un cambio vale al instante. */
final class Permisos
{
    /** @return list<string> */
    public function de(Usuario $usuario): array
    {
        $rol = RolBase::from($usuario->rol->codigo);

        return Permiso::resultantes($rol, $this->empresa($rol), $this->excepciones($usuario));
    }

    public function tiene(Usuario $usuario, Permiso $permiso): bool
    {
        return in_array($permiso->value, $this->de($usuario), true);
    }

    /** @return array<string, bool> */
    public function empresa(RolBase $rol): array
    {
        return PermisoEmpresa::where('rol_codigo', $rol->value)->pluck('permitido', 'permiso')->all();
    }

    /** @return array<string, bool> */
    public function excepciones(Usuario $usuario): array
    {
        return UsuarioPermiso::where('usuario_id', $usuario->id)->pluck('permitido', 'permiso')->all();
    }
}
