<?php

namespace App\Compartido\Tenencia;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * La empresa con la que se trabaja ahora. Se fija a partir de la sesión, nunca de lo que envía el navegador.
 * La lleva también a PostgreSQL, que es quien bloquea las filas de otras empresas.
 */
final class ContextoTenant
{
    private ?string $id = null;

    public function id(): ?string
    {
        return $this->id;
    }

    public function idObligatorio(): string
    {
        return $this->id ?? throw new SinTenant;
    }

    public function fijar(string $id): void
    {
        if (! Str::isUuid($id)) {
            throw new InvalidArgumentException('El identificador de la empresa no es válido.');
        }

        $this->cambiar($id);
    }

    public function limpiar(): void
    {
        $this->cambiar(null);
    }

    /**
     * Trabaja con una empresa y al terminar vuelve a la que había. Para tareas en cola.
     *
     * @template T
     *
     * @param  callable(): T  $accion
     * @return T
     */
    public function durante(string $id, callable $accion): mixed
    {
        $anterior = $this->id;
        $this->fijar($id);
        try {
            return $accion();
        } finally {
            $this->cambiar($anterior);
        }
    }

    /** Vuelve a fijar la empresa cuando la conexión se abre o se reabre. */
    public function aplicarA(Connection $conexion): void
    {
        $conexion->select("SELECT set_config('app.tenant_id', ?, false)", [$this->id ?? '']);
    }

    private function cambiar(?string $id): void
    {
        $this->id = $id;

        // Si todavía no hay conexión, se aplica al abrirla (AppServiceProvider).
        $conexion = DB::connection();
        if ($conexion->getRawPdo() instanceof \PDO) {
            $this->aplicarA($conexion);
        }
    }
}
