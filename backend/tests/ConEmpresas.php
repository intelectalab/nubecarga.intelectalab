<?php

namespace Tests;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Acceso\Infraestructura\Modelos\Rol;
use App\Modulos\Acceso\Infraestructura\Modelos\Sucursal;
use App\Modulos\Acceso\Infraestructura\Modelos\Tenant;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Infraestructura\Modelos\UsuarioSucursal;
use App\Modulos\Acceso\Interfaz\SesionController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Una empresa con su administrador, y ayudas para entrar como cualquier persona. */
trait ConEmpresas
{
    protected const CLAVE = 'camión rojo en Puno';

    protected string $tenant;

    protected Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withCredentials();
        [$this->tenant, $this->admin] = $this->empresa();
    }

    protected function contexto(): ContextoTenant
    {
        return $this->app->make(ContextoTenant::class);
    }

    protected function empresa(): array
    {
        $base = '20'.random_int(10000000, 99999999);
        $t = new Tenant(['ruc' => $base.Ruc::digito($base), 'razon_social' => "Empresa {$base}", 'fecha_alta' => now()]);
        $t->id = $t->newUniqueId();
        $this->contexto()->durante($t->id, fn () => $t->save());

        return [$t->id, $this->persona('ADMINISTRADOR', 'Mariela Rojas', [], $t->id)];
    }

    protected function persona(string $rol, string $nombre, array $sucursales = [], ?string $tenant = null, string $estado = 'ACTIVO'): Usuario
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, function () use ($rol, $nombre, $sucursales, $estado): Usuario {
            $u = new Usuario(['nombre' => $nombre, 'email' => Str::lower(Str::random(12)).'@ejemplo.pe']);
            $u->forceFill(['rol_id' => Rol::where('codigo', $rol)->value('id'), 'estado' => $estado, 'password_hash' => Hash::make(self::CLAVE), 'todas_las_sucursales' => $sucursales === []])->save();
            foreach ($sucursales as $s) {
                UsuarioSucursal::create(['usuario_id' => $u->id, 'sucursal_id' => $s]);
            }

            return $u;
        });
    }

    protected function sucursal(string $nombre, ?string $tenant = null): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Sucursal::create(['nombre' => $nombre])->id);
    }

    /** Ingresa de verdad y deja su sesión en las siguientes peticiones. */
    protected function como(Usuario $u): static
    {
        $r = $this->postJson('/api/v1/sesiones', ['correo' => $u->email, 'clave' => self::CLAVE])->assertOk();
        $this->app['auth']->forgetGuards();

        return $this->withUnencryptedCookie(SesionController::ACCESO, $r->getCookie(SesionController::ACCESO, false)->getValue());
    }

    protected function pedir(string $metodo, string $ruta, array $datos = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($metodo, "/api/v1{$ruta}", $datos);
    }

    protected function auditoria(): array
    {
        return $this->contexto()->durante($this->tenant, fn () => DB::table('log_auditoria')->orderBy('fecha_hora')->pluck('accion')->all());
    }
}
