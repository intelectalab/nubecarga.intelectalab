<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Modulos\Acceso\Dominio\RolBase;

final readonly class DatosDeUsuario
{
    /**
     * @param  list<string>  $sucursales
     * @param  array<string, bool>  $excepciones  permiso => permitido
     */
    public function __construct(
        public string $nombre,
        public RolBase $rol,
        public bool $todasLasSucursales,
        public array $sucursales,
        public array $excepciones,
    ) {}

    /** @return list<string> */
    public function sucursalesQueCuentan(): array
    {
        return $this->todasLasSucursales ? [] : array_values(array_unique($this->sucursales));
    }

    /** El administrador tiene todo: no lleva excepciones. */
    public function excepcionesQueCuentan(): array
    {
        $excepciones = $this->rol === RolBase::Administrador ? [] : $this->excepciones;
        ksort($excepciones);

        return $excepciones;
    }
}
