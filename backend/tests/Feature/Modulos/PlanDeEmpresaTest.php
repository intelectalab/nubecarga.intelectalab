<?php

namespace Tests\Feature\Modulos;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class PlanDeEmpresaTest extends CasoConBase
{
    use ConSuperadmin;

    private function dia(int $dias): string
    {
        return now('America/Lima')->addDays($dias)->format('Y-m-d');
    }

    private function asignar(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', "/superadmin/empresas/{$this->tenant}/planes", $cambios + ['plan' => 'OPERACION', 'precio_centimos' => 4000, 'modalidad' => 'VEHICULO_MES', 'desde' => $this->dia(0), 'nota' => null]);
    }

    private function vehiculo(string $estado, bool $eliminado = false): void
    {
        $this->contexto()->durante($this->tenant, fn () => DB::table('vehiculo')->insert(['id' => Str::uuid7(), 'tenant_id' => $this->tenant, 'placa' => Str::upper(Str::random(6)), 'tipo' => 'TRACTO', 'configuracion' => 'T3', 'estado' => $estado, 'deleted_at' => $eliminado ? now() : null]));
    }

    private function planes(): array
    {
        return array_map(fn (array $p) => [$p['estado'], $p['nombre'], $p['precio']['centimos'], $p['desde'], $p['hasta']], $this->pedir('GET', "/superadmin/empresas/{$this->tenant}")->assertOk()->json('data.planes'));
    }

    private function fila(): array
    {
        // Por RUC: la corrida completa deja más empresas de las que caben en una página.
        return $this->pedir('GET', '/superadmin/plan-por-empresa?buscar='.$this->ruc())->assertOk()->assertJsonPath('data.0.id', $this->tenant)->json('data.0');
    }

    private function ruc(): string
    {
        return $this->plataforma()->table('tenant')->where('id', $this->tenant)->value('ruc');
    }

    #[Test]
    public function el_estimado_cuenta_solo_vehiculos_activos(): void
    {
        $this->entrar();
        $this->vehiculo('ACTIVO');
        $this->vehiculo('ACTIVO');
        $this->vehiculo('ACTIVO');
        $this->vehiculo('INACTIVO');
        $this->vehiculo('ACTIVO', eliminado: true);
        $this->assertNull($this->fila()['plan']);

        $this->asignar(['precio_centimos' => 4050])->assertCreated();
        $fila = $this->fila();
        $this->assertSame([3, 4050, 12150], [$fila['vehiculos'], $fila['plan']['precio']['centimos'], $fila['plan']['al_mes']['centimos']]);
        $this->pedir('GET', "/superadmin/empresas/{$this->tenant}")->assertJsonPath('data.al_mes.centimos', 12150)->assertJsonPath('data.vehiculos', 3);

        $this->asignar(['plan' => 'CUMPLIMIENTO', 'precio_centimos' => 22000, 'modalidad' => 'MES'])->assertCreated();
        $this->assertSame(22000, $this->fila()['plan']['al_mes']['centimos']);
    }

    #[Test]
    public function subir_el_precio_de_la_pagina_no_cambia_lo_acordado(): void
    {
        $this->entrar();
        $this->asignar()->assertCreated();
        $plan = collect($this->pedir('GET', '/superadmin/planes')->json('data'))->firstWhere('codigo', 'OPERACION');
        $this->pedir('PUT', '/superadmin/planes/OPERACION', ['desde' => $plan['version'], 'nombre' => 'Operación Plus', 'para' => $plan['para'], 'incluye' => $plan['incluye'], 'precio_centimos' => 9900, 'modalidad' => 'VEHICULO_MES', 'precio_visible' => true])->assertOk();
        $this->assertSame([['VIGENTE', 'Operación', 4000, $this->dia(0), null]], $this->planes());
    }

    #[Test]
    public function un_cambio_futuro_queda_programado_y_empieza_en_su_fecha(): void
    {
        $this->entrar();
        $this->asignar(['desde' => $this->dia(-10)])->assertCreated();
        $this->asignar(['plan' => 'GESTION', 'precio_centimos' => 6200, 'desde' => $this->dia(5)])->assertCreated();
        $esperado = [['Gestión', 6200, $this->dia(5), null], ['Operación', 4000, $this->dia(-10), $this->dia(4)]];
        $con = fn (string $a, string $b) => [[$a, ...$esperado[0]], [$b, ...$esperado[1]]];
        $this->assertSame($con('PROGRAMADO', 'VIGENTE'), $this->planes());
        $this->assertSame('OPERACION', $this->fila()['plan']['codigo']);

        $this->travel(5)->days();
        $this->entrarOtraVez();
        $this->assertSame($con('VIGENTE', 'TERMINADO'), $this->planes());
        $this->assertSame('GESTION', $this->fila()['plan']['codigo']);
    }

    private function entrarOtraVez(): void
    {
        $this->ingresar()->assertOk();
    }

