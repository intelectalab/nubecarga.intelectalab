<?php

namespace Tests\Feature\Modulos;

use App\Compartido\Tenencia\ContextoTenant;
use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoConEnlace;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoDeCambio;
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
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class UsuariosTest extends CasoConBase
{
    private const CLAVE = 'camión rojo en Puno';

    private string $tenant;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withCredentials();
        [$this->tenant, $this->admin] = $this->empresa();
    }

    private function contexto(): ContextoTenant
    {
        return $this->app->make(ContextoTenant::class);
    }

    private function empresa(): array
    {
        $base = '20'.random_int(10000000, 99999999);
        $t = new Tenant(['ruc' => $base.Ruc::digito($base), 'razon_social' => "Empresa {$base}", 'fecha_alta' => now()]);
        $t->id = $t->newUniqueId();
        $this->contexto()->durante($t->id, fn () => $t->save());

        return [$t->id, $this->persona('ADMINISTRADOR', 'Mariela Rojas', [], $t->id)];
    }

    private function persona(string $rol, string $nombre, array $sucursales = [], ?string $tenant = null, string $estado = 'ACTIVO'): Usuario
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

    private function sucursal(string $nombre, ?string $tenant = null): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Sucursal::create(['nombre' => $nombre])->id);
    }

    /** Ingresa de verdad y deja su sesión en las siguientes peticiones. */
    private function como(Usuario $u): static
    {
        $r = $this->postJson('/api/v1/sesiones', ['correo' => $u->email, 'clave' => self::CLAVE])->assertOk();
        $this->app['auth']->forgetGuards();

        return $this->withUnencryptedCookie(SesionController::ACCESO, $r->getCookie(SesionController::ACCESO, false)->getValue());
    }

    private function pedir(string $metodo, string $ruta, array $datos = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($metodo, "/api/v1{$ruta}", $datos);
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['nombre' => 'Carlos Benites', 'rol' => 'OPERACIONES', 'todas_las_sucursales' => true, 'sucursales' => [], 'excepciones' => []];
    }

    private function auditoria(): array
    {
        return $this->contexto()->durante($this->tenant, fn () => DB::table('log_auditoria')->orderBy('fecha_hora')->pluck('accion')->all());
    }

    #[Test]
    public function solo_quien_gestiona_usuarios_entra_y_el_intento_queda_anotado(): void
    {
        $otro = $this->persona('TALLER', 'Raúl');
        $rutas = [['GET', '/usuarios'], ['GET', '/usuarios/resumen'], ['GET', '/usuarios/opciones'], ['GET', '/usuarios/exportacion'], ['POST', '/usuarios'],
            ['GET', "/usuarios/{$otro->id}"], ['PUT', "/usuarios/{$otro->id}"], ['POST', "/usuarios/{$otro->id}/invitacion"], ['POST', "/usuarios/{$otro->id}/suspension"],
            ['DELETE', "/usuarios/{$otro->id}/suspension"], ['DELETE', "/usuarios/{$otro->id}/sesiones"], ['GET', '/permisos'], ['PUT', '/permisos/OPERACIONES/VER_MARGENES']];
        foreach ($rutas as [$metodo, $ruta]) {
            $this->pedir($metodo, $ruta)->assertUnauthorized();
        }
        foreach (['OPERACIONES', 'CONTABILIDAD', 'TALLER'] as $rol) {
            $this->como($this->persona($rol, $rol));
            foreach ($rutas as [$metodo, $ruta]) {
                $this->pedir($metodo, $ruta)->assertForbidden()->assertJsonPath('error.codigo', 'SIN_PERMISO');
            }
        }
        $this->assertCount(3 * count($rutas), array_keys($this->auditoria(), 'INTENTO_SIN_PERMISO', true));
    }

    #[Test]
    public function ninguna_ruta_deja_ver_ni_tocar_a_otra_empresa(): void
    {
        [$ajena, $adminAjeno] = $this->empresa();
        $victima = $this->persona('OPERACIONES', 'Víctima', [], $ajena);
        $sucursalAjena = $this->sucursal('Ajena', $ajena);
        $this->como($this->admin);

        $lista = $this->pedir('GET', '/usuarios?por_pagina=100&buscar=')->assertOk();
        $this->assertSame([$this->admin->id], array_column($lista->json('data'), 'id'));
        $this->assertSame(0, $this->pedir('GET', '/usuarios?buscar=ejemplo.pe&rol=OPERACIONES')->json('meta.total'));
        $this->assertSame(1, $this->pedir('GET', '/usuarios/resumen')->json('data.activos'));
        $this->assertSame([], $this->pedir('GET', '/usuarios/opciones')->json('data.sucursales'));

        foreach ([$victima, $adminAjeno] as $u) {
            $this->pedir('GET', "/usuarios/{$u->id}")->assertNotFound();
            $this->pedir('PUT', "/usuarios/{$u->id}", $this->datos())->assertNotFound();
            $this->pedir('POST', "/usuarios/{$u->id}/invitacion")->assertNotFound();
            $this->pedir('POST', "/usuarios/{$u->id}/suspension")->assertNotFound();
            $this->pedir('DELETE', "/usuarios/{$u->id}/suspension")->assertNotFound();
            $this->pedir('DELETE', "/usuarios/{$u->id}/sesiones")->assertNotFound();
        }
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => 'n1@ejemplo.pe', 'todas_las_sucursales' => false, 'sucursales' => [$sucursalAjena]]))->assertUnprocessable();
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => 'n2-'.Str::random(6).'@ejemplo.pe', 'tenant_id' => $ajena]))->assertCreated();
        $this->contexto()->durante($ajena, fn () => $this->assertSame(2, Usuario::count()));
    }

    #[Test]
    public function invitar_crea_a_la_persona_y_le_llega_su_enlace(): void
    {
        $lima = $this->sucursal('Lima');
        $correo = Str::random(10).'@Ejemplo.pe';
        $id = $this->como($this->admin)->pedir('POST', '/usuarios', $this->datos([
            'correo' => $correo, 'todas_las_sucursales' => false, 'sucursales' => [$lima], 'excepciones' => ['VER_MARGENES' => true],
        ]))->assertCreated()->json('data.id');

        Mail::assertSent(CorreoConEnlace::class, fn ($c) => $c->hasTo(Str::lower($correo)) && $c->tipo === 'INVITACION');
        $this->pedir('GET', "/usuarios/{$id}")->assertJsonPath('data.estado', 'INVITADO')->assertJsonPath('data.sucursales.0.nombre', 'Lima')->assertJsonPath('data.excepciones.VER_MARGENES', true);

        $codigo = Str::after(Mail::sent(CorreoConEnlace::class)->last()->direccion, '#');
        $this->pedir('POST', '/enlaces-acceso/clave', ['codigo' => $codigo, 'clave' => self::CLAVE])->assertOk();
        $nuevo = $this->contexto()->durante($this->tenant, fn () => Usuario::find($id));
        $permisos = $this->como($nuevo)->pedir('GET', '/sesiones/actual')->json('data.permisos');
        $this->assertContains('VER_MARGENES', $permisos);
        $this->assertNotContains('GESTIONAR_USUARIOS', $permisos);

        $this->como($this->admin)->pedir('POST', "/usuarios/{$id}/invitacion")->assertConflict();
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => $correo]))->assertUnprocessable()->assertJsonPath('error.codigo', 'CORREO_EN_USO');
    }

    #[Test]
    public function un_correo_de_otra_empresa_no_se_puede_invitar_ni_se_dice_de_quien_es(): void
    {
        [, $ajeno] = $this->empresa();
        $r = $this->como($this->admin)->pedir('POST', '/usuarios', $this->datos(['correo' => $ajeno->email]))->assertUnprocessable();
        $this->assertSame('Ese correo no se puede usar. Pida a la persona otro correo.', $r->json('error.mensaje'));
        $this->pedir('GET', '/usuarios')->assertOk()->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function nadie_da_ni_toca_permisos_que_no_tiene(): void
    {
        $jefe = $this->persona('OPERACIONES', 'Jefa');
        $contador = $this->persona('CONTABILIDAD', 'Pedro');
        $this->como($this->admin)->pedir('PUT', "/usuarios/{$jefe->id}", $this->datos(['nombre' => 'Jefa', 'excepciones' => ['GESTIONAR_USUARIOS' => true]]))->assertOk();

        $this->como($jefe);
        $this->pedir('GET', '/usuarios')->assertOk();
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => 'a@ejemplo.pe', 'rol' => 'ADMINISTRADOR']))->assertForbidden();
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => 'a@ejemplo.pe', 'excepciones' => ['CAMBIAR_TARIFA' => true]]))->assertForbidden();
        $this->pedir('PUT', "/usuarios/{$jefe->id}", $this->datos(['nombre' => 'Jefa', 'rol' => 'ADMINISTRADOR']))->assertForbidden()->assertJsonPath('error.codigo', 'ES_USTED');
        $this->pedir('PUT', "/usuarios/{$jefe->id}", $this->datos(['nombre' => 'Jefa', 'excepciones' => ['GESTIONAR_USUARIOS' => true, 'CAMBIAR_TARIFA' => true]]))->assertForbidden();
        $this->pedir('POST', "/usuarios/{$this->admin->id}/suspension")->assertForbidden()->assertJsonPath('error.codigo', 'TIENE_MAS_PERMISOS');
        $this->pedir('PUT', "/usuarios/{$contador->id}", $this->datos())->assertForbidden();
        $this->pedir('PUT', '/permisos/OPERACIONES/VER_MARGENES', ['permitido' => true])->assertForbidden();
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => Str::random(8).'@ejemplo.pe']))->assertCreated();
    }

    #[Test]
    public function el_administrador_no_puede_dejar_a_la_empresa_sin_administrador(): void
    {
        $this->como($this->admin);
        $this->pedir('POST', "/usuarios/{$this->admin->id}/suspension")->assertForbidden();
        $this->pedir('PUT', "/usuarios/{$this->admin->id}", $this->datos(['nombre' => 'Mariela']))->assertForbidden();
        $this->pedir('PUT', "/usuarios/{$this->admin->id}", $this->datos(['nombre' => 'Mariela R.', 'rol' => 'ADMINISTRADOR']))->assertOk();
        $this->pedir('GET', "/usuarios/{$this->admin->id}")->assertJsonPath('data.nombre', 'Mariela R.');
    }

    #[Test]
    public function quien_esta_limitado_a_una_sucursal_solo_gestiona_esa(): void
    {
        [$lima, $arequipa] = [$this->sucursal('Lima'), $this->sucursal('Arequipa')];
        $jefe = $this->persona('OPERACIONES', 'Jefa Lima', [$lima]);
        $deLima = $this->persona('OPERACIONES', 'De Lima', [$lima]);
        $deAmbas = $this->persona('OPERACIONES', 'De Ambas', [$lima, $arequipa]);
        $deArequipa = $this->persona('OPERACIONES', 'De Arequipa', [$arequipa]);
        $this->como($this->admin)->pedir('PUT', "/usuarios/{$jefe->id}", $this->datos(['nombre' => 'Jefa Lima', 'todas_las_sucursales' => false, 'sucursales' => [$lima], 'excepciones' => ['GESTIONAR_USUARIOS' => true]]))->assertOk();

        $this->como($jefe);
        $this->assertEqualsCanonicalizing([$jefe->id, $deLima->id, $deAmbas->id], array_column($this->pedir('GET', '/usuarios')->json('data'), 'id'));
        $this->assertSame(['Lima'], array_column($this->pedir('GET', '/usuarios/opciones')->json('data.sucursales'), 'nombre'));
        $this->pedir('GET', "/usuarios/{$deArequipa->id}")->assertNotFound();
        $this->pedir('POST', "/usuarios/{$deAmbas->id}/suspension")->assertForbidden();
        $this->pedir('POST', "/usuarios/{$deLima->id}/suspension")->assertOk();
        foreach ([['todas_las_sucursales' => true], ['todas_las_sucursales' => false, 'sucursales' => [$arequipa]]] as $s) {
            $this->pedir('POST', '/usuarios', $this->datos($s + ['correo' => 'x@ejemplo.pe']))->assertForbidden();
        }
        $this->pedir('POST', '/usuarios', $this->datos(['correo' => 'x@ejemplo.pe', 'todas_las_sucursales' => false]))->assertUnprocessable()->assertJsonPath('error.campo', 'sucursales');
    }

    #[Test]
    public function suspender_saca_a_la_persona_y_reactivar_la_devuelve(): void
    {
        $u = $this->persona('OPERACIONES', 'Carlos');
        $acceso = $this->postJson('/api/v1/sesiones', ['correo' => $u->email, 'clave' => self::CLAVE])->getCookie(SesionController::ACCESO, false)->getValue();
        $this->como($this->admin);
        $this->assertSame(2, $this->pedir('GET', '/usuarios/resumen')->json('data.sesiones_abiertas'));
        $this->pedir('POST', "/usuarios/{$u->id}/suspension")->assertOk();
        $this->withUnencryptedCookie(SesionController::ACCESO, $acceso)->pedir('GET', '/sesiones/actual')->assertUnauthorized();

        $this->como($this->admin)->pedir('DELETE', "/usuarios/{$u->id}/suspension")->assertOk();
        $this->como($u)->pedir('GET', '/sesiones/actual')->assertOk();
        $this->como($this->admin)->pedir('DELETE', "/usuarios/{$u->id}/sesiones")->assertOk()->assertJsonPath('data.cerradas', 1);
        $this->assertEmpty(array_diff(['SUSPENDIO', 'REACTIVO', 'CERRO_SESIONES'], $this->auditoria()));
    }

    #[Test]
    public function suspender_a_un_invitado_anula_su_enlace(): void
    {
        $id = $this->como($this->admin)->pedir('POST', '/usuarios', $this->datos(['correo' => Str::random(9).'@ejemplo.pe']))->json('data.id');
        $codigo = Str::after(Mail::sent(CorreoConEnlace::class)->last()->direccion, '#');
        $this->pedir('POST', "/usuarios/{$id}/suspension")->assertOk();
        $this->pedir('POST', '/enlaces-acceso/consulta', ['codigo' => $codigo])->assertGone();
        $this->pedir('DELETE', "/usuarios/{$id}/suspension")->assertOk();
        $this->pedir('GET', "/usuarios/{$id}")->assertJsonPath('data.estado', 'INVITADO');
        Mail::assertSent(CorreoConEnlace::class, 2);
    }

    #[Test]
    public function la_empresa_decide_si_operaciones_ve_margenes(): void
    {
        $ops = $this->persona('OPERACIONES', 'Carlos');
        $otroAdmin = $this->persona('ADMINISTRADOR', 'Beto');
        $ve = fn () => in_array('VER_MARGENES', $this->como($ops)->pedir('GET', '/sesiones/actual')->json('data.permisos'), true);
        $this->assertFalse($ve());
        $this->como($this->admin)->pedir('PUT', '/permisos/OPERACIONES/VER_MARGENES', ['permitido' => true])->assertOk();
        $this->assertTrue($ve());
        $this->como($this->admin)->pedir('PUT', '/permisos/OPERACIONES/CAMBIAR_TARIFA', ['permitido' => true])->assertUnprocessable();
        $this->pedir('PUT', '/permisos/OPERACIONES/INVENTADO', ['permitido' => true])->assertNotFound();
        Mail::assertSent(CorreoDeCambio::class, fn ($c) => $c->hasTo($otroAdmin->email) && str_contains($c->que, 'dio a Operaciones el permiso «Ver márgenes y rentabilidad»'));
        Mail::assertNotSent(CorreoDeCambio::class, fn ($c) => $c->hasTo($this->admin->email));
    }

    #[Test]
    public function la_lista_busca_filtra_ordena_y_pagina_en_toda_la_tabla(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->persona($i % 2 ? 'OPERACIONES' : 'TALLER', sprintf('Persona %02d', $i));
        }
        $this->persona('CONTABILIDAD', 'José Pérez 100%', [], null, 'SUSPENDIDO');
        $this->como($this->admin);
        $nombres = fn (string $q) => array_column($this->pedir('GET', "/usuarios?{$q}")->assertOk()->json('data'), 'nombre');

        $this->assertSame(['José Pérez 100%'], $nombres('buscar=jose+perez'));
        $this->assertSame(['José Pérez 100%'], $nombres('buscar=100%25'));
        $this->assertSame([], $nombres('buscar=Persona_01'));
        $this->assertSame(['José Pérez 100%'], $nombres('estado=SUSPENDIDO'));
        $this->assertCount(6, $nombres('rol=TALLER'));
        $this->assertSame(['Mariela Rojas'], $nombres('acceso=HOY'));
        $this->assertCount(13, $nombres('acceso=NUNCA'));
        $this->assertSame(['Persona 12', 'Persona 11'], array_slice($nombres('orden=nombre&direccion=desc&por_pagina=10'), 0, 2));
        $this->assertSame(['Persona 09', 'Persona 10', 'Persona 11', 'Persona 12'], $nombres('por_pagina=10&pagina=2'));
        $this->assertSame('Mariela Rojas', $nombres('orden=ultimo_acceso&direccion=desc')[0]);
        $this->pedir('GET', '/usuarios?orden=password_hash')->assertUnprocessable();
        $this->pedir('GET', '/usuarios?por_pagina=100000')->assertUnprocessable();
        $this->assertStringNotContainsString('argon2id', $this->pedir('GET', '/usuarios')->getContent());
    }

    #[Test]
    public function el_excel_respeta_los_filtros_y_no_ejecuta_formulas(): void
    {
        $this->persona('TALLER', '=HYPERLINK("http://malo.example","clic")');
        $this->persona('OPERACIONES', 'Carlos');
        $r = $this->como($this->admin)->pedir('GET', '/usuarios/exportacion?rol=TALLER')->assertOk();

        $ruta = $r->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($ruta);
        $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringNotContainsString('<f>', $hoja);
        $lector = new Reader;
        $lector->open($ruta);
        $filas = [];
        foreach ($lector->getSheetIterator() as $h) {
            foreach ($h->getRowIterator() as $fila) {
                $filas[] = $fila->toArray();
            }
        }
        $lector->close();
        $texto = json_encode($filas, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Último acceso', $texto);
        $this->assertStringContainsString('HYPERLINK', $texto);
        $this->assertStringNotContainsString('Carlos', $texto);
        $this->assertContains('EXPORTO', $this->auditoria());
    }

    #[Test]
    public function conductores_y_clientes_no_entran_al_panel(): void
    {
        $this->como($this->admin)->pedir('POST', '/usuarios', $this->datos(['correo' => 'c@ejemplo.pe', 'rol' => 'CONDUCTOR']))->assertUnprocessable()->assertJsonPath('error.campo', 'rol');
        foreach (['CONDUCTOR', 'CLIENTE'] as $rol) {
            $this->postJson('/api/v1/sesiones', ['correo' => $this->persona($rol, $rol)->email, 'clave' => self::CLAVE])->assertForbidden();
        }
    }
}
