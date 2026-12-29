<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Aplicacion\CrearEmpresa;
use App\Modulos\Acceso\Dominio\Ruc;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;

final class CrearEmpresaCommand extends Command
{
    protected $signature = 'empresa:crear {ruc} {razon_social} {administrador : Nombre de la persona} {correo}';

    protected $description = 'Da de alta una empresa e invita por correo a su administrador';

    public function handle(CrearEmpresa $crear, ContextoTenant $contexto): int
    {
        $datos = array_map(trim(...), array_intersect_key($this->arguments(), array_flip(['ruc', 'razon_social', 'administrador', 'correo'])));
        $revision = Validator::make($datos, [
            'razon_social' => ['required', 'max:200'],
            'administrador' => ['required', 'max:120'],
            'correo' => ['required', 'max:254', 'email'],
        ]);
        if (! Ruc::esValido($datos['ruc'])) {
            $this->error("El RUC {$datos['ruc']} no es válido. Revise sus 11 dígitos.");

            return self::FAILURE;
        }
        if ($revision->fails()) {
            $this->error($revision->errors()->first());

            return self::FAILURE;
        }

        try {
            $crear->ejecutar($datos['ruc'], $datos['razon_social'], $datos['administrador'], $datos['correo']);
        } catch (UniqueConstraintViolationException) {
            $this->error('Ese RUC o ese correo ya está registrado. No se creó nada.');

            return self::FAILURE;
        } finally {
            $contexto->limpiar();
        }
        $this->info("Empresa creada. Se envió la invitación a {$datos['correo']}.");

        return self::SUCCESS;
    }
}