    #[Test]
    public function un_cambio_reemplaza_lo_programado_despues_y_no_toca_lo_anterior(): void
    {
        $this->entrar();
        $this->asignar(['desde' => $this->dia(-10)])->assertCreated();
        $this->asignar(['plan' => 'GESTION', 'precio_centimos' => 6200, 'desde' => $this->dia(20)])->assertCreated();
        $this->asignar(['precio_centimos' => 3500])->assertCreated();
        $this->assertSame([
            ['ANULADO', 'Gestión', 6200, $this->dia(20), null],
            ['VIGENTE', 'Operación', 3500, $this->dia(0), null],
            ['TERMINADO', 'Operación', 4000, $this->dia(-10), $this->dia(-1)],
        ], $this->planes());

        // Antes del plan actual ya es historia.
        $this->asignar(['desde' => $this->dia(-5)])->assertUnprocessable()->assertJsonPath('error.campo', 'desde');
        // En la misma fecha es una corrección.
        $this->asignar(['precio_centimos' => 3600])->assertCreated();
        $this->assertSame([3600, 1], [$this->fila()['plan']['precio']['centimos'], count(array_filter($this->planes(), fn (array $p) => $p[0] === 'VIGENTE'))]);
    }

    #[Test]
    public function solo_se_anula_lo_que_no_empezo(): void
    {
        $this->entrar();
        $this->asignar()->assertCreated();
        $this->asignar(['plan' => 'GESTION', 'desde' => $this->dia(3)])->assertCreated();
        [$futuro, $vigente] = $this->pedir('GET', "/superadmin/empresas/{$this->tenant}")->json('data.planes');
        $this->pedir('DELETE', "/superadmin/empresas/{$this->tenant}/planes/{$vigente['id']}")->assertConflict();
        $this->pedir('DELETE', "/superadmin/empresas/{$this->tenant}/planes/{$futuro['id']}")->assertOk();
        $this->pedir('DELETE', "/superadmin/empresas/{$this->tenant}/planes/{$futuro['id']}")->assertConflict();
        [$otra] = $this->empresa();
        $this->pedir('DELETE', "/superadmin/empresas/{$otra}/planes/{$futuro['id']}")->assertNotFound();
        $this->assertSame(['ANULADO', 'VIGENTE'], array_column($this->planes(), 0));
    }

    #[Test]
    public function rechaza_repetidos_y_datos_sin_sentido(): void
    {
        $this->entrar();
        $this->asignar()->assertCreated();
        $this->asignar()->assertUnprocessable()->assertJsonPath('error.codigo', 'SIN_CAMBIOS');
        foreach ([['plan' => 'REGALO'], ['precio_centimos' => -1], ['precio_centimos' => 10.5], ['modalidad' => 'ANUAL'], ['desde' => $this->dia(400)], ['desde' => $this->dia(-400)], ['desde' => 'ayer']] as $malo) {
            $this->asignar($malo + ['precio_centimos' => 1])->assertUnprocessable();
        }
        $this->assertCount(1, $this->planes());
        $this->pedir('POST', '/superadmin/empresas/'.Str::uuid7().'/planes', ['plan' => 'GESTION', 'precio_centimos' => 1, 'modalidad' => 'MES', 'desde' => $this->dia(0)])->assertNotFound();
    }

    #[Test]
    public function filtra_ordena_resume_y_exporta(): void
    {
        $this->entrar();
        $antes = $this->pedir('GET', '/superadmin/plan-por-empresa/resumen')->assertOk()->json('data');
        $this->asignar(['plan' => 'CUMPLIMIENTO', 'precio_centimos' => 22000, 'modalidad' => 'MES'])->assertCreated();
        $this->pedir('GET', '/superadmin/plan-por-empresa/resumen')->assertJsonPath('data.con_plan', $antes['con_plan'] + 1)->assertJsonPath('data.sin_plan', $antes['sin_plan'] - 1)->assertJsonPath('data.al_mes.centimos', $antes['al_mes']['centimos'] + 22000);
        $this->pedir('GET', '/superadmin/plan-por-empresa?plan=CUMPLIMIENTO&orden=desde&direccion=desc')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $this->tenant);
        $this->pedir('GET', '/superadmin/plan-por-empresa?plan=NINGUNO&orden=plan&buscar='.$this->ruc())->assertOk()->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/superadmin/plan-por-empresa?orden=vehiculos')->assertOk();
        $this->get('/api/v1/superadmin/plan-por-empresa/exportacion?plan=CUMPLIMIENTO')->assertOk()->assertDownload();
    }

    #[Test]
    public function la_base_no_deja_corregir_un_plan_ni_que_una_empresa_lo_vea(): void
    {
        $this->entrar();
        $this->asignar()->assertCreated();
        foreach ([
            fn () => $this->plataforma()->table('empresa_plan')->update(['precio_centimos' => 1]),
            fn () => $this->plataforma()->table('empresa_plan')->delete(),
            fn () => DB::connection('pgsql')->table('empresa_plan')->count(),
            fn () => $this->plataforma()->table('vehiculo')->value('placa'),
        ] as $n => $intento) {
            try {
                $intento();
                $this->fail("La base permitió el intento {$n}");
            } catch (QueryException $e) {
                $this->assertSame('42501', $e->getCode());
            }
        }
    }

    #[Test]
    public function sin_ingresar_no_se_ve_nada(): void
    {
        foreach (['/inicio', '/equipo', '/plan-por-empresa', '/plan-por-empresa/resumen', '/plan-por-empresa/exportacion'] as $ruta) {
            $this->pedir('GET', '/superadmin'.$ruta)->assertUnauthorized();
        }
        $this->asignar()->assertUnauthorized();
    }
}
