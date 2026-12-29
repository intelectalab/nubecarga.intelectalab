<?php

namespace App\Modulos\Acceso\Aplicacion;

use App\Compartido\Auditoria\Auditoria;
use App\Compartido\Http\ErrorDeNegocio;
use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Dominio\Codigo;
use App\Modulos\Acceso\Dominio\CodigoTemporal;
use App\Modulos\Acceso\Infraestructura\Modelos\CodigoRespaldo;
use App\Modulos\Acceso\Infraestructura\Modelos\SegundoFactor;
use App\Modulos\Acceso\Infraestructura\Modelos\Sesion;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Segundo factor opcional: cada persona lo activa con su app; quien gestiona usuarios se lo puede quitar. */
final class SegundosFactores
{
    private const RESPALDOS = 8;

    public function __construct(
        private readonly ContextoTenant $contexto,
        private readonly Sesiones $sesiones,
        private readonly IntentosDeCodigo $intentos,
        private readonly Auditoria $auditoria,
    ) {}

    public function activo(Usuario $usuario): ?SegundoFactor
    {
        return SegundoFactor::where('usuario_id', $usuario->id)->whereNotNull('confirmado_en')->first();
    }

    /** Tras la contraseña: recuerda por unos minutos quién está entrando. No es una sesión. */
    public function dejarPendiente(Usuario $usuario): IngresoPendiente
    {
        $codigo = Codigo::nuevo();
        Cache::put($this->clave($codigo), [
            'tenant' => $usuario->tenant_id,
            'usuario' => $usuario->id,
            'version' => $this->version($usuario),
        ], now()->addMinutes(config('acceso.segundo_factor_minutos')));

        return new IngresoPendiente($codigo->texto);
    }

