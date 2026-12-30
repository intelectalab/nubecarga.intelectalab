<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Superadmin\Infraestructura\Correos\InvitacionAlEquipo;
use App\Modulos\Superadmin\Interfaz\SesionController;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class EquipoTest extends CasoConBase
{
    use ConSuperadmin;

    private const OTRA = 'rosa@nubecarga.test';

    private function invitar(string $rol = 'COLABORADOR'): string
    {
        $this->pedir('POST', '/superadmin/equipo', ['nombre' => 'Rosa  Ejemplo', 'correo' => ' Rosa@nubecarga.test', 'rol' => $rol])->assertCreated();

        return $this->plataforma()->table('superadmin_usuario')->where('email', self::OTRA)->value('id');
    }

    private function ultimoEnlace(): string
    {
        return Str::after(Mail::sent(InvitacionAlEquipo::class)->last()->direccion, '#');
    }

    private function activar(string $enlace): void
    {
        $this->pedir('POST', '/superadmin/activacion', ['enlace' => $enlace, 'clave' => self::FRASE, 'codigo' => $this->codigoDe(self::OTRA)])->assertOk();
        $this->travel(1)->minutes();
    }

    /** Ingresa como la otra persona y devuelve la sesión que estaba abierta. */
    private function pasarA(string $correo): void
    {
        $this->ingresar($correo)->assertOk();
    }

    private function cookieActual(): string
    {
        return $this->unencryptedCookies[SesionController::COOKIE];
    }

    #[Test]
    public function se_invita_por_correo_y_la_persona_entra_con_su_rol(): void
    {
        $this->entrar();
        $this->invitar();
        Mail::assertSent(InvitacionAlEquipo::class, fn (InvitacionAlEquipo $c) => $c->hasTo(self::OTRA) && str_contains($c->render(), 'Rosa Ejemplo') && str_contains($c->render(), '24 horas'));
        $this->pedir('GET', '/superadmin/equipo?buscar=rosa')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.estado', 'INVITADO')->assertJsonPath('data.0.rol.nombre', 'Colaborador')->assertJsonPath('data.0.soy_yo', false);
        $this->pedir('GET', '/superadmin/sesion')->assertJsonPath('data.administra', true);

        $this->activar($this->ultimoEnlace());
        $this->pasarA(self::OTRA);
        $this->pedir('GET', '/superadmin/sesion')->assertOk()->assertJsonPath('data.administra', false);
        $this->pedir('GET', '/superadmin/empresas')->assertOk();
    }

    #[Test]
    public function un_colaborador_no_puede_ver_ni_cambiar_al_equipo(): void
    {
        $this->entrar();
        $id = $this->invitar();
        $yo = $this->plataforma()->table('superadmin_usuario')->where('email', self::CORREO)->value('id');
        $this->activar($this->ultimoEnlace());
        $this->pasarA(self::OTRA);

        foreach ([['GET', ''], ['GET', '/exportacion'], ['POST', ''], ['POST', "/{$yo}/invitacion"], ['PUT', "/{$id}/rol"], ['DELETE', "/{$yo}/sesiones"], ['DELETE', "/{$yo}"]] as [$metodo, $ruta]) {
            $this->pedir($metodo, '/superadmin/equipo'.$ruta, ['rol' => 'ADMINISTRADOR'])->assertForbidden();
        }
        $this->assertSame(7, $this->plataforma()->table('superadmin_auditoria')->where('accion', 'SIN_PERMISO')->count());
        $this->assertSame('COLABORADOR', $this->plataforma()->table('superadmin_usuario')->where('id', $id)->value('rol'));
    }

    #[Test]
    public function retirar_saca_a_la_persona_al_momento_y_no_puede_volver_sola(): void
    {
        $this->entrar();
        $mia = $this->cookieActual();
        $id = $this->invitar();
        $enlace = $this->ultimoEnlace();
        $this->activar($enlace);
        $this->pasarA(self::OTRA);
        $suya = $this->cookieActual();

        $this->withUnencryptedCookie(SesionController::COOKIE, $mia);
        $this->pedir('GET', '/superadmin/equipo?buscar=rosa')->assertJsonPath('data.0.sesiones', 1);
        $this->pedir('DELETE', "/superadmin/equipo/{$id}")->assertOk();
        $this->pedir('DELETE', "/superadmin/equipo/{$id}")->assertConflict();
        $this->pedir('PUT', "/superadmin/equipo/{$id}/rol", ['rol' => 'ADMINISTRADOR'])->assertConflict();
        $this->pedir('POST', '/superadmin/equipo', ['nombre' => 'Rosa', 'correo' => self::OTRA, 'rol' => 'COLABORADOR'])->assertUnprocessable()->assertJsonPath('error.codigo', 'CORREO_REPETIDO');

        $this->withUnencryptedCookie(SesionController::COOKIE, $suya);
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();
        $this->pedir('POST', '/superadmin/ingreso', ['correo' => self::OTRA, 'clave' => self::FRASE])->assertUnauthorized();
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $enlace])->assertStatus(410);

        // Volver a invitarla no revive la sesión anterior.
        $this->withUnencryptedCookie(SesionController::COOKIE, $mia);
        $this->pedir('POST', "/superadmin/equipo/{$id}/invitacion")->assertStatus(202);
        $this->activar($this->ultimoEnlace());
        $this->withUnencryptedCookie(SesionController::COOKIE, $suya);
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();
        $this->pasarA(self::OTRA);
    }

    #[Test]
    public function restablecer_anula_la_contrasena_y_el_enlace_anterior(): void
    {
        $this->entrar();
        $id = $this->invitar();
        $primero = $this->ultimoEnlace();
        $this->pedir('POST', "/superadmin/equipo/{$id}/invitacion")->assertStatus(202);
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $primero])->assertStatus(410);
        $this->activar($this->ultimoEnlace());

        $this->pedir('POST', "/superadmin/equipo/{$id}/invitacion")->assertStatus(202);
        $this->pedir('POST', '/superadmin/ingreso', ['correo' => self::OTRA, 'clave' => self::FRASE])->assertUnauthorized();
        $this->assertSame(['INVITO_PERSONA', 'REENVIO_INVITACION', 'RESTABLECIO_ACCESO'], $this->plataforma()->table('superadmin_auditoria')->where('entidad_id', $id)->orderBy('id')->pluck('accion')->all());
    }

    #[Test]
    public function el_enlace_del_correo_vence_en_un_dia(): void
    {
        $this->entrar();
        $this->invitar();
        $this->travel(23)->hours();
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $this->ultimoEnlace()])->assertOk();
        $this->travel(61)->minutes();
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $this->ultimoEnlace()])->assertStatus(410);
    }

    #[Test]
    public function nadie_cambia_su_propio_acceso(): void
    {
        $this->entrar();
        $yo = $this->plataforma()->table('superadmin_usuario')->value('id');
        $this->pedir('DELETE', "/superadmin/equipo/{$yo}")->assertConflict()->assertJsonPath('error.codigo', 'SU_PROPIA_CUENTA');
        $this->pedir('PUT', "/superadmin/equipo/{$yo}/rol", ['rol' => 'COLABORADOR'])->assertConflict();
        $this->pedir('POST', "/superadmin/equipo/{$yo}/invitacion")->assertConflict();
        $this->pedir('GET', '/superadmin/sesion')->assertOk();
    }

    #[Test]
    public function cerrar_las_sesiones_propias_deja_la_que_se_usa(): void
    {
        $this->entrar();
        $vieja = $this->cookieActual();
        $this->travel(1)->minutes();
        $this->ingresar()->assertOk();
        $nueva = $this->cookieActual();
        $yo = $this->plataforma()->table('superadmin_usuario')->value('id');
        $this->pedir('DELETE', "/superadmin/equipo/{$yo}/sesiones")->assertOk();
        $this->pedir('GET', '/superadmin/equipo')->assertOk()->assertJsonPath('data.0.sesiones', 1)->assertJsonPath('data.0.soy_yo', true);
        $this->withUnencryptedCookie(SesionController::COOKIE, $vieja);
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();
        $this->withUnencryptedCookie(SesionController::COOKIE, $nueva);
        $this->pedir('GET', '/superadmin/sesion')->assertOk();
    }

    #[Test]
    public function el_cambio_de_rol_vale_desde_la_siguiente_accion(): void
    {
        $this->entrar();
        $mia = $this->cookieActual();
        $id = $this->invitar('ADMINISTRADOR');
        $this->activar($this->ultimoEnlace());
        $this->pasarA(self::OTRA);
        $this->pedir('GET', '/superadmin/equipo')->assertOk();
        $suya = $this->cookieActual();
        $this->withUnencryptedCookie(SesionController::COOKIE, $mia);
        $this->pedir('PUT', "/superadmin/equipo/{$id}/rol", ['rol' => 'COLABORADOR'])->assertOk();
        $this->withUnencryptedCookie(SesionController::COOKIE, $suya);
        $this->pedir('GET', '/superadmin/equipo')->assertForbidden();
    }

    #[Test]
    public function exporta_a_excel(): void
    {
        $this->entrar();
        $this->invitar();
        $this->get('/api/v1/superadmin/equipo/exportacion')->assertOk()->assertDownload();
    }

    #[Test]
    public function una_cuenta_retirada_no_puede_quedarse_con_contrasena(): void
    {
        $this->entrar();
        $this->expectException(QueryException::class);
        DB::connection('pgsql_dueno')->table('superadmin_usuario')->update(['estado' => 'RETIRADO']);
    }
}
