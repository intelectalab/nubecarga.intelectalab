<?php

namespace Tests\Feature\Modulos;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class TramosOficialesTest extends CasoConBase
{
    use ConEmpresas;

    private function distrito(string $nombre): string
    {
        return DB::table('ubigeo')->whereRaw('lower(distrito) = lower(?)', [$nombre])->orderBy('codigo')->value('codigo');
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['nombre' => 'Norte', 'origen_ubigeo' => $this->distrito('Ate'), 'destino_ubigeo' => $this->distrito('Huanchaco'), 'km_reales' => 560];
    }

    private function tramo(string $destino, string $carretera = '%'): object
    {
        return DB::table('tramo_anexo_ii')->where('destino', $destino)->where('carretera', 'like', $carretera)->first();
    }

    #[Test]
    public function la_tabla_esta_completa_y_calza_con_la_norma(): void
    {
        $norma = DB::table('tarifario_referencial_mtc')->where('anexo', 2)->sole();
        $this->assertSame(['D.S. 022-2025-MTC', '2025-12-30', '2025-12-31', null, 'VIGENTE'], [$norma->norma_sustento, $norma->fecha_publicacion, $norma->fecha_inicio_vigencia, $norma->fecha_fin_vigencia, $norma->estado]);
        $this->assertSame([164, 11], [DB::table('tramo_anexo_ii')->count(), DB::table('tramo_anexo_ii')->distinct()->count('carretera')]);
        // El que cita el doc 13, y tomados del PDF: el primero, el último y los tres caminos a Cusco.
        foreach ([
            ['Trujillo', '%', '557.24', 15748], ['Ovalo de Chancay', '%', '82.64', 6914], ['Puno', '%Arequipa%', '1566.80', 44279], ['Ilo', '%', '1305.57', 36897],
            ['Cusco', '%Nazca%', '1566.43', 44269], ['Cusco', '%Huaytará%', '2014.22', 56924], ['Cusco', '%Oroya%', '2237.99', 63248],
        ] as [$destino, $carretera, $km, $centimos]) {
            $t = $this->tramo($destino, $carretera);
            $this->assertSame([$km, $centimos, 'PEN'], [$t->km_virtual_acumulado, $t->valor_tm_centimos, $t->moneda], $destino);
        }
    }

    #[Test]
    public function la_aplicacion_no_puede_cambiar_ninguna_cifra(): void
    {
        $this->assertFalse(DB::selectOne("SELECT has_table_privilege('tramo_anexo_ii', 'INSERT') OR has_table_privilege('tramo_anexo_ii', 'UPDATE') OR has_table_privilege('tramo_anexo_ii', 'DELETE') AS x")->x);
        $this->expectException(QueryException::class);
        DB::table('tramo_anexo_ii')->update(['valor_tm_centimos' => 1]);
    }

    #[Test]
    public function solo_la_pide_quien_registra_rutas(): void
    {
        foreach (['TALLER' => 403, 'CONTABILIDAD' => 403, 'OPERACIONES' => 200] as $rol => $estado) {
            $this->como($this->persona($rol, $rol))->pedir('GET', '/tramos-oficiales')->assertStatus($estado);
        }
        $this->pedir('GET', '/tramos-oficiales')->assertJsonCount(164, 'data.tramos')->assertJsonPath('data.norma', ['nombre' => 'D.S. 022-2025-MTC', 'desde' => '2025-12-31']);
    }