    public function completarIngreso(#[\SensitiveParameter] string $pendiente, #[\SensitiveParameter] string $texto, Request $request): CodigosDeSesion
    {
        $clave = $this->clave(Codigo::desde($pendiente));
        $datos = Cache::get($clave);
        if (! is_array($datos)) {
            throw $this->vencido();
        }
        $this->contexto->fijar($datos['tenant']);
        $usuario = Usuario::with('tenant', 'rol')->find($datos['usuario']);
        // Si cambió la contraseña o lo suspendieron mientras tanto, empieza de nuevo.
        if (! $usuario?->puedeIngresar() || ! hash_equals($datos['version'], $this->version($usuario))) {
            Cache::forget($clave);
            throw $this->vencido();
        }

        $factor = $this->activo($usuario);
        if ($factor === null) {
            Cache::forget($clave);
            throw $this->vencido();
        }
        $this->exigirCodigo($usuario, $factor, $texto, $request);
        // Solo una petición se lleva el ingreso pendiente.
        if (Cache::pull($clave) === null) {
            throw $this->vencido();
        }

        return DB::transaction(function () use ($usuario, $request): CodigosDeSesion {
            $codigos = $this->sesiones->abrir($usuario, $request);
            $this->auditoria->registrar('INGRESO', 'usuario', $usuario->id, $usuario->id, despues: ['segundo_factor' => true], request: $request);

            return $codigos;
        });
    }

    /** Pide la contraseña: una sesión olvidada en otro equipo no basta para activarlo. */
    public function empezar(Usuario $usuario, #[\SensitiveParameter] string $contrasena, Request $request): SegundoFactor
    {
        $this->rechazarSiYaEstaActivo($usuario);
        $this->intentos->exigir($usuario, 'clave', 'La contraseña no es correcta.', $request, fn () => Hash::check($contrasena, $usuario->password_hash));

        return $this->enTurno($usuario, function () use ($usuario): SegundoFactor {
            $this->rechazarSiYaEstaActivo($usuario);
            SegundoFactor::where('usuario_id', $usuario->id)->delete();

            return SegundoFactor::create(['usuario_id' => $usuario->id, 'secreto' => CodigoTemporal::secretoNuevo()]);
        });
    }

    /** @return list<string> códigos de respaldo: es la única vez que se muestran */
    public function confirmar(Usuario $usuario, Sesion $actual, #[\SensitiveParameter] string $texto, Request $request): array
    {
        $this->rechazarSiYaEstaActivo($usuario);
        $factor = SegundoFactor::where('usuario_id', $usuario->id)->first();
        if ($factor === null) {
            throw new ErrorDeNegocio('SEGUNDO_FACTOR_SIN_EMPEZAR', 'Primero escanee el código con su app. Empiece de nuevo.', 409);
        }
        $this->intentos->exigir($usuario, 'codigo', 'El código no es correcto. Revise que la hora de su celular sea automática.', $request,
            fn () => $this->sirveCodigoTemporal($factor, $this->limpio($texto)));

        return $this->enTurno($usuario, function () use ($usuario, $factor, $actual, $request): array {
            if (SegundoFactor::whereKey($factor->id)->whereNull('confirmado_en')->update(['confirmado_en' => now()]) !== 1) {
                throw new ErrorDeNegocio('SEGUNDO_FACTOR_SIN_EMPEZAR', 'La activación cambió en otra ventana. Empiece de nuevo.', 409);
            }
            $cerradas = Sesion::where('usuario_id', $usuario->id)->whereKeyNot($actual->id)->whereNull('revocada_en')->update(['revocada_en' => now()]);
            $this->auditoria->registrar('ACTIVO_SEGUNDO_FACTOR', 'usuario', $usuario->id, $usuario->id, ['segundo_factor' => false], ['segundo_factor' => true, 'sesiones_cerradas' => $cerradas], $request);

            return $this->crearRespaldos($factor);
        });
    }

    /** @return list<string> */
    public function renovarRespaldos(Usuario $usuario, #[\SensitiveParameter] string $texto, Request $request): array
    {
        $factor = $this->exigirActivo($usuario);
        $this->exigirCodigo($usuario, $factor, $texto, $request);

        return $this->enTurno($usuario, function () use ($usuario, $factor, $request): array {
            $this->auditoria->registrar('RENOVO_CODIGOS_DE_RESPALDO', 'usuario', $usuario->id, $usuario->id, request: $request);

            return $this->crearRespaldos($factor);
        });
    }

    public function desactivar(Usuario $usuario, #[\SensitiveParameter] string $texto, Request $request): void
    {
        $factor = $this->exigirActivo($usuario);
        $this->exigirCodigo($usuario, $factor, $texto, $request);
        DB::transaction(function () use ($usuario, $request): void {
            $this->borrar($usuario);
            $this->auditoria->registrar('DESACTIVO_SEGUNDO_FACTOR', 'usuario', $usuario->id, $usuario->id, ['segundo_factor' => true], ['segundo_factor' => false], $request);
        });
    }

    /** Sin comprobar código: solo para quien gestiona usuarios o el comando interno, que ya revisaron el permiso. */
    public function borrar(Usuario $usuario): bool
    {
        $factores = SegundoFactor::where('usuario_id', $usuario->id);
        CodigoRespaldo::whereIn('segundo_factor_id', (clone $factores)->select('id'))->delete();
        $activo = (clone $factores)->whereNotNull('confirmado_en')->exists();
        $factores->delete();

        return $activo;
    }

    private function exigirActivo(Usuario $usuario): SegundoFactor
    {
        return $this->activo($usuario) ?? throw new ErrorDeNegocio('SEGUNDO_FACTOR_INACTIVO', 'No tiene el segundo factor activado. Recargue la página.', 409);
    }

    private function rechazarSiYaEstaActivo(Usuario $usuario): void
    {
        if ($this->activo($usuario) !== null) {
            throw new ErrorDeNegocio('SEGUNDO_FACTOR_YA_ACTIVO', 'Ya tiene el segundo factor activado. Recargue la página.', 409);
        }
    }

    private function exigirCodigo(Usuario $usuario, SegundoFactor $factor, #[\SensitiveParameter] string $texto, Request $request): void
    {
        $texto = $this->limpio($texto);
        $this->intentos->exigir($usuario, 'codigo', 'El código no es correcto o ya se usó.', $request, fn () => strlen($texto) === 6
            ? $this->sirveCodigoTemporal($factor, $texto)
            : $this->sirveRespaldo($factor, $texto));
    }

    private function sirveCodigoTemporal(SegundoFactor $factor, string $codigo): bool
    {
        $paso = CodigoTemporal::pasoValido($factor->secreto, $codigo, now()->getTimestamp());

        // La condición va en la misma instrucción: el mismo código no sirve dos veces, ni a la vez.
        return $paso !== null && SegundoFactor::whereKey($factor->id)->where('ultimo_paso', '<', $paso)->update(['ultimo_paso' => $paso]) === 1;
    }

    private function sirveRespaldo(SegundoFactor $factor, string $codigo): bool
    {
        return CodigoRespaldo::where('segundo_factor_id', $factor->id)->where('codigo_hash', $this->huella($codigo))
            ->whereNull('usado_en')->update(['usado_en' => now()]) === 1;
    }

    /** @return list<string> */
    private function crearRespaldos(SegundoFactor $factor): array
    {
        CodigoRespaldo::where('segundo_factor_id', $factor->id)->delete();
        $codigos = [];
        for ($i = 0; $i < self::RESPALDOS; $i++) {
            $codigo = substr(CodigoTemporal::base32(random_bytes(10)), 0, 12);
            CodigoRespaldo::create(['segundo_factor_id' => $factor->id, 'codigo_hash' => $this->huella($codigo)]);
            $codigos[] = implode('-', str_split($codigo, 4));
        }

        return $codigos;
    }

    private function enTurno(Usuario $usuario, \Closure $accion): mixed
    {
        return DB::transaction(function () use ($usuario, $accion): mixed {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["segundo-factor:{$usuario->id}"]);

            return $accion();
        });
    }

    private function limpio(string $texto): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $texto));
    }

    private function huella(#[\SensitiveParameter] string $codigo): string
    {
        return hash_hmac('sha256', $codigo, config('app.key'));
    }

    private function version(Usuario $usuario): string
    {
        return hash('sha256', (string) $usuario->password_hash);
    }

    private function clave(Codigo $codigo): string
    {
        return "ingreso:pendiente:{$codigo->huella}";
    }

    private function vencido(): ErrorDeNegocio
    {
        return new ErrorDeNegocio('INGRESO_VENCIDO', 'Pasó demasiado tiempo. Escriba otra vez su correo y contraseña.', 401);
    }
}
