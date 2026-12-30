<?php

namespace App\Modulos\Superadmin\Interfaz;

use App\Modulos\Superadmin\Aplicacion\Cuentas;
use App\Modulos\Superadmin\Infraestructura\Modelos\Superadmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CrearSuperadminCommand extends Command
{
    protected $signature = 'superadmin:crear {nombre} {correo}';

    protected $description = 'Crea una cuenta del superadmin, o reinicia la que ya existe, y muestra el enlace para activarla';

    public function handle(Cuentas $cuentas): int
    {
        $nombre = trim($this->argument('nombre'));
        $correo = mb_strtolower(trim($this->argument('correo')));
        $revision = Validator::make(compact('nombre', 'correo'), ['nombre' => ['required', 'max:120'], 'correo' => ['required', 'max:254', 'email:rfc']]);
        if ($revision->fails()) {
            $this->error($revision->errors()->first());

            return self::FAILURE;
        }
        if (Superadmin::where('email', $correo)->where('estado', 'ACTIVO')->exists()
            && ! $this->confirm("La cuenta {$correo} ya está activa. Si sigue, su contraseña y su segundo factor dejan de servir y se cierran sus sesiones. ¿Continuar?")) {
            $this->line('No se cambió nada.');

            return self::SUCCESS;
        }

        $enlace = $cuentas->preparar($nombre, $correo);
        $this->info('Abra este enlace para crear la contraseña y el segundo factor. Sirve una sola vez y vence en '.config('superadmin.activacion_minutos').' minutos:');
        $this->line($enlace);

        return self::SUCCESS;
    }
}