    #[Test]
    public function se_elige_se_ve_y_se_quita(): void
    {
        $t = $this->tramo('Trujillo');
        $id = $this->como($this->admin)->pedir('POST', '/rutas', $this->datos(['tramo_anexo_ii_id' => $t->id]))->assertCreated()->json('data.id');
        $this->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.tramo', [
            'id' => $t->id, 'destino' => 'Trujillo', 'carretera' => 'Lima - Aguas Verdes', 'km_virtual' => 557.24, 'valor_tm' => 15748, 'moneda' => 'PEN', 'norma' => 'D.S. 022-2025-MTC', 'desde' => '2025-12-31',
        ])->assertJsonPath('data.tramo_retirado', null)->assertJsonPath('data.km_reales', 560);
        $this->pedir('GET', '/rutas?orden=tramo')->assertJsonPath('data.0.tramo.destino', 'Trujillo');
        $this->pedir('GET', '/rutas/resumen')->assertJsonPath('data.con_tramo', 1);
        $this->pedir('PUT', "/rutas/{$id}", $this->datos(['km_reales' => 561]))->assertOk(); // Sin el campo, no lo toca.
        $this->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.tramo.id', $t->id);
        $this->travel(1)->seconds();
        $this->pedir('PUT', "/rutas/{$id}", $this->datos(['km_reales' => 561, 'tramo_anexo_ii_id' => null]))->assertOk();
        $this->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.tramo', null)->assertJsonPath('data.tramo_retirado', null);
        $ultimo = $this->pedir('GET', '/auditoria?grupo=RUTAS&orden=fecha&direccion=desc')->json('data.0');
        $this->assertSame(['Tramo oficial: Trujillo, por Aguas Verdes', 'Tramo oficial: sin elegir'], [$ultimo['antes'], $ultimo['despues']]);
    }

    #[Test]
    public function rechaza_lo_que_no_esta_en_la_tabla_o_no_sale_de_lima(): void
    {
        $t = $this->tramo('Trujillo')->id;
        $this->como($this->admin);
        foreach (['Trujillo', fake()->uuid(), ['x']] as $malo) {
            $r = $this->pedir('POST', '/rutas', $this->datos(['tramo_anexo_ii_id' => $malo]))->assertUnprocessable()->assertJsonPath('error.campo', 'tramo_anexo_ii_id');
            $this->assertStringNotContainsString('_', $r->json('error.mensaje'));
        }
        $deTrujillo = ['origen_ubigeo' => $this->distrito('Huanchaco'), 'destino_ubigeo' => $this->distrito('Ate')];
        $this->pedir('POST', '/rutas', $this->datos($deTrujillo + ['tramo_anexo_ii_id' => $t]))->assertUnprocessable()->assertJsonPath('error.codigo', 'TRAMO_NO_CORRESPONDE');
        // Huacho es del departamento de Lima, pero no de la ciudad.
        $this->pedir('POST', '/rutas', $this->datos(['origen_ubigeo' => $this->distrito('Huacho'), 'tramo_anexo_ii_id' => $t]))->assertUnprocessable();
        $id = $this->pedir('POST', '/rutas', $this->datos(['origen_ubigeo' => $this->distrito('Ventanilla'), 'tramo_anexo_ii_id' => $t]))->assertCreated()->json('data.id');
        $this->pedir('PUT', "/rutas/{$id}", $this->datos($deTrujillo))->assertUnprocessable()->assertJsonPath('error.codigo', 'TRAMO_NO_CORRESPONDE');
        $this->pedir('PUT', "/rutas/{$id}", $this->datos($deTrujillo + ['tramo_anexo_ii_id' => null]))->assertOk();
    }

    #[Test]
    public function con_la_norma_del_ano_siguiente_la_ruta_toma_sola_los_valores_nuevos(): void
    {
        [$trujillo, $ilo] = [$this->tramo('Trujillo'), $this->tramo('Ilo')];
        $this->travelTo('2026-12-30 12:00:00');
        $id = $this->como($this->admin)->pedir('POST', '/rutas', $this->datos(['tramo_anexo_ii_id' => $trujillo->id]))->json('data.id');
        $sur = $this->pedir('POST', '/rutas', $this->datos(['nombre' => 'Sur', 'tramo_anexo_ii_id' => $ilo->id]))->json('data.id');

        $dueno = DB::connection('pgsql_dueno');
        [$norma, $nuevo] = [fake()->uuid(), fake()->uuid()];
        $dueno->table('tarifario_referencial_mtc')->where('anexo', 2)->update(['fecha_fin_vigencia' => '2026-12-31']);
        $dueno->table('tarifario_referencial_mtc')->insert(['id' => $norma, 'norma_sustento' => 'Norma de prueba', 'anexo' => 2, 'fecha_publicacion' => '2026-12-31', 'fecha_inicio_vigencia' => '2027-01-01', 'fuente_url' => 'https://ejemplo.test', 'estado' => 'VIGENTE']);
        $dueno->table('tramo_anexo_ii')->insert(['id' => $nuevo, 'tarifario_id' => $norma, 'carretera' => $trujillo->carretera, 'destino' => 'Trujillo', 'km_virtual_acumulado' => '557.24', 'valor_tm_centimos' => 16000]);
        try {
            $this->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.tramo.valor_tm', 15748); // Todavía es 2026.
            $this->travelTo('2027-01-01 04:30:00'); // En Lima aún es 31 de diciembre.
            $this->como($this->admin)->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.tramo.valor_tm', 15748);
            $this->travelTo('2027-01-01 05:30:00');
            $this->como($this->admin)->pedir('GET', "/rutas/{$id}")->assertJsonPath('data.tramo.valor_tm', 16000)->assertJsonPath('data.tramo.norma', 'Norma de prueba');
            $this->pedir('GET', '/tramos-oficiales')->assertJsonCount(1, 'data.tramos');
            // Guardar sin cambiar nada no cuenta como un cambio de tramo.
            $eventos = fn () => $this->pedir('GET', '/auditoria?grupo=RUTAS')->json('meta.total');
            $antes = $eventos();
            $this->pedir('PUT', "/rutas/{$id}", $this->datos(['tramo_anexo_ii_id' => $nuevo]))->assertOk();
            $this->assertSame($antes, $eventos());
            // La norma nueva ya no trae Ilo: se avisa, y no se puede volver a elegir el de antes.
            $this->pedir('GET', "/rutas/{$sur}")->assertJsonPath('data.tramo', null)->assertJsonPath('data.tramo_retirado', 'Ilo');
            $this->pedir('GET', '/rutas/resumen')->assertJsonPath('data.con_tramo', 1);
            $this->pedir('POST', '/rutas', $this->datos(['nombre' => 'Otra', 'tramo_anexo_ii_id' => $ilo->id]))->assertUnprocessable()->assertJsonPath('error.codigo', 'TRAMO_NO_VIGENTE');
        } finally {
            $dueno->table('tramo_anexo_ii')->where('tarifario_id', $norma)->delete();
            $dueno->table('tarifario_referencial_mtc')->where('id', $norma)->delete();
            $dueno->table('tarifario_referencial_mtc')->where('anexo', 2)->update(['fecha_fin_vigencia' => null]);
        }
    }
}
