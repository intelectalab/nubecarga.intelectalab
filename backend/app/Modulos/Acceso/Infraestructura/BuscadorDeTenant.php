<?php

namespace App\Modulos\Acceso\Infraestructura;

use App\Modulos\Acceso\Dominio\Codigo;
use Illuminate\Support\Facades\DB;

/**
 * Averigua a qué empresa pertenece un correo o un código cuando todavía no hay sesión.
 * PostgreSQL solo deja ver la fila que coincide exactamente (política «busqueda_exacta»).
 */
final class BuscadorDeTenant
{
    public function porCorreo(string $correo): ?string
    {
        return $this->buscar($correo, 'SELECT tenant_id FROM usuario WHERE email = ? AND deleted_at IS NULL', 1);
    }

    public function porAcceso(Codigo $codigo): ?string
    {
        return $this->buscar($codigo->huella, 'SELECT tenant_id FROM sesion WHERE acceso_hash = ?', 1);
    }

    public function porRefresco(Codigo $codigo): ?string
    {
        return $this->buscar($codigo->huella, 'SELECT tenant_id FROM sesion WHERE refresco_hash = ? OR refresco_anterior_hash = ?', 2);
    }

    public function porEnlace(Codigo $codigo): ?string
    {
        return $this->buscar($codigo->huella, 'SELECT tenant_id FROM enlace_acceso WHERE codigo_hash = ?', 1);
    }

    private function buscar(string $valor, string $sql, int $veces): ?string
    {
        return DB::transaction(function () use ($valor, $sql, $veces): ?string {
            DB::select("SELECT set_config('app.busqueda', ?, true)", [$valor]);
            $fila = DB::selectOne($sql, array_fill(0, $veces, $valor));
            DB::select("SELECT set_config('app.busqueda', '', true)");

            return $fila?->tenant_id;
        });
    }
}
