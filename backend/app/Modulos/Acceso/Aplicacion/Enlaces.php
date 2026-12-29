<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Dominio\Codigo;
use App\Modulos\Acceso\Dominio\ReglaDeClave;
use App\Modulos\Acceso\Infraestructura\BuscadorDeTenant;
use App\Modulos\Acceso\Infraestructura\ControlDeIntentos;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoConEnlace;
use App\Modulos\Acceso\Infraestructura\Modelos\EnlaceAcceso;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/** Enlaces de un solo uso para crear la contraseña. */
final class Enlaces
{
    public function __construct(
        private readonly BuscadorDeTenant $buscador,
        private readonly ContextoTenant $contexto,
        private readonly Sesiones $sesiones,
        private readonly ControlDeIntentos $intentos,
        private readonly Auditoria $auditoria,
    ) {}

    /** Crea un enlace, anula los anteriores y lo envía. */
    public function enviar(Usuario $usuario, string $tipo): void
    {
        $codigo = Codigo::nuevo();
        DB::transaction(function () use ($usuario, $tipo, $codigo): void {
            $this->anular($usuario);
            EnlaceAcceso::create([
                'usuario_id' => $usuario->id,
                'tipo' => $tipo,
                'codigo_hash' => $codigo->huella,
                'vence' => $tipo === 'INVITACION'
                    ? now()->addDays(config('acceso.invitacion_dias'))
                    : now()->addMinutes(config('acceso.recuperacion_minutos')),
            ]);
        });

        // El código va después de #: el navegador no lo manda a ningún servidor ni queda en sus registros.
        $direccion = config('acceso.url_web').'/crear-contrasena#'.$codigo->texto;
        Mail::to($usuario->email)->send(new CorreoConEnlace($tipo, $usuario->nombre, $usuario->tenant->nombre(), $direccion));
    }

    public function consultar(#[\SensitiveParameter] string $codigo): EnlaceAcceso
    {
        $codigo = Codigo::desde($codigo);
        $tenant = $this->buscador->porEnlace($codigo);
        if ($tenant === null) {
            throw $this->vencido();
        }
        $this->contexto->fijar($tenant);

        $enlace = EnlaceAcceso::with('usuario.tenant', 'usuario.rol')->where('codigo_hash', $codigo->huella)
            ->whereNull('usado_en')->where('vence', '>', now())->first();
        $usuario = $enlace?->usuario;
        if ($usuario === null || $usuario->estado === 'SUSPENDIDO' || $usuario->tenant?->estado !== 'ACTIVO') {
            throw $this->vencido();
        }

        return $enlace;
    }

    public function crearClave(#[\SensitiveParameter] string $codigo, #[\SensitiveParameter] string $clave, Request $request): void
    {
        $enlace = $this->consultar($codigo);
        $usuario = $enlace->usuario;
        $problema = ReglaDeClave::problema($clave, $usuario->email, config('acceso.clave_minimo'), config('acceso.clave_maximo'));
        if ($problema !== null) {
            throw new ErrorDeNegocio('CLAVE_NO_SIRVE', $problema, 422, 'clave');
        }
        $huella = Hash::make($clave);

        DB::transaction(function () use ($enlace, $usuario, $huella, $request): void {
            // Si dos personas lo usan a la vez, solo una lo logra.
            $usado = EnlaceAcceso::whereKey($enlace->id)->whereNull('usado_en')->update(['usado_en' => now()]);
            if ($usado !== 1) {
                throw $this->vencido();
            }
            $antes = $usuario->estado;
            $usuario->forceFill(['password_hash' => $huella, 'estado' => 'ACTIVO'])->save();
            $this->anular($usuario);
            $cerradas = $this->sesiones->cerrarTodas($usuario);
            $this->auditoria->registrar(
                $enlace->tipo === 'INVITACION' ? 'ACEPTO_INVITACION' : 'CAMBIO_CONTRASENA',
                'usuario', $usuario->id, $usuario->id,
                ['estado' => $antes], ['estado' => 'ACTIVO', 'sesiones_cerradas' => $cerradas], $request,
            );
        });
        $this->intentos->limpiar($usuario->email, $request->ip());
    }

    private function anular(Usuario $usuario): void
    {
        EnlaceAcceso::where('usuario_id', $usuario->id)->whereNull('usado_en')->update(['usado_en' => now()]);
    }

    private function vencido(): ErrorDeNegocio
    {
        return new ErrorDeNegocio('ENLACE_VENCIDO', 'Este enlace ya no sirve. Venció o ya se usó. Pida uno nuevo.', 410);
    }
}
