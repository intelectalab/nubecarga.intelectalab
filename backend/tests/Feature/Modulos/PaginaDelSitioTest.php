<?php

namespace Tests\Feature\Modulos;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;

class PaginaDelSitioTest extends CasoConBase
{
    use ConSuperadmin;

    private function plan(array $cambios = []): TestResponse
    {
        return $this->pedir('PUT', '/superadmin/planes/OPERACION', $cambios + [
            'desde' => 1, 'nombre' => 'Operación Plus', 'para' => 'Para flotas', 'nota' => null, 'incluye' => ['Uno', ' Dos '], 'no_incluye' => null,
            'etiqueta' => null, 'precio_centimos' => 4250, 'modalidad' => 'VEHICULO_MES', 'precio_visible' => false,
        ]);
    }

    private function borrador(string $tipo = 'PRIVACIDAD'): string
    {
        return $this->pedir('POST', "/superadmin/legales/{$tipo}/borrador")->assertCreated()->json('data.id');
    }

    private function publicar(string $id, string $cuerpo = 'Texto final', bool $revisado = true): TestResponse
    {
        $this->pedir('PUT', "/superadmin/legales/{$id}", ['titulo' => 'Política', 'cuerpo' => $cuerpo, 'cambio' => null])->assertOk();

        return $this->pedir('POST', "/superadmin/legales/{$id}/publicacion", ['revisado' => $revisado]);
    }

    #[Test]
    #[TestWith(['GET', '/superadmin/planes'])]
    #[TestWith(['PUT', '/superadmin/planes/OPERACION'])]
    #[TestWith(['GET', '/superadmin/legales'])]
    #[TestWith(['POST', '/superadmin/legales/TERMINOS/borrador'])]
    #[TestWith(['POST', '/superadmin/legales/0198c0de-0000-7000-8000-000000000001/publicacion'])]
    #[TestWith(['GET', '/superadmin/negocio'])]
    #[TestWith(['PUT', '/superadmin/negocio'])]
    public function sin_ingresar_al_superadmin_no_se_ve_ni_se_cambia_nada(string $metodo, string $ruta): void
    {
        $this->pedir($metodo, $ruta, [])->assertUnauthorized();
    }

    #[Test]
    public function la_pagina_recibe_los_planes_y_un_precio_oculto_no_sale_de_la_api(): void
    {
        $r = $this->getJson('/api/v1/sitio')->assertOk()->assertJsonPath('data.planes.*.codigo', ['CUMPLIMIENTO', 'OPERACION', 'GESTION'])->assertJsonPath('data.legales', []);
        $this->assertSame([null, null, null], $r->json('data.planes.*.precio'));
        $this->assertStringNotContainsString('22000', $r->getContent());
        $this->assertArrayNotHasKey('correo_avisos', $r->json('data.negocio'));
    }

    #[Test]
    public function cambiar_un_plan_guarda_una_version_nueva_y_se_ve_en_la_pagina(): void
    {
        $this->entrar();
        $this->plan(['precio_visible' => true])->assertOk();

        $this->getJson('/api/v1/sitio')->assertJsonPath('data.planes.1.nombre', 'Operación Plus')->assertJsonPath('data.planes.1.incluye', ['Uno', 'Dos'])
            ->assertJsonPath('data.planes.1.precio', ['centimos' => 4250, 'moneda' => 'PEN']);
        $this->pedir('GET', '/superadmin/planes')->assertJsonPath('data.1.version', 2)->assertJsonPath('data.1.persona', 'Persona del Equipo')
            ->assertJsonPath('data.1.anteriores.0.nombre', 'Operación')->assertJsonPath('data.1.anteriores.0.precio.centimos', 4200);
        $detalle = $this->plataforma()->table('superadmin_auditoria')->where('accion', 'CAMBIO_PLAN')->value('detalle');
        $this->assertStringContainsString('precio', $detalle);
    }

    #[Test]
    public function si_otra_persona_ya_cambio_el_plan_no_se_pisa_su_cambio(): void
    {
        $this->entrar();
        $this->plan()->assertOk();
        $this->plan(['nombre' => 'Otro'])->assertConflict()->assertJsonPath('error.codigo', 'PLAN_CAMBIADO');
        $this->plan(['desde' => 2])->assertUnprocessable()->assertJsonPath('error.codigo', 'SIN_CAMBIOS');
    }

    #[Test]
    #[TestWith(['precio_centimos', null])]
    #[TestWith(['precio_centimos', -5])]
    #[TestWith(['precio_centimos', 42.5])]
    #[TestWith(['incluye', []])]
    #[TestWith(['nombre', ' '])]
    #[TestWith(['modalidad', 'ANUAL'])]
    public function rechaza_un_plan_mal_escrito(string $campo, mixed $valor): void
    {
        $this->entrar();
        $this->plan(['precio_visible' => true, $campo => $valor])->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertSame(3, $this->plataforma()->table('plan_version')->count());
    }

