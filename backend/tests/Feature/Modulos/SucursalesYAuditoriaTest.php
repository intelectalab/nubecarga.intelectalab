<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Auditoria\Infraestructura\Evento;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class SucursalesYAuditoriaTest extends CasoConBase
{
    use ConEmpresas;

    #[Test]
    public function solo_el_administrador_entra(): void
    {
        $id = $this->sucursal('Lima');
        $rutas = [['GET', '/sucursales'], ['GET', '/sucursales/exportacion'], ['POST', '/sucursales'], ['PUT', "/sucursales/{$id}"], ['DELETE', "/sucursales/{$id}"],
            ['GET', '/auditoria'], ['GET', '/auditoria/resumen'], ['GET', '/auditoria/exportacion']];
        foreach ($rutas as [$m, $r]) {
            $this->pedir($m, $r)->assertUnauthorized();
        }
        $this->como($this->persona('CONTABILIDAD', 'Pedro'));
        foreach ($rutas as [$m, $r]) {
            $this->pedir($m, $r)->assertForbidden();
        }
        $this->assertCount(count($rutas), array_keys($this->auditoria(), 'INTENTO_SIN_PERMISO', true));
    }

    #[Test]
    public function crear_editar_y_quitar_una_sucursal(): void
    {
        $this->como($this->admin);
        $id = $this->pedir('POST', '/sucursales', ['nombre' => ' Arequipa ', 'direccion' => 'Av. Ejército 100'])->assertCreated()->json('data.id');
        $this->pedir('POST', '/sucursales', ['nombre' => 'AREQUIPA'])->assertUnprocessable()->assertJsonPath('error.campo', 'nombre');
        $this->pedir('PUT', "/sucursales/{$id}", ['nombre' => 'Arequipa Sur', 'direccion' => null])->assertOk();
        $this->pedir('GET', '/sucursales?buscar=SUR&orden=personas&direccion=desc')->assertJsonPath('data.0.nombre', 'Arequipa Sur')->assertJsonPath('data.0.personas', 0)->assertJsonPath('meta.personas_en_todas', 1);

        $u = $this->persona('TALLER', 'Raúl', [$id]);
        $this->pedir('DELETE', "/sucursales/{$id}")->assertConflict()->assertJsonPath('error.mensaje', 'No se puede quitar Arequipa Sur. Tiene 1 persona asignada. Cámbielas de sucursal primero en «Usuarios y roles».');
        $this->pedir('PUT', "/usuarios/{$u->id}", ['nombre' => 'Raúl', 'rol' => 'TALLER', 'todas_las_sucursales' => true, 'sucursales' => [], 'excepciones' => []])->assertOk();
        $this->pedir('DELETE', "/sucursales/{$id}")->assertOk();
        $this->pedir('GET', '/sucursales')->assertJsonPath('meta.total', 0);
        $this->pedir('POST', '/sucursales', ['nombre' => 'Arequipa Sur'])->assertCreated();
        $this->pedir('GET', '/sucursales/exportacion')->assertOk();
    }

    #[Test]
    public function sucursales_de_otra_empresa_no_existen(): void
    {
        [$ajena] = $this->empresa();
        $id = $this->sucursal('Ajena', $ajena);
        $this->como($this->admin)->pedir('GET', '/sucursales')->assertJsonPath('meta.total', 0);
        $this->pedir('PUT', "/sucursales/{$id}", ['nombre' => 'Mía'])->assertNotFound();
        $this->pedir('DELETE', "/sucursales/{$id}")->assertNotFound();
        $this->pedir('POST', '/sucursales', ['nombre' => 'Ajena'])->assertCreated();
    }

    #[Test]
    public function un_administrador_limitado_no_cambia_sucursales_ni_ve_lo_de_otras(): void
    {
        [$lima, $sur] = [$this->sucursal('Lima'), $this->sucursal('Sur')];
        $limitado = $this->persona('ADMINISTRADOR', 'Limitado', [$lima]);
        $deSur = $this->persona('TALLER', 'De Sur', [$sur]);
        $this->como($deSur);
        $this->como($limitado)->pedir('GET', '/sucursales')->assertJsonPath('meta.total', 1);
        $this->pedir('POST', '/sucursales', ['nombre' => 'Otra'])->assertForbidden();
        $this->pedir('DELETE', "/sucursales/{$sur}")->assertForbidden();
        $this->assertStringNotContainsString('De Sur', $this->pedir('GET', '/auditoria')->assertOk()->getContent());
        $this->pedir('GET', "/auditoria?usuario={$deSur->id}")->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function la_auditoria_solo_muestra_la_propia_empresa(): void
    {
        [, $ajeno] = $this->empresa();
        $this->como($ajeno);
        $this->como($this->admin);
        $r = $this->pedir('GET', '/auditoria?por_pagina=100')->assertOk()->assertJsonPath('meta.total', 1);
        $r->assertJsonPath('data.0.usuario', 'Mariela Rojas')->assertJsonPath('data.0.accion', 'Ingresó')->assertJsonPath('data.0.sobre', 'Su cuenta')->assertJsonPath('data.0.rol', 'Administrador')->assertJsonPath('data.0.origen', '127.0.x.x');
        $this->pedir('GET', "/auditoria?usuario={$ajeno->id}")->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/auditoria/resumen')->assertJsonPath('data.eventos', 1)->assertJsonPath('data.personas', 1)->assertJsonCount(1, 'data.usuarios');
    }

    #[Test]
    public function cuenta_los_cambios_en_palabras_simples(): void
    {
        $lima = $this->sucursal('Lima');
        $u = $this->persona('OPERACIONES', 'Carlos');
        $this->como($this->admin)->pedir('PUT', "/usuarios/{$u->id}", ['nombre' => 'Carlos', 'rol' => 'TALLER', 'todas_las_sucursales' => false, 'sucursales' => [$lima], 'excepciones' => ['TESORERIA' => true]])->assertOk();
        $this->pedir('PUT', '/permisos/OPERACIONES/VER_MARGENES', ['permitido' => true])->assertOk();
        $filas = $this->pedir('GET', '/auditoria?grupo=PERMISOS&orden=fecha&direccion=asc')->assertJsonPath('meta.total', 2)->json('data');

        $this->assertSame('Carlos', $filas[0]['sobre']);
        $this->assertStringContainsString('Rol: Operaciones', $filas[0]['antes']);
        $this->assertStringContainsString('Rol: Taller. Todas las sucursales: no. Sucursales: Lima. Excepciones: Tesorería y bancos (permitido)', $filas[0]['despues']);
        $this->assertStringNotContainsString('Nombre', $filas[0]['despues']);
        $this->assertSame(['Rol Operaciones', 'Ver márgenes y rentabilidad: no', 'Ver márgenes y rentabilidad: sí', true], [$filas[1]['sobre'], $filas[1]['antes'], $filas[1]['despues'], $filas[1]['critica']]);
    }

    #[Test]
    public function filtra_por_fecha_de_lima_persona_y_grupo_y_exporta(): void
    {
        // 23:30 del 10 de enero en Lima ya es 11 en UTC.
        $this->travelTo('2027-01-11 04:30:00');
        $this->como($this->admin);
        $total = fn (string $q) => $this->pedir('GET', "/auditoria?{$q}")->assertOk()->json('meta.total');
        $this->assertSame(1, $total('desde=2027-01-10&hasta=2027-01-10'));
        $this->assertSame(0, $total('desde=2027-01-11'));
        $this->assertSame(1, $total("usuario={$this->admin->id}&grupo=INGRESOS&buscar=mariela"));
        $this->assertSame(0, $total('grupo=SUCURSALES'));
        $this->pedir('GET', '/auditoria?desde=2027-01-11&hasta=2027-01-10')->assertUnprocessable();
        $this->pedir('GET', '/auditoria/exportacion')->assertOk();
        $this->assertSame(1, $total('grupo=EXPORTACIONES'));
    }

    #[Test]
    public function la_auditoria_no_se_modifica(): void
    {
        $this->como($this->admin);
        $this->expectException(QueryException::class);
        $this->contexto()->durante($this->tenant, fn () => Evento::query()->update(['accion' => 'OTRA']));
    }

    #[Test]
    public function toda_accion_que_se_registra_tiene_nombre(): void
    {
        $codigos = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $archivo) {
            preg_match_all("/registrar\((.{0,120}?),/s", file_get_contents($archivo->getPathname()), $m);
            foreach ($m[1] as $texto) {
                preg_match_all("/'([A-Z][A-Z_]{3,})'/", $texto, $c);
                array_push($codigos, ...$c[1]);
            }
        }
        $codigos = array_diff(array_unique($codigos), ['INVITACION']);
        $this->assertGreaterThan(20, count($codigos));
        $this->assertSame([], array_values(array_filter($codigos, fn ($c) => ! Accion::conocida($c))));
    }
}
