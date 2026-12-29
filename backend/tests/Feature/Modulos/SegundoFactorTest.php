<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Dominio\CodigoTemporal;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoDeCambio;
use App\Modulos\Acceso\Infraestructura\Modelos\SegundoFactor;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Interfaz\SesionController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class SegundoFactorTest extends CasoConBase
{
    use ConEmpresas;

    /** @return array{0: string, 1: list<string>} secreto y códigos de respaldo */
    private function activar(Usuario $u): array
    {
        $secreto = $this->como($u)->pedir('POST', '/mi-cuenta/segundo-factor', ['clave' => self::CLAVE])->assertCreated()->json('data.secreto');
        $respaldos = $this->pedir('POST', '/mi-cuenta/segundo-factor/confirmacion', ['codigo' => $this->codigo($secreto)])->assertOk()->json('data.respaldos');

        return [$secreto, $respaldos];
    }

    private function codigo(string $secreto): string
    {
        return CodigoTemporal::calcular($secreto, CodigoTemporal::paso(now()->getTimestamp()));
    }

    /** Contraseña correcta: deja lista la espera del código. */
    private function contrasena(Usuario $u): string
    {
        $r = $this->pedir('POST', '/sesiones', ['correo' => $u->email, 'clave' => self::CLAVE])->assertOk()->assertJsonPath('data.falta_segundo_factor', true);
        $this->assertNull($r->getCookie(SesionController::ACCESO, false));
        $this->assertNull($r->getCookie(SesionController::REFRESCO, false));
        $cookie = $r->getCookie(SesionController::PENDIENTE, false);
        $this->assertTrue($cookie->isHttpOnly());

        return $cookie->getValue();
    }

    private function segundo(string $pendiente, string $codigo): TestResponse
    {
        return $this->withUnencryptedCookie(SesionController::PENDIENTE, $pendiente)->pedir('POST', '/sesiones/segundo-factor', ['codigo' => $codigo]);
    }

    #[Test]
    public function activado_pide_el_codigo_y_sin_el_no_hay_sesion(): void
    {
        [$secreto, $respaldos] = $this->activar($this->admin);
        $this->assertCount(8, array_unique($respaldos));
        $this->travel(1)->minutes();
        $pendiente = $this->contrasena($this->admin);

        // La espera no abre nada por sí sola.
        $this->withUnencryptedCookie(SesionController::ACCESO, $pendiente)->pedir('GET', '/sesiones/actual')->assertUnauthorized();
        $this->withUnencryptedCookie(SesionController::REFRESCO, $pendiente)->pedir('POST', '/sesiones/renovacion')->assertUnauthorized();

        $this->segundo($pendiente, '000000')->assertUnprocessable()->assertJsonPath('error.codigo', 'CODIGO_INCORRECTO');
        $r = $this->segundo($pendiente, $this->codigo($secreto))->assertOk();
        $this->withUnencryptedCookie(SesionController::ACCESO, $r->getCookie(SesionController::ACCESO, false)->getValue())->pedir('GET', '/sesiones/actual')->assertOk();
        $this->segundo($pendiente, $respaldos[0])->assertUnauthorized();
    }

    #[Test]
    public function un_codigo_no_sirve_dos_veces(): void
    {
        [$secreto, $respaldos] = $this->activar($this->admin);
        // El que confirmó la activación tampoco se repite.
        $this->segundo($this->contrasena($this->admin), $this->codigo($secreto))->assertUnprocessable();
        $this->travel(1)->minutes();
        $this->segundo($this->contrasena($this->admin), $this->codigo($secreto))->assertOk();
        $this->segundo($this->contrasena($this->admin), $this->codigo($secreto))->assertUnprocessable();
        $this->segundo($this->contrasena($this->admin), strtolower($respaldos[0]))->assertOk();
        $this->segundo($this->contrasena($this->admin), $respaldos[0])->assertUnprocessable();
    }

    #[Test]
    public function probar_codigos_se_pausa_aunque_se_repita_la_contrasena(): void
    {
        [$secreto] = $this->activar($this->admin);
        $this->travel(1)->minutes();
        for ($i = 0; $i < 4; $i++) {
            $this->segundo($this->contrasena($this->admin), '111111')->assertUnprocessable();
        }
        $this->segundo($this->contrasena($this->admin), '111111')->assertTooManyRequests();
        $this->segundo($this->contrasena($this->admin), $this->codigo($secreto))->assertTooManyRequests();
        $this->travel(6)->minutes();
        $this->segundo($this->contrasena($this->admin), $this->codigo($secreto))->assertOk();
    }

    #[Test]
    public function la_espera_vence_y_se_anula_si_cambia_la_contrasena_o_lo_suspenden(): void
    {
        [$secreto] = $this->activar($this->admin);
        $this->travel(1)->minutes();
        $pendiente = $this->contrasena($this->admin);
        $this->travel(6)->minutes();
        $this->segundo($pendiente, $this->codigo($secreto))->assertUnauthorized();

        foreach ([['password_hash' => Hash::make(self::CLAVE)], ['estado' => 'SUSPENDIDO']] as $cambio) {
            $pendiente = $this->contrasena($this->admin);
            $this->contexto()->durante($this->tenant, fn () => Usuario::find($this->admin->id)->forceFill($cambio)->save());
            $this->segundo($pendiente, $this->codigo($secreto))->assertUnauthorized()->assertJsonPath('error.codigo', 'INGRESO_VENCIDO');
        }
    }

    #[Test]
    public function activarlo_pide_la_contrasena_y_cierra_las_otras_sesiones(): void
    {
        $otra = $this->postJson('/api/v1/sesiones', ['correo' => $this->admin->email, 'clave' => self::CLAVE])->getCookie(SesionController::ACCESO, false)->getValue();
        $this->como($this->admin)->pedir('POST', '/mi-cuenta/segundo-factor', ['clave' => 'otra contraseña'])->assertUnprocessable()->assertJsonPath('error.campo', 'clave');
        $this->pedir('POST', '/mi-cuenta/segundo-factor/confirmacion', ['codigo' => '123456'])->assertConflict();

        // Empezar sin confirmar no exige nada al ingresar.
        $this->pedir('POST', '/mi-cuenta/segundo-factor', ['clave' => self::CLAVE])->assertCreated();
        $this->como($this->admin)->pedir('GET', '/mi-cuenta/segundo-factor')->assertJsonPath('data.activo', false);

        [$secreto] = $this->activar($this->admin);
        $this->pedir('GET', '/mi-cuenta/segundo-factor')->assertOk()->assertJsonPath('data.activo', true)->assertJsonPath('data.respaldos', 8)->assertJsonMissing(['secreto' => $secreto]);
        $this->pedir('POST', '/mi-cuenta/segundo-factor', ['clave' => self::CLAVE])->assertConflict();
        $this->withUnencryptedCookie(SesionController::ACCESO, $otra)->pedir('GET', '/sesiones/actual')->assertUnauthorized();

        $guardado = $this->contexto()->durante($this->tenant, fn () => DB::table('segundo_factor')->where('usuario_id', $this->admin->id)->whereNotNull('confirmado_en')->value('secreto'));
        $this->assertStringNotContainsString($secreto, $guardado);
    }

    #[Test]
    public function desactivarlo_uno_mismo_pide_un_codigo(): void
    {
        [$secreto, $viejos] = $this->activar($this->admin);
        $this->pedir('DELETE', '/mi-cuenta/segundo-factor', ['codigo' => '222222'])->assertUnprocessable();
        $this->travel(1)->minutes();
        $nuevos = $this->pedir('POST', '/mi-cuenta/segundo-factor/respaldos', ['codigo' => $this->codigo($secreto)])->assertOk()->json('data.respaldos');
        $this->pedir('DELETE', '/mi-cuenta/segundo-factor', ['codigo' => $viejos[1]])->assertUnprocessable();
        $this->pedir('DELETE', '/mi-cuenta/segundo-factor', ['codigo' => $nuevos[1]])->assertOk();
        $this->como($this->admin)->pedir('GET', '/sesiones/actual')->assertOk();
    }

    #[Test]
    public function quien_gestiona_usuarios_se_lo_quita_a_otro_pero_no_a_si_mismo(): void
    {
        $ops = $this->persona('OPERACIONES', 'Carlos');
        $this->activar($ops);
        $this->assertTrue($this->como($this->admin)->pedir('GET', "/usuarios/{$ops->id}")->json('data.segundo_factor'));
        $this->pedir('DELETE', "/usuarios/{$ops->id}/segundo-factor")->assertOk();
        $this->pedir('DELETE', "/usuarios/{$ops->id}/segundo-factor")->assertConflict();
        $this->pedir('DELETE', "/usuarios/{$this->admin->id}/segundo-factor")->assertForbidden();
        Mail::assertSent(CorreoDeCambio::class, fn ($c) => $c->hasTo($ops->email) && $c->esSobreUsted && str_contains($c->render(), 'Mi cuenta'));
        $this->assertContains('QUITO_SEGUNDO_FACTOR', $this->auditoria());

        $this->como($ops)->pedir('DELETE', "/usuarios/{$this->admin->id}/segundo-factor")->assertForbidden();
        [, $ajeno] = $this->empresa();
        $this->activar($ajeno);
        $this->como($this->admin)->pedir('DELETE', "/usuarios/{$ajeno->id}/segundo-factor")->assertNotFound();
        $this->assertSame(0, $this->contexto()->durante($this->tenant, fn () => SegundoFactor::count()));
    }

    #[Test]
    public function el_comando_rescata_al_unico_administrador(): void
    {
        $this->activar($this->admin);
        $this->artisan('usuario:quitar-segundo-factor', ['correo' => $this->admin->email])->assertSuccessful();
        $this->como($this->admin)->pedir('GET', '/sesiones/actual')->assertOk();
        $this->artisan('usuario:quitar-segundo-factor', ['correo' => 'nadie@ejemplo.pe'])->assertFailed();
    }
}
