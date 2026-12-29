<?php

namespace Tests\Feature\Modulos;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoConEnlace;
use App\Modulos\Acceso\Infraestructura\Modelos\Usuario;
use App\Modulos\Acceso\Interfaz\SesionController;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class AccesoTest extends CasoConBase
{
    private const CLAVE = 'camión rojo en Puno';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withCredentials();
    }

    private function contexto(): ContextoTenant
    {
        return $this->app->make(ContextoTenant::class);
    }

    /** Crea la empresa con el comando real y devuelve el correo de su administrador. */
    private function invitar(): string
    {
        $base = '20'.random_int(10000000, 99999999);
        $correo = Str::lower(Str::random(12)).'@ejemplo.pe';
        $this->artisan('empresa:crear', ['ruc' => $base.Ruc::digito($base), 'razon_social' => "Empresa {$base}", 'administrador' => 'Ana', 'correo' => $correo])
            ->assertSuccessful();

        return $correo;
    }

    private function conCuenta(): string
    {
        $correo = $this->invitar();
        $this->postJson('/api/v1/enlaces-acceso/clave', ['codigo' => $this->ultimoCodigo(), 'clave' => self::CLAVE])->assertOk();

        return $correo;
    }

    private function ultimoCodigo(): string
    {
        return Str::after(Mail::sent(CorreoConEnlace::class)->last()->direccion, '#');
    }

    private function ingresar(string $correo, string $clave = self::CLAVE, string $ip = '10.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/sesiones', ['correo' => $correo, 'clave' => $clave]);
    }

    private function codigos(TestResponse $r): array
    {
        return array_map(fn ($n) => $r->getCookie($n, false)->getValue(), ['acceso' => SesionController::ACCESO, 'refresco' => SesionController::REFRESCO]);
    }

    private function actual(string $acceso): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withUnencryptedCookie(SesionController::ACCESO, $acceso)->getJson('/api/v1/sesiones/actual');
    }

    private function renovar(string $refresco): TestResponse
    {
        return $this->withUnencryptedCookie(SesionController::REFRESCO, $refresco)->postJson('/api/v1/sesiones/renovacion');
    }

    private function usuario(string $correo): object
    {
        $u = null;
        DB::transaction(function () use ($correo, &$u): void {
            DB::select("SELECT set_config('app.busqueda', ?, true)", [$correo]);
            $u = DB::selectOne('SELECT * FROM usuario WHERE email = ?', [$correo]);
        });

        return $u;
    }

    #[Test]
    public function el_recorrido_completo_de_la_invitacion_a_la_salida(): void
    {
        $correo = $this->invitar();
        $this->postJson('/api/v1/enlaces-acceso/consulta', ['codigo' => $this->ultimoCodigo()])->assertOk()
            ->assertJsonPath('data.correo', $correo)->assertJsonPath('data.rol', 'Administrador')->assertJsonPath('data.tipo', 'INVITACION');
        $this->postJson('/api/v1/enlaces-acceso/clave', ['codigo' => $this->ultimoCodigo(), 'clave' => self::CLAVE])->assertOk();

        $codigos = $this->codigos($this->ingresar(' '.Str::upper($correo))->assertOk());
        $this->actual($codigos['acceso'])->assertOk()->assertJsonPath('data.usuario.correo', $correo)->assertJsonMissingPath('data.usuario.password_hash');

        $this->app['auth']->forgetGuards();
        $this->deleteJson('/api/v1/sesiones/actual')->assertOk();
        $this->actual($codigos['acceso'])->assertUnauthorized()->assertJsonPath('error.codigo', 'SESION_REQUERIDA');
        $this->renovar($codigos['refresco'])->assertUnauthorized();

        $this->contexto()->fijar($this->usuario($correo)->tenant_id);
        $this->assertEqualsCanonicalizing(['CREO', 'INVITO', 'ACEPTO_INVITACION', 'INGRESO', 'SALIO'], DB::table('log_auditoria')->pluck('accion')->all());
    }

    #[Test]
    public function las_cookies_no_se_leen_desde_la_pagina_ni_viajan_a_otros_sitios(): void
    {
        $r = $this->ingresar($this->conCuenta())->assertOk();
        foreach ([SesionController::ACCESO, SesionController::REFRESCO] as $nombre) {
            $c = $r->getCookie($nombre, false);
            $this->assertTrue($c->isHttpOnly() && $c->isSecure() && $c->getSameSite() === 'strict');
            $this->assertStringNotContainsString($c->getValue(), $r->getContent());
        }
    }

    #[Test]
    public function en_la_base_no_queda_ningun_secreto_utilizable(): void
    {
        $correo = $this->conCuenta();
        $enlace = $this->ultimoCodigo();
        $codigos = $this->codigos($this->ingresar($correo));
        $this->contexto()->fijar($this->usuario($correo)->tenant_id);

        $todo = json_encode([DB::table('usuario')->get(), DB::table('sesion')->get(), DB::table('enlace_acceso')->get(), DB::table('log_auditoria')->get()]);
        foreach ([$enlace, ...array_values($codigos), self::CLAVE] as $secreto) {
            $this->assertStringNotContainsString($secreto, $todo);
        }
        $this->assertStringStartsWith('$argon2id$', $this->usuario($correo)->password_hash);
    }

    #[Test]
    public function un_correo_inventado_recibe_la_misma_respuesta_que_uno_real(): void
    {
        $real = $this->conCuenta();
        $inventado = 'nadie-'.Str::random(8).'@ejemplo.pe';

        for ($i = 0; $i < 6; $i++) {
            $a = $this->ingresar($real, 'equivocada del todo');
            $b = $this->ingresar($inventado, 'equivocada del todo');
            $this->assertSame([$a->status(), $a->json()], [$b->status(), $b->json()]);
        }
        $a = $this->postJson('/api/v1/recuperaciones', ['correo' => $real]);
        $b = $this->postJson('/api/v1/recuperaciones', ['correo' => $inventado]);
        $this->assertSame([202, $a->json()], [$b->status(), $b->json()]);
        Mail::assertNotSent(CorreoConEnlace::class, fn ($c) => $c->hasTo($inventado));
    }

    #[Test]
    public function a_los_cinco_fallos_se_pausa_y_la_siguiente_pausa_es_mas_larga(): void
    {
        $correo = $this->conCuenta();
        $this->ingresar($correo, 'mala')->assertUnauthorized()
            ->assertJsonPath('error.mensaje', 'El correo o la contraseña no son correctos. Le quedan 4 intentos antes de una pausa de 5 minutos.');
        $this->ingresar($correo, 'mala');
        $this->ingresar($correo, 'mala');
        $this->assertStringContainsString('Le queda 1 intento antes', $this->ingresar($correo, 'mala')->json('error.mensaje'));
        $this->ingresar($correo, 'mala')->assertTooManyRequests()->assertJsonPath('error.codigo', 'INGRESO_EN_PAUSA')->assertHeader('Retry-After', 300);
        $this->ingresar($correo)->assertTooManyRequests();
        $this->ingresar($correo, self::CLAVE, '10.0.0.2')->assertOk(); // un extraño no deja fuera a la persona

        $this->travel(5)->minutes();
        $this->travel(1)->seconds();
        for ($i = 0; $i < 5; $i++) {
            $r = $this->ingresar($correo, 'mala');
        }
        $r->assertHeader('Retry-After', 900);
        $this->travel(16)->minutes();
        $this->ingresar($correo)->assertOk();
    }

    #[Test]
    public function cambiar_de_ip_no_permite_probar_sin_fin(): void
    {
        $correo = $this->conCuenta();
        for ($i = 1; $i <= 25; $i++) {
            $this->ingresar($correo, 'mala', "10.1.0.{$i}");
        }
        $this->ingresar($correo, self::CLAVE, '10.2.0.1')->assertTooManyRequests();
    }

    #[Test]
    public function el_enlace_sirve_una_sola_vez_y_el_nuevo_anula_al_anterior(): void
    {
        $correo = $this->conCuenta();
        $usado = $this->ultimoCodigo();
        $this->postJson('/api/v1/enlaces-acceso/clave', ['codigo' => $usado, 'clave' => self::CLAVE])->assertGone();

        $this->postJson('/api/v1/recuperaciones', ['correo' => $correo])->assertAccepted();
        $primero = $this->ultimoCodigo();
        $this->postJson('/api/v1/recuperaciones', ['correo' => $correo])->assertAccepted();
        $this->postJson('/api/v1/enlaces-acceso/consulta', ['codigo' => $primero])->assertGone()->assertJsonPath('error.codigo', 'ENLACE_VENCIDO');
        $this->postJson('/api/v1/enlaces-acceso/consulta', ['codigo' => $this->ultimoCodigo()])->assertOk();

        $this->travel(61)->minutes();
        $this->postJson('/api/v1/enlaces-acceso/consulta', ['codigo' => $this->ultimoCodigo()])->assertGone();
    }

    #[Test]
    public function cambiar_la_contrasena_cierra_las_sesiones_abiertas(): void
    {
        $correo = $this->conCuenta();
        $codigos = $this->codigos($this->ingresar($correo));
        $this->postJson('/api/v1/recuperaciones', ['correo' => $correo]);
        $this->postJson('/api/v1/enlaces-acceso/clave', ['codigo' => $this->ultimoCodigo(), 'clave' => 'corta'])
            ->assertUnprocessable()->assertJsonPath('error.campo', 'clave');
        $this->postJson('/api/v1/enlaces-acceso/clave', ['codigo' => $this->ultimoCodigo(), 'clave' => 'otra frase bien larga'])->assertOk();

        $this->actual($codigos['acceso'])->assertUnauthorized();
        $this->renovar($codigos['refresco'])->assertUnauthorized();
        $this->ingresar($correo)->assertUnauthorized();
        $this->ingresar($correo, 'otra frase bien larga')->assertOk();
    }

    #[Test]
    public function la_sesion_se_renueva_y_un_codigo_repetido_la_cierra(): void
    {
        $c1 = $this->codigos($this->ingresar($this->conCuenta()));
        $this->travel(16)->minutes();
        $this->actual($c1['acceso'])->assertUnauthorized();
        $c2 = $this->codigos($this->renovar($c1['refresco'])->assertOk());
        $this->actual($c2['acceso'])->assertOk();

        $this->renovar($c1['refresco'])->assertConflict(); // dos pestañas a la vez
        $this->actual($c2['acceso'])->assertOk();
        $this->travel(31)->seconds();
        $this->renovar($c1['refresco'])->assertUnauthorized(); // alguien copió el código
        $this->actual($c2['acceso'])->assertUnauthorized();
        $this->renovar($c2['refresco'])->assertUnauthorized();
    }

    #[Test]
    public function la_sesion_se_cierra_sin_uso_y_tambien_a_los_siete_dias(): void
    {
        $correo = $this->conCuenta();
        $c = $this->codigos($this->ingresar($correo));
        $this->travel(13)->hours();
        $this->renovar($c['refresco'])->assertUnauthorized();

        $c = $this->codigos($this->ingresar($correo));
        for ($h = 0; $h < 168; $h += 11) {
            $this->travel(11)->hours();
            $r = $this->renovar($c['refresco']);
            if ($r->status() !== 200) {
                break;
            }
            $c = $this->codigos($r);
        }
        $r->assertUnauthorized();
        $this->assertGreaterThan(140, $h);
    }

    #[Test]
    public function suspender_corta_el_acceso_al_instante(): void
    {
        $correo = $this->conCuenta();
        $c = $this->codigos($this->ingresar($correo));
        $this->contexto()->fijar($this->usuario($correo)->tenant_id);
        Usuario::where('email', $correo)->update(['estado' => 'SUSPENDIDO']);
        $this->contexto()->limpiar();

        $this->actual($c['acceso'])->assertUnauthorized();
        $this->renovar($c['refresco'])->assertUnauthorized();
        $this->ingresar($correo)->assertForbidden()->assertJsonPath('error.codigo', 'ACCESO_SUSPENDIDO');
        $this->ingresar($correo, 'mala')->assertJsonPath('error.codigo', 'INGRESO_INCORRECTO');
    }

    #[Test]
    public function cada_sesion_ve_solo_su_empresa(): void
    {
        [$a, $b] = [$this->conCuenta(), $this->conCuenta()];
        $tenants = [$this->usuario($a)->tenant_id, $this->usuario($b)->tenant_id];
        $this->assertNotSame(...$tenants);
        $this->actual($this->codigos($this->ingresar($a))['acceso'])->assertJsonPath('data.usuario.correo', $a);
        $this->actual($this->codigos($this->ingresar($b))['acceso'])->assertJsonPath('data.usuario.correo', $b);

        $this->contexto()->fijar($tenants[0]);
        foreach (['tenant' => 'id', 'usuario' => 'tenant_id', 'sesion' => 'tenant_id', 'enlace_acceso' => 'tenant_id', 'log_auditoria' => 'tenant_id'] as $tabla => $columna) {
            $this->assertSame([$tenants[0]], DB::table($tabla)->distinct()->pluck($columna)->all(), $tabla);
        }
    }

    #[Test]
    public function sin_empresa_no_se_puede_listar_ni_modificar_por_la_busqueda(): void
    {
        $correo = $this->conCuenta();
        foreach (['tenant', 'usuario', 'sesion', 'enlace_acceso', 'log_auditoria'] as $tabla) {
            $this->assertSame(0, DB::table($tabla)->count(), $tabla);
        }

        DB::transaction(function () use ($correo): void {
            DB::select("SELECT set_config('app.busqueda', ?, true)", [$correo]);
            $this->assertSame(1, DB::table('usuario')->count());
            $this->assertSame(0, DB::table('usuario')->update(['nombre' => 'robado']));
        });
        $this->assertSame(0, DB::table('usuario')->count());
    }

    #[Test]
    public function la_app_no_puede_alterar_la_auditoria_ni_los_roles_ni_la_empresa(): void
    {
        $this->contexto()->fijar($this->usuario($this->conCuenta())->tenant_id);
        foreach (['UPDATE log_auditoria SET accion = NULL', 'DELETE FROM log_auditoria', "UPDATE rol SET nombre = 'x'", "UPDATE tenant SET estado = 'ACTIVO'"] as $sql) {
            try {
                DB::statement($sql);
                $this->fail($sql);
            } catch (QueryException $e) {
                $this->assertSame('42501', $e->getCode());
            }
        }
    }

    #[Test]
    public function otra_pagina_no_puede_hacer_cambios(): void
    {
        $this->withHeader('Sec-Fetch-Site', 'cross-site')->postJson('/api/v1/sesiones/renovacion')->assertForbidden();
        $this->flushHeaders();
        $this->call('POST', '/api/v1/sesiones', [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{"correo":"a@b.pe","clave":"x"}')->assertForbidden();
    }

    #[Test]
    public function el_navegador_no_puede_inventar_su_ip(): void
    {
        $correo = $this->conCuenta();
        $this->withHeader('X-Forwarded-For', '6.6.6.6')->ingresar($correo)->assertOk();
        $this->contexto()->fijar($this->usuario($correo)->tenant_id);
        $this->assertSame(['10.0.0.1'], DB::table('sesion')->pluck('ip')->all());
    }

    #[Test]
    public function un_correo_no_puede_estar_en_dos_empresas(): void
    {
        $correo = $this->invitar();
        $this->artisan('empresa:crear', ['ruc' => '20131312955', 'razon_social' => 'Otra', 'administrador' => 'Beto', 'correo' => Str::upper($correo)])->assertFailed();
        $this->artisan('empresa:crear', ['ruc' => '20131312956', 'razon_social' => 'Otra', 'administrador' => 'Beto', 'correo' => 'x@ejemplo.pe'])->assertFailed();
        Mail::assertSentCount(1);
    }

    #[Test]
    public function no_se_reciben_mas_de_tres_correos_por_hora(): void
    {
        $correo = $this->conCuenta();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/recuperaciones', ['correo' => $correo])->assertAccepted();
        }
        Mail::assertSentCount(1 + 3);
    }

    #[Test]
    public function el_correo_no_ejecuta_html_del_nombre(): void
    {
        $html = (new CorreoConEnlace('INVITACION', '<script>x</script>', 'A & B', 'https://ejemplo.pe/#c'))->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('vence en 7 días', $html);
        $this->assertStringContainsString('alt="NubeCarga"', $html);
        $this->assertSame(3, substr_count($html, 'https://ejemplo.pe/#c')); // botón, enlace y dirección escrita
    }
}
