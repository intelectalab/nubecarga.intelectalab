<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Modulos\Acceso\Aplicacion\GestionDeUsuarios;
use App\Modulos\Acceso\Aplicacion\Permisos;
use App\Modulos\Acceso\Dominio\Permiso;
use App\Modulos\Acceso\Dominio\RolBase;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PermisoController
{
    public function matriz(Request $request, Permisos $permisos): JsonResponse
    {
        $nombres = Rol::pluck('nombre', 'codigo');
        $propios = $permisos->de($request->user());
        $empresa = [];
        foreach (RolBase::cases() as $rol) {
            $empresa[$rol->value] = $permisos->empresa($rol);
        }

        return new JsonResponse(['data' => [
            'roles' => array_map(fn (RolBase $r) => ['codigo' => $r->value, 'nombre' => $nombres[$r->value]], RolBase::cases()),
            'permisos' => array_map(fn (Permiso $p) => [
                'codigo' => $p->value,
                'nombre' => $p->nombre(),
                'critico' => $p->esCritico(),
                'puede_darlo' => in_array($p->value, $propios, true),
                'roles' => array_map(fn (RolBase $r) => [
                    'rol' => $r->value,
                    'alcance' => $p->alcance($r)->value,
                    'permitido' => $empresa[$r->value][$p->value] ?? false,
                ], RolBase::cases()),
            ], Permiso::cases()),
        ], 'meta' => (object) []]);
    }

    public function configurar(Request $request, GestionDeUsuarios $gestion, RolBase $rol, Permiso $permiso): JsonResponse
    {
        $gestion->configurar($rol, $permiso, (bool) $request->validate(['permitido' => ['required', 'boolean']])['permitido'], $request);

        return new JsonResponse(['data' => (object) [], 'meta' => (object) []]);
    }
}