    #[Test]
    public function el_nombre_nuevo_del_plan_se_ve_en_las_solicitudes(): void
    {
        $this->entrar();
        $this->plan()->assertOk();
        $this->postJson('/api/v1/solicitudes-demo', ['nombre' => 'Rosa', 'empresa' => 'Ejemplo SAC', 'email' => 'rosa@ejemplo.test', 'flota' => '5_10', 'plan_interes' => 'OPERACION', 'acepta' => true])->assertCreated();
        $this->pedir('GET', '/superadmin/solicitudes?orden=fecha&direccion=desc')->assertOk()->assertJsonPath('data.0.plan', 'Operación Plus');
    }

    #[Test]
    public function un_borrador_no_se_ve_en_la_pagina_ni_se_publica_con_datos_por_completar(): void
    {
        $this->entrar();
        $id = $this->borrador();
        $this->assertStringContainsString('20607431117', $this->pedir('GET', "/superadmin/legales/{$id}")->json('data.cuerpo'));
        $this->getJson('/api/v1/sitio/legales/privacidad')->assertNotFound();
        $this->pedir('POST', "/superadmin/legales/{$id}/publicacion", ['revisado' => true])->assertUnprocessable()->assertJsonPath('error.codigo', 'FALTA_COMPLETAR');
        $this->pedir('POST', '/superadmin/legales/PRIVACIDAD/borrador')->assertConflict();
        // La base misma le oculta los borradores a la página.
        $this->assertSame(0, DB::table('documento_legal')->count());
    }

    #[Test]
    public function publicar_reemplaza_la_version_anterior_y_lo_publicado_ya_no_se_toca(): void
    {
        $this->entrar();
        $primero = $this->borrador();
        $this->publicar($primero, 'Texto uno', false)->assertOk();
        $this->getJson('/api/v1/sitio/legales/privacidad')->assertOk()->assertJsonPath('data.cuerpo', 'Texto uno')->assertJsonPath('data.version', 1);

        $this->pedir('PUT', "/superadmin/legales/{$primero}", ['titulo' => 'X', 'cuerpo' => 'X'])->assertConflict();
        $this->pedir('DELETE', "/superadmin/legales/{$primero}")->assertConflict();

        $segundo = $this->borrador();
        $this->pedir('GET', "/superadmin/legales/{$segundo}")->assertJsonPath('data.cuerpo', 'Texto uno');
        $this->publicar($segundo, 'Texto dos')->assertOk();
        $this->getJson('/api/v1/sitio/legales/privacidad')->assertJsonPath('data.cuerpo', 'Texto dos')->assertJsonPath('data.version', 2);
        $this->getJson('/api/v1/sitio')->assertJsonPath('data.legales', ['PRIVACIDAD']);
        $this->pedir('GET', '/superadmin/legales')->assertJsonPath('data.1.versiones.*.vigente', [true, false])->assertJsonPath('data.1.versiones.*.revisado', [true, false]);

        $this->expectExceptionMessage('Un documento legal publicado no se modifica');
        $this->plataforma()->table('documento_legal')->where('id', $segundo)->update(['cuerpo' => 'Otro']);
    }

    #[Test]
    public function descartar_un_borrador_permite_empezar_otro(): void
    {
        $this->entrar();
        $id = $this->borrador('TERMINOS');
        $this->pedir('DELETE', "/superadmin/legales/{$id}")->assertOk();
        $this->pedir('GET', "/superadmin/legales/{$id}")->assertNotFound();
        $this->assertNotSame($id, $this->borrador('TERMINOS'));
    }

    #[Test]
    public function los_datos_del_negocio_se_guardan_y_llegan_a_la_pagina(): void
    {
        $this->entrar();
        $datos = ['razon_social' => 'Ejemplo SAC', 'ruc' => '20100070970', 'direccion' => null, 'correo' => 'hola@ejemplo.test', 'whatsapp' => '987 654 321', 'correo_avisos' => 'ventas@ejemplo.test'];
        $this->pedir('PUT', '/superadmin/negocio', $datos)->assertOk();
        $this->getJson('/api/v1/sitio')->assertJsonPath('data.negocio', ['razon_social' => 'Ejemplo SAC', 'ruc' => '20100070970', 'direccion' => null, 'correo' => 'hola@ejemplo.test', 'whatsapp' => '51987654321']);

        foreach (['ruc' => '20100070971', 'whatsapp' => '123', 'correo' => 'hola', 'razon_social' => ''] as $campo => $malo) {
            $this->pedir('PUT', '/superadmin/negocio', [$campo => $malo] + $datos)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        $this->pedir('PUT', '/superadmin/negocio', $datos)->assertOk();
        $this->assertSame(1, $this->plataforma()->table('superadmin_auditoria')->where('accion', 'CAMBIO_NEGOCIO')->count());
    }

    #[Test]
    #[TestWith(['pgsql', "UPDATE dato_negocio SET ruc = '20100070970'"])]
    #[TestWith(['pgsql', "UPDATE documento_legal SET cuerpo = 'x'"])]
    #[TestWith(['pgsql', 'DELETE FROM plan_version'])]
    #[TestWith(['pgsql_plataforma', 'UPDATE plan_version SET precio_centimos = 1'])]
    #[TestWith(['pgsql_plataforma', 'DELETE FROM documento_legal'])]
    public function la_base_no_deja_cambiar_lo_que_no_corresponde(string $conexion, string $consulta): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');
        DB::connection($conexion)->statement($consulta);
    }
}
