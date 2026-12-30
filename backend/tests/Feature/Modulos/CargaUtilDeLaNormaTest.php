<?php

namespace Tests\Feature\Modulos;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;

class CargaUtilDeLaNormaTest extends CasoConBase
{
    #[Test]
    public function estan_las_configuraciones_del_anexo_iii_con_su_norma_y_vigencia(): void
    {
        $norma = DB::table('tarifario_referencial_mtc')->where('anexo', 3)->sole();
        $this->assertSame(['D.S. 020-2021-MTC', 3, '2021-06-12', '2021-07-01', null, 'VIGENTE'],
            [$norma->norma_sustento, $norma->anexo, $norma->fecha_publicacion, $norma->fecha_inicio_vigencia, $norma->fecha_fin_vigencia, $norma->estado]);

        $kg = DB::table('configuracion_vehicular')->where('tarifario_id', $norma->id)->pluck('carga_util_nominal_kg', 'codigo')->all();
        $this->assertCount(37, $kg);
        // Las que cita el doc 13.
        foreach (['C2' => 10, 'C3' => 15, 'T2B1' => 17, 'C2RB1' => 17, 'C4' => 18, '8X4' => 20, 'T2S2' => 22, 'T3S1' => 22, 'C2RB2' => 22, 'C3RB1' => 22, 'T3S3' => 30] as $codigo => $toneladas) {
            $this->assertSame($toneladas * 1000, $kg[$codigo]);
        }
    }

    #[Test]
    public function lo_que_se_registra_en_las_unidades_calza_con_la_norma(): void
    {
        $piezas = DB::table('pieza_vehicular')->get()->groupBy('tipo')->map->pluck('codigo');
        $norma = DB::table('configuracion_vehicular')->pluck('codigo')->all();
        $uniones = $piezas['CAMION']->merge($piezas['TRACTO']->merge($piezas['CAMION'])->crossJoin($piezas['CARRETA'])->map(fn (array $p) => implode('', $p)))->all();
        // Solo quedan fuera las que llevan dos carretas.
        $this->assertEqualsCanonicalizing(['T3S2S1S2', 'T3Se2S1Se2', 'T3S2S2', 'T3Se2Se2'], array_values(array_diff($norma, $uniones)));
        foreach ($piezas['CARRETA'] as $carreta) {
            $this->assertNotEmpty(array_filter($norma, fn (string $c) => str_ends_with($c, $carreta)), $carreta);
        }
    }

    #[Test]
    public function la_aplicacion_no_puede_cambiar_ninguna_cifra(): void
    {
        foreach (['tarifario_referencial_mtc', 'configuracion_vehicular'] as $tabla) {
            $this->assertFalse(DB::selectOne("SELECT has_table_privilege('{$tabla}', 'INSERT') OR has_table_privilege('{$tabla}', 'UPDATE') OR has_table_privilege('{$tabla}', 'DELETE') AS x")->x);
        }
        $this->expectException(QueryException::class);
        DB::table('configuracion_vehicular')->update(['carga_util_nominal_kg' => 1]);
    }

    #[Test]
    public function dos_tablas_del_mismo_anexo_no_rigen_a_la_vez(): void
    {
        $base = DB::connection('pgsql_dueno');
        $nueva = fn (int $anexo, string $estado) => ['id' => fake()->uuid(), 'norma_sustento' => 'Norma de prueba', 'anexo' => $anexo, 'fecha_publicacion' => '2026-01-01', 'fecha_inicio_vigencia' => '2026-01-01', 'fuente_url' => 'https://ejemplo.test', 'estado' => $estado];
        $base->beginTransaction();
        try {
            $base->table('tarifario_referencial_mtc')->insert($nueva(1, 'VIGENTE')); // Otro anexo sí puede.
            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('23P01');
            $base->table('tarifario_referencial_mtc')->insert($nueva(3, 'VIGENTE'));
        } finally {
            $base->rollBack();
        }
    }
}
