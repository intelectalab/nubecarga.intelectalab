<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Acceso\Dominio\Ruc;
use App\Modulos\Acceso\Infraestructura\Correos\CorreoConEnlace;
use App\Modulos\Superadmin\Interfaz\SesionController;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;

class SuperadminTest extends CasoConBase
{
    use ConSuperadmin;

    private function ruc(): string
    {
        $base = '20'.random_int(10000000, 99999999);

        return $base.Ruc::digito($base);
    }

    private function datosDeEmpresa(array $cambios = []): array
    {
        return $cambios + ['ruc' => $this->ruc(), 'razon_social' => 'Transportes Nuevos SAC', 'administrador' => 'Ana Ejemplo', 'correo' => Str::lower(Str::random(10)).'@ejemplo.test'];
    }

    private function solicitudDeLaPagina(array $cambios = []): string
    {
        $this->postJson('/api/v1/solicitudes-demo', $cambios + [
            'nombre' => 'Rosa Ejemplo', 'empresa' => 'Cargas Ejemplo SAC', 'telefono' => '987 654 321', 'email' => 'rosa@ejemplo.test',
            'flota' => '5_10', 'plan_interes' => 'OPERACION', 'mensaje' => 'Necesito la guía', 'acepta' => true,
        ])->assertCreated();

        return $this->plataforma()->table('solicitud_demo')->orderByDesc('id')->value('id');
    }

    private function acciones(): array
    {
        return $this->plataforma()->table('superadmin_auditoria')->orderBy('id')->pluck('accion')->all();
    }

