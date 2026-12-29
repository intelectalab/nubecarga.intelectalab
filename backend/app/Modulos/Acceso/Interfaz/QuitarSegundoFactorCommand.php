<?php

namespace App\Modulos\Acceso\Interfaz;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Aplicacion\SegundosFactores;
use App\Modulos\Acceso\Aplicacion\Sesiones;
use App\Modulos\Acceso\Infraestructura\BuscadorDeTenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class QuitarSegundoFactorCommand extends Command
{
    protected $signature = 'usuario:quitar-segundo-factor {correo}';

    protected $description = 'Para el único administrador de una empresa que perdió el celular y sus códigos. Confirme antes su identidad';

    public function handle(BuscadorDeTenant $buscador, ContextoTenant $contexto, SegundosFactores $factores, Sesiones $sesiones, Auditoria $auditoria): int
    {
        $correo = Usuario::normalizarCorreo($this->argument('correo'));
        $tenant = $buscador->porCorreo($correo);
        $quitado = $tenant !== null && $contexto->durante($tenant, fn () => DB::transaction(function () use ($correo, $factores, $sesiones, $auditoria): bool {
            $usuario = Usuario::where('email', $correo)->firstOrFail();
            if (! $factores->borrar($usuario)) {
                return false;
            }
            $auditoria->registrar('QUITO_SEGUNDO_FACTOR', 'usuario', $usuario->id, null, ['segundo_factor' => true],
                ['segundo_factor' => false, 'sesiones_cerradas' => $sesiones->cerrarTodas($usuario)]);

            return true;
        }));
        $quitado ? $this->info('Segundo factor quitado y sesiones cerradas.') : $this->error('Ese correo no tiene un segundo factor activo. No se cambió nada.');

        return $quitado ? self::SUCCESS : self::FAILURE;
    }
}