    #[Test]
    public function la_cuenta_se_activa_con_contrasena_y_segundo_factor_y_el_enlace_sirve_una_vez(): void
    {
        $enlace = $this->enlace();
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $enlace])->assertOk()
            ->assertJsonPath('data.correo', self::CORREO)->assertJsonStructure(['data' => ['secreto', 'imagen']]);

        $datos = ['enlace' => $enlace, 'clave' => self::FRASE, 'codigo' => $this->codigo()];
        $this->pedir('POST', '/superadmin/activacion', ['clave' => 'corta'] + $datos)->assertUnprocessable()->assertJsonPath('error.campo', 'clave');
        $this->pedir('POST', '/superadmin/activacion', ['codigo' => $this->codigo(50)] + $datos)->assertUnprocessable()->assertJsonPath('error.campo', 'codigo');
        $this->pedir('POST', '/superadmin/activacion', $datos)->assertOk();
        $this->pedir('POST', '/superadmin/activacion', $datos)->assertStatus(410);
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $enlace])->assertStatus(410);
    }

    #[Test]
    public function el_enlace_de_activacion_vence(): void
    {
        $enlace = $this->enlace();
        $this->travel(61)->minutes();
        $this->pedir('POST', '/superadmin/activacion/consulta', ['enlace' => $enlace])->assertStatus(410);
    }

    #[Test]
    public function la_contrasena_sola_no_abre_sesion(): void
    {
        $this->pedir('POST', '/superadmin/activacion', ['enlace' => $this->enlace(), 'clave' => self::FRASE, 'codigo' => $this->codigo()])->assertOk();
        $r = $this->pedir('POST', '/superadmin/ingreso', ['correo' => self::CORREO, 'clave' => self::FRASE])->assertOk();
        $this->assertNull($r->getCookie(SesionController::COOKIE, false));
        $this->withUnencryptedCookie(SesionController::COOKIE, $r->getCookie(SesionController::PENDIENTE, false)->getValue());
        $this->pedir('GET', '/superadmin/empresas')->assertUnauthorized();
    }

    #[Test]
    public function un_codigo_no_sirve_dos_veces(): void
    {
        $this->entrar();
        $this->ingresar()->assertUnprocessable()->assertJsonPath('error.codigo', 'CODIGO_INCORRECTO');
        $this->travel(1)->minutes();
        $this->ingresar()->assertOk();
    }

    #[Test]
    public function se_pausa_tras_varios_intentos_y_no_revela_si_el_correo_existe(): void
    {
        $this->pedir('POST', '/superadmin/activacion', ['enlace' => $this->enlace(), 'clave' => self::FRASE, 'codigo' => $this->codigo()])->assertOk();
        foreach ([self::CORREO, 'nadie@nubecarga.test'] as $correo) {
            $mensajes[] = $this->pedir('POST', '/superadmin/ingreso', ['correo' => $correo, 'clave' => 'otra'])->assertUnauthorized()->json('error.mensaje');
            for ($i = 0; $i < 3; $i++) {
                $this->pedir('POST', '/superadmin/ingreso', ['correo' => $correo, 'clave' => 'otra'])->assertUnauthorized();
            }
            $this->pedir('POST', '/superadmin/ingreso', ['correo' => $correo, 'clave' => 'otra'])->assertTooManyRequests();
        }
        $this->assertSame($mensajes[0], $mensajes[1]);
        $this->pedir('POST', '/superadmin/ingreso', ['correo' => self::CORREO, 'clave' => self::FRASE])->assertTooManyRequests();
        $this->assertContains('INGRESO_FALLIDO', $this->acciones());
    }

    #[Test]
    public function la_sesion_se_cierra_por_inactividad_por_tiempo_y_al_salir(): void
    {
        $this->entrar();
        $this->travel(29)->minutes();
        $this->pedir('GET', '/superadmin/sesion')->assertOk()->assertJsonPath('data.correo', self::CORREO);
        $this->travel(29)->minutes();
        $this->pedir('GET', '/superadmin/sesion')->assertOk();
        $this->travel(31)->minutes();
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();

        $this->ingresar()->assertOk();
        $this->pedir('DELETE', '/superadmin/sesion')->assertOk();
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();

        $this->travel(1)->minutes();
        $this->ingresar()->assertOk();
        $this->plataforma()->table('superadmin_sesion')->update(['vence' => now()->subSecond()]);
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();
    }

    #[Test]
    public function reiniciar_la_cuenta_cierra_sus_sesiones_y_anula_su_contrasena(): void
    {
        $this->entrar();
        $this->enlace();
        $this->pedir('GET', '/superadmin/sesion')->assertUnauthorized();
        $this->pedir('POST', '/superadmin/ingreso', ['correo' => self::CORREO, 'clave' => self::FRASE])->assertUnauthorized();
    }

    #[Test]
    public function las_sesiones_de_empresa_y_de_superadmin_no_se_mezclan(): void
    {
        $this->como($this->admin);
        foreach (['/superadmin/sesion', '/superadmin/empresas', '/superadmin/empresas/resumen', '/superadmin/empresas/exportacion', "/superadmin/empresas/{$this->tenant}", '/superadmin/solicitudes', '/superadmin/solicitudes/tablero', '/superadmin/solicitudes/exportacion', '/superadmin/auditoria', '/superadmin/auditoria/exportacion'] as $ruta) {
            $this->pedir('GET', $ruta)->assertUnauthorized();
        }
        $this->pedir('POST', '/superadmin/empresas', $this->datosDeEmpresa())->assertUnauthorized();
        $this->pedir('POST', "/superadmin/empresas/{$this->tenant}/suspension", ['motivo' => 'No pagó'])->assertUnauthorized();

        $this->defaultCookies = $this->unencryptedCookies = [];
        $this->entrar();
        foreach (['/clientes', '/unidades', '/usuarios', '/rutas', '/auditoria'] as $ruta) {
            $this->pedir('GET', $ruta)->assertUnauthorized();
        }
    }

    #[Test]
    #[TestWith(['cliente'])]
    #[TestWith(['conductor'])]
    #[TestWith(['ruta'])]
    #[TestWith(['documento_adjunto'])]
    #[TestWith(['log_auditoria'])]
    #[TestWith(['sesion'])]
    #[TestWith(['enlace_acceso'])]
    #[TestWith(['segundo_factor'])]
    #[TestWith(['sucursal'])]
    #[TestWith(['migrations'])]
    public function la_base_no_le_deja_ver_la_operacion_de_las_empresas(string $tabla): void
    {
        $this->rechaza($this->plataforma(), "SELECT * FROM {$tabla} LIMIT 1");
    }

    #[Test]
    public function la_base_tampoco_le_deja_ver_contrasenas_ni_placas_ni_borrar_ni_corregir_la_auditoria(): void
    {
        $p = $this->plataforma();
        foreach ([
            'SELECT password_hash FROM usuario', 'SELECT * FROM usuario', 'SELECT placa FROM vehiculo', 'SELECT placa FROM remolque',
            "UPDATE usuario SET estado = 'SUSPENDIDO'", "UPDATE tenant SET ruc = '20100070970'", 'DELETE FROM tenant',
            "UPDATE superadmin_auditoria SET detalle = 'x'", 'DELETE FROM superadmin_auditoria', 'DELETE FROM solicitud_demo',
            "UPDATE solicitud_demo SET consentimiento_texto = 'x'", "UPDATE solicitud_nota SET texto = 'x'", 'SET ROLE nubecarga_dueno',
        ] as $sql) {
            $this->rechaza($p, $sql);
        }
    }

    #[Test]
    public function el_sistema_de_los_clientes_no_ve_nada_del_superadmin(): void
    {
        foreach (['superadmin_usuario', 'superadmin_sesion', 'superadmin_auditoria', 'solicitud_nota', 'solicitud_demo'] as $tabla) {
            $this->rechaza(DB::connection('pgsql'), "SELECT * FROM {$tabla} LIMIT 1");
        }
        [$otra] = $this->empresa();
        $this->contexto()->fijar($this->tenant);
        $this->assertSame([$this->tenant], DB::table('tenant')->pluck('id')->all());
        $this->assertSame(0, DB::table('usuario')->where('tenant_id', $otra)->count());
    }

    private function rechaza(Connection $conexion, string $sql): void
    {
        try {
            $conexion->statement($sql);
        } catch (QueryException $e) {
            $this->assertSame('42501', $e->getCode(), $sql);

            return;
        }
        $this->fail("PostgreSQL debió rechazar: {$sql}");
    }

    #[Test]
    public function crea_una_empresa_e_invita_a_su_administrador(): void
    {
        $this->entrar();
        $datos = $this->datosDeEmpresa();
        $id = $this->pedir('POST', '/superadmin/empresas', $datos)->assertCreated()->json('data.id');

        Mail::assertSent(CorreoConEnlace::class, fn (CorreoConEnlace $c) => $c->hasTo($datos['correo']) && $c->tipo === 'INVITACION');
        $this->pedir('GET', "/superadmin/empresas/{$id}")->assertOk()
            ->assertJsonPath('data.usuarios', 1)->assertJsonPath('data.unidades', 0)->assertJsonPath('data.estado', 'ACTIVO')
            ->assertJsonPath('data.administradores.0.estado', 'INVITADO')->assertJsonPath('data.historial.0.accion', 'Creó la empresa');

        $this->pedir('POST', '/superadmin/empresas', ['correo' => 'otro@ejemplo.test'] + $datos)->assertUnprocessable()->assertJsonPath('error.campo', 'ruc');
        $this->pedir('POST', '/superadmin/empresas', ['ruc' => $this->ruc()] + $datos)->assertUnprocessable()->assertJsonPath('error.campo', 'correo');
        $this->pedir('POST', '/superadmin/empresas', $this->datosDeEmpresa(['ruc' => '20100070971']))->assertUnprocessable()->assertJsonPath('error.campo', 'ruc');
        $this->assertSame(1, $this->plataforma()->table('superadmin_auditoria')->where('accion', 'CREO_EMPRESA')->count());
    }

    #[Test]
    public function reenvia_la_invitacion_solo_si_falta_aceptarla(): void
    {
        $this->entrar();
        $id = $this->pedir('POST', '/superadmin/empresas', $this->datosDeEmpresa())->json('data.id');
        $persona = $this->pedir('GET', "/superadmin/empresas/{$id}")->json('data.administradores.0.id');
        $this->pedir('POST', "/superadmin/empresas/{$id}/invitaciones/{$persona}")->assertStatus(202);
        Mail::assertSentCount(2);
        $this->pedir('POST', "/superadmin/empresas/{$this->tenant}/invitaciones/{$this->admin->id}")->assertConflict();
        $this->pedir('POST', "/superadmin/empresas/{$id}/invitaciones/{$this->admin->id}")->assertNotFound();
    }

    #[Test]
    public function suspender_corta_el_ingreso_de_toda_la_empresa_y_reactivar_lo_devuelve(): void
    {
        [$otra, $otroAdmin] = $this->empresa();
        $this->entrar();
        $this->como($this->admin);
        $this->pedir('GET', '/usuarios')->assertOk();

        $ruta = "/superadmin/empresas/{$this->tenant}/suspension";
        $this->pedir('POST', $ruta)->assertUnprocessable()->assertJsonPath('error.campo', 'motivo');
        $this->pedir('POST', $ruta, ['motivo' => 'Pidió una pausa'])->assertOk();
        $this->pedir('POST', $ruta, ['motivo' => 'Pidió una pausa'])->assertConflict();

        // Su sesión abierta deja de servir, y no puede abrir otra. La otra empresa sigue igual.
        $this->pedir('GET', '/usuarios')->assertUnauthorized();
        $r = $this->pedir('POST', '/sesiones', ['correo' => $this->admin->email, 'clave' => self::CLAVE])->assertForbidden();
        $this->assertStringContainsString('NubeCarga', $r->json('error.mensaje'));
        $this->pedir('POST', '/sesiones', ['correo' => $otroAdmin->email, 'clave' => self::CLAVE])->assertOk();

        $this->pedir('DELETE', $ruta, ['motivo' => 'Retomó el servicio'])->assertOk();
        $this->pedir('POST', '/sesiones', ['correo' => $this->admin->email, 'clave' => self::CLAVE])->assertOk();
        $historial = $this->pedir('GET', "/superadmin/empresas/{$this->tenant}")->json('data.historial');
        $this->assertSame([['Reactivó la empresa', 'Retomó el servicio'], ['Suspendió la empresa', 'Pidió una pausa']], array_map(fn ($h) => [$h['accion'], $h['detalle']], $historial));
    }

    #[Test]
    public function lista_busca_filtra_y_ordena_las_empresas(): void
    {
        $this->entrar();
        $marca = Str::upper(Str::random(8));
        foreach (["{$marca} Ñandú", "{$marca} Álamo"] as $nombre) {
            $ids[] = $this->pedir('POST', '/superadmin/empresas', $this->datosDeEmpresa(['razon_social' => $nombre]))->json('data.id');
        }
        $this->pedir('POST', "/superadmin/empresas/{$ids[0]}/suspension", ['motivo' => 'Prueba de filtro'])->assertOk();

        $this->pedir('GET', '/superadmin/empresas?buscar='.strtolower($marca).'%20nandu')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $ids[0]);
        $this->pedir('GET', "/superadmin/empresas?buscar={$marca}&estado=ACTIVO")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $ids[1]);
        foreach (['nombre', 'usuarios', 'unidades', 'alta', 'estado'] as $orden) {
            $this->pedir('GET', "/superadmin/empresas?buscar={$marca}&orden={$orden}&direccion=desc")->assertOk()->assertJsonPath('meta.total', 2);
        }
        $this->pedir('GET', '/superadmin/empresas?orden=password_hash')->assertUnprocessable();
        $this->pedir('GET', '/superadmin/empresas/exportacion?buscar='.$marca)->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertContains('EXPORTO', $this->acciones());
    }

    #[Test]
    public function la_solicitud_de_la_pagina_llega_al_tablero_y_termina_en_empresa(): void
    {
        $id = $this->solicitudDeLaPagina();
        $this->entrar();
        $t = $this->pedir('GET', '/superadmin/solicitudes/tablero')->assertOk();
        $t->assertJsonPath('data.etapas.0.total', 1)->assertJsonPath('data.etapas.0.solicitudes.0.id', $id)->assertJsonPath('data.valor_mensual.centimos', 42000);

        $datos = $this->datosDeEmpresa(['solicitud_id' => $id]);
        $this->pedir('POST', '/superadmin/empresas', $datos)->assertConflict()->assertJsonPath('error.codigo', 'SOLICITUD_ABIERTA');
        $this->pedir('PUT', "/superadmin/solicitudes/{$id}/etapa", ['etapa' => 'OTRA'])->assertUnprocessable();
        $this->pedir('PUT', "/superadmin/solicitudes/{$id}/etapa", ['etapa' => 'CERRADO'])->assertOk();
        $this->pedir('GET', '/superadmin/solicitudes/tablero')->assertJsonPath('data.valor_mensual.centimos', 0)->assertJsonPath('data.etapas.4.total', 1);

        $empresa = $this->pedir('POST', '/superadmin/empresas', $datos)->assertCreated()->json('data.id');
        $this->pedir('GET', "/superadmin/solicitudes/{$id}")->assertJsonPath('data.empresa_id', $empresa)->assertJsonPath('data.historial.0.detalle', 'De Nuevo a Cerrado');
        $this->pedir('GET', "/superadmin/empresas/{$empresa}")->assertJsonPath('data.solicitud_id', $id);
        $this->pedir('POST', '/superadmin/empresas', $this->datosDeEmpresa(['solicitud_id' => $id]))->assertConflict()->assertJsonPath('error.codigo', 'SOLICITUD_CON_EMPRESA');
        $this->pedir('PUT', "/superadmin/solicitudes/{$id}/etapa", ['etapa' => 'NUEVO'])->assertConflict();
    }

    #[Test]
    public function registra_a_mano_con_consentimiento_anota_y_archiva(): void
    {
        $this->entrar();
        $datos = ['nombre' => 'Luis  Ejemplo', 'empresa' => 'Fletes SAC', 'email' => 'luis@ejemplo.test', 'flota' => '1_4', 'plan_interes' => 'NO_SABE'];
        $this->pedir('POST', '/superadmin/solicitudes', $datos)->assertUnprocessable()->assertJsonPath('error.campo', 'acepta');
        $id = $this->pedir('POST', '/superadmin/solicitudes', $datos + ['acepta' => true])->assertCreated()->json('data.id');

        $this->pedir('POST', "/superadmin/solicitudes/{$id}/notas", ['texto' => '<b>Llamar</b> el lunes'])->assertCreated();
        $this->pedir('GET', "/superadmin/solicitudes/{$id}")->assertJsonPath('data.nombre', 'Luis Ejemplo')->assertJsonPath('data.origen', 'MANUAL')
            ->assertJsonPath('data.notas.0.texto', '<b>Llamar</b> el lunes')->assertJsonPath('data.notas.0.persona', 'Persona del Equipo');

        $this->pedir('POST', "/superadmin/solicitudes/{$id}/archivo")->assertOk();
        $this->pedir('GET', '/superadmin/solicitudes')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/superadmin/solicitudes?etapa=ARCHIVADA')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.archivada', true);
        $this->pedir('PUT', "/superadmin/solicitudes/{$id}/etapa", ['etapa' => 'CONTACTADO'])->assertNotFound();
        $this->pedir('DELETE', "/superadmin/solicitudes/{$id}/archivo")->assertOk();
        $this->pedir('GET', '/superadmin/solicitudes?buscar=FLETES&plan=NO_SABE&etapa=NUEVO&desde='.now('America/Lima')->format('Y-m-d'))->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/superadmin/solicitudes/exportacion')->assertOk();
    }

    #[Test]
    public function la_auditoria_muestra_quien_hizo_que_y_se_filtra(): void
    {
        $this->entrar();
        $this->travel(1)->seconds();
        $this->pedir('POST', '/superadmin/empresas', $this->datosDeEmpresa(['razon_social' => 'Auditada SAC']))->assertCreated();
        $this->pedir('GET', '/superadmin/auditoria')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.accion', 'Creó la empresa')->assertJsonPath('data.0.sobre', 'Auditada SAC')->assertJsonPath('data.0.persona', 'Persona del Equipo');
        $this->pedir('GET', '/superadmin/auditoria?grupo=INGRESOS&orden=persona')->assertJsonPath('meta.total', 2);
        $this->pedir('GET', '/superadmin/auditoria?buscar=auditada')->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/superadmin/auditoria/exportacion')->assertOk();
    }

    #[Test]
    public function el_comando_muestra_el_enlace_y_avisa_antes_de_reiniciar_una_cuenta_activa(): void
    {
        $this->artisan('superadmin:crear', ['nombre' => 'Persona', 'correo' => 'mal'])->assertFailed();
        $this->artisan('superadmin:crear', ['nombre' => 'Persona', 'correo' => 'Equipo@NubeCarga.test'])->expectsOutputToContain('/superadmin/activar#')->assertSuccessful();
        $this->entrar();
        $this->artisan('superadmin:crear', ['nombre' => 'Persona', 'correo' => self::CORREO])->expectsConfirmation('La cuenta equipo@nubecarga.test ya está activa. Si sigue, su contraseña y su segundo factor dejan de servir y se cierran sus sesiones. ¿Continuar?', 'no')->assertSuccessful();
        $this->pedir('GET', '/superadmin/sesion')->assertOk();
    }
}
