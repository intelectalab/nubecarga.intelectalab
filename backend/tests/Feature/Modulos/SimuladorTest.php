<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Auditoria\Dominio\Accion;
use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Infraestructura\AvisarCambioDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Correos\CambioDeTarifas;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

/** Recargos, costo por kilómetro, tarifas para cualquier ruta y simulador (doc 11). */
class SimuladorTest extends CasoConBase
{
    use ConEmpresas;

    protected function setUpTraits(): array
    {
        $this->travelTo(now()->parse('2027-03-10 12:00:00', 'America/Lima'));

        return parent::setUpTraits();
    }

    private function ruta(string $nombre = 'Lima a Arequipa', int $km = 1000, ?string $tenant = null): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Ruta::firstOrCreate(['nombre' => $nombre], ['origen_ubigeo' => '150103', 'destino_ubigeo' => '040103', 'km_reales' => $km])->id);
    }

    private function cliente(string $nombre = 'Minera Sur SAC'): string
    {
        return $this->contexto()->durante($this->tenant, fn () => Cliente::firstOrCreate(['razon_social' => $nombre], ['tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999), 'condicion_pago_dias' => 30])->id);
    }

    private function tarifa(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/tarifas', $cambios + ['ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'modelo' => 'VIAJE', 'precio_centimos' => 520000, 'vigencia_desde' => '2027-03-10']);
    }

    private function recargo(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/recargos', $cambios + ['tipo' => 'ESPERA', 'forma' => 'HORA', 'precio_centimos' => 6000, 'vigencia_desde' => '2027-03-10']);
    }

    private function costo(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/costos-km', $cambios + ['unidad' => 'T3S3', 'precio_centimos' => 438, 'vigencia_desde' => '2027-03-10']);
    }

    private function simular(array $cambios = []): TestResponse
    {
        return $this->pedir('POST', '/simulaciones', $cambios + ['ruta_id' => $this->ruta(), 'unidad' => 'T3S3', 'tipo_carga' => 'GENERAL']);
    }

    #[Test]
    public function cada_rol_ve_y_cambia_solo_lo_suyo(): void
    {
        $this->como($this->admin);
        $recargo = $this->recargo()->assertCreated()->json('data.id');
        $costo = $this->costo()->assertCreated()->json('data.id');
        $leer = ['/recargos' => 'T', '/recargos/exportacion' => 'T', '/recargos/ESPERA' => 'T', '/simulaciones/recargos' => 'T', '/costos-km' => 'M', '/costos-km/exportacion' => 'M', '/costos-km/T3S3' => 'M'];
        $escribir = ['/recargos', '/recargos/revision', "/recargos/{$recargo}/cierre", "/recargos/{$recargo}/anulacion", '/costos-km', '/costos-km/revision', "/costos-km/{$costo}/cierre", "/costos-km/{$costo}/anulacion"];
        foreach (['TALLER' => '', 'CONTABILIDAD' => 'M', 'OPERACIONES' => 'T'] as $rol => $ve) {
            $this->como($this->persona($rol, $rol));
            foreach ($leer as $r => $necesita) {
                $this->assertSame(str_contains($ve, $necesita) ? 200 : 403, $this->pedir('GET', $r)->getStatusCode(), "{$rol} {$r}");
            }
            foreach ($escribir as $r) {
                $this->assertSame(403, $this->pedir('POST', $r, ['vigencia_hasta' => '2027-04-01'])->getStatusCode(), "{$rol} {$r}");
            }
            $this->assertSame(str_contains($ve, 'T') ? 200 : 403, $this->simular()->getStatusCode(), $rol);
        }
    }

    #[Test]
    public function lo_de_otra_empresa_no_existe(): void
    {
        [$otra, $otro] = $this->empresa();
        $ruta = $this->ruta('Ajena', 500, $otra);
        $this->como($otro);
        $recargo = $this->recargo()->json('data.id');
        $costo = $this->costo(['unidad' => 'C2'])->json('data.id');
        $this->tarifa(['ruta_id' => null, 'modelo' => 'KILOMETRO', 'precio_centimos' => 550])->assertCreated();

        $this->como($this->admin);
        $this->assertSame([null], $this->pedir('GET', '/recargos')->assertJsonPath('meta.total', 6)->collect('data')->pluck('actual')->unique()->all());
        $this->pedir('GET', '/recargos/ESPERA')->assertOk()->assertJsonPath('data.historial', [])->assertJsonPath('data.estado', 'SIN_PRECIO');
        $this->pedir('GET', '/costos-km')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/costos-km/C2')->assertNotFound();
        $this->assertSame([null], $this->pedir('GET', '/simulaciones/recargos')->collect('data')->pluck('valor')->unique()->all());
        foreach (["/recargos/{$recargo}", "/costos-km/{$costo}"] as $r) {
            $this->pedir('POST', "{$r}/cierre", ['vigencia_hasta' => '2027-04-01'])->assertNotFound();
            $this->pedir('POST', "{$r}/anulacion")->assertNotFound();
        }
        $this->simular(['ruta_id' => $ruta])->assertUnprocessable()->assertJsonPath('error.campo', 'ruta_id');
        $this->simular()->assertJsonPath('data.flete.origen', null)->assertJsonPath('data.cuenta', null);
        $this->recargo(['tenant_id' => $otra])->assertCreated();
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => DB::table('recargo')->count()));
    }

    #[Test]
    public function el_precio_se_busca_en_el_orden_de_la_documentacion(): void
    {
        $this->como($this->admin);
        $minera = $this->cliente();
        $origen = fn (array $con = []) => array_values($this->simular($con)->assertOk()->collect('data.flete')->only(['origen', 'convenio', 'monto'])->sortKeys()->all());

        $this->tarifa(['ruta_id' => null, 'precio_centimos' => 550])->assertUnprocessable()->assertJsonPath('error.campo', 'ruta_id'); // por viaje
        $this->tarifa(['ruta_id' => null, 'modelo' => 'KILOMETRO', 'precio_centimos' => 550])->assertCreated();
        $this->tarifa(['ruta_id' => null, 'modelo' => 'KILOMETRO', 'precio_centimos' => 500, 'cliente_id' => $minera])->assertCreated();
        $this->assertSame([null, 550000, 'CUALQUIER_RUTA'], $origen());
        $this->assertSame(['Minera Sur SAC', 500000, 'CUALQUIER_RUTA'], $origen(['cliente_id' => $minera]));
        $this->tarifa(['precio_centimos' => 520000])->assertCreated();
        // La general de la ruta va antes que cualquier precio sin ruta.
        $this->assertSame([null, 520000, 'RUTA'], $origen(['cliente_id' => $minera]));
        $this->tarifa(['modelo' => 'TONELADA', 'precio_centimos' => 18500, 'cliente_id' => $minera])->assertCreated();
        $this->simular(['cliente_id' => $minera])->assertJsonPath('data.flete.modelo', 'TONELADA')->assertJsonMissingPath('data.flete.monto')->assertJsonPath('data.cuenta', null);
        $this->assertSame(['Minera Sur SAC', 518000, 'RUTA'], $origen(['cliente_id' => $minera, 'cantidad' => 28000]));
        $this->simular(['precio_centimos' => 400000])->assertJsonPath('data.flete.origen', 'MANUAL')->assertJsonPath('data.cuenta.total', 472000);
    }

    #[Test]
    public function dos_tarifas_para_cualquier_ruta_no_rigen_a_la_vez(): void
    {
        $this->como($this->admin);
        $datos = ['ruta_id' => null, 'modelo' => 'KILOMETRO', 'precio_centimos' => 550];
        $id = $this->tarifa($datos)->json('data.id');
        $this->tarifa(['precio_centimos' => 600, 'vigencia_desde' => '2027-04-01'] + $datos)->assertCreated();
        $this->pedir('GET', "/tarifas/{$id}")->assertJsonPath('data.ruta', null)->assertJsonPath('data.vigencia_hasta', '2027-03-31')->assertJsonCount(2, 'data.historial')->assertJsonPath('data.historial.0.cambio', 9.1);
        $this->pedir('GET', '/tarifas?buscar=cualquier')->assertJsonPath('meta.total', 2);
        $this->pedir('GET', '/tarifas/exportacion')->assertOk();
        $this->contexto()->durante($this->tenant, function () use ($id): void {
            $fila = (array) DB::table('tarifa')->find($id);
            foreach (['23P01' => [], '23514' => ['modelo' => 'VIAJE', 'vigencia_desde' => '2026-01-01', 'vigencia_hasta' => '2026-02-01']] as $codigo => $cambio) {
                try {
                    DB::transaction(fn () => DB::table('tarifa')->insert($cambio + ['id' => (string) str()->uuid()] + $fila));
                    $this->fail('No debió pasar.');
                } catch (QueryException $e) {
                    $this->assertSame((string) $codigo, $e->getCode());
                }
            }
        });
    }

    #[Test]
    public function calcula_recargos_igv_y_margen(): void
    {
        $this->como($this->admin);
        $this->tarifa();
        $this->costo();
        $this->recargo();
        $this->recargo(['tipo' => 'PELIGROSA', 'forma' => 'PORCENTAJE', 'porcentaje_centesimos' => 1500, 'precio_centimos' => null])->assertCreated();
        $r = $this->simular(['recargos' => [['tipo' => 'PELIGROSA'], ['tipo' => 'ESPERA', 'horas' => 3]]])->assertOk();
        $r->assertJsonPath('data.cuenta.recargos.0', ['tipo' => 'PELIGROSA', 'nombre' => 'Carga peligrosa', 'forma' => 'PORCENTAJE', 'valor' => 1500, 'horas' => null, 'monto' => 78000])
            ->assertJsonPath('data.cuenta.recargos.1.monto', 18000)
            ->assertJsonPath('data.cuenta.subtotal', 616000)->assertJsonPath('data.cuenta.igv', 110880)->assertJsonPath('data.cuenta.total', 726880)
            ->assertJsonPath('data.costo', ['por_km' => 438, 'km' => 1000, 'monto' => 438000, 'margen' => 178000, 'porcentaje' => 28.9])->assertJsonPath('data.alcanza', true);
        $this->simular(['vuelve_vacio' => true])->assertJsonPath('data.costo.km', 2000)->assertJsonPath('data.costo.margen', -356000)->assertJsonPath('data.alcanza', false);
        $this->simular(['costo_km_centimos' => 520])->assertJsonPath('data.costo.margen', 0)->assertJsonPath('data.alcanza', true);
        $this->simular(['unidad' => 'C2', 'precio_centimos' => 100])->assertJsonPath('data.alcanza', null)->assertJsonPath('data.costo', null);
        $this->simular(['recargos' => [['tipo' => 'NOCTURNO']]])->assertUnprocessable()->assertJsonPath('error.codigo', 'RECARGO_SIN_PRECIO');
        $this->assertNotContains('CREO', $this->auditoria());
    }

    #[Test]
    public function sin_ver_margenes_solo_se_dice_si_alcanza(): void
    {
        $this->como($this->admin);
        $this->tarifa(['precio_centimos' => 400000]);
        $this->costo();
        $this->como($this->persona('OPERACIONES', 'Operaciones'));
        // El costo que intente poner no cuenta: así no averigua el margen.
        $this->simular(['costo_km_centimos' => 1])->assertOk()->assertJsonPath('data.alcanza', false)->assertJsonPath('data.costo', null)->assertDontSee('438');
        $this->pedir('GET', '/tarifas')->assertJsonPath('data.0.bajo_costo', true)->assertDontSee('438');
    }

    #[Test]
    #[TestWith([['tipo_carga' => null], 'tipo_carga'])]
    #[TestWith([['unidad' => 'T9S9'], 'unidad'])]
    #[TestWith([['cantidad' => 0], 'cantidad'])]
    #[TestWith([['cantidad' => 1.5], 'cantidad'])]
    #[TestWith([['precio_centimos' => -1], 'precio_centimos'])]
    #[TestWith([['costo_km_centimos' => 100001], 'costo_km_centimos'])]
    #[TestWith([['recargos' => [['tipo' => 'ORO']]], 'recargos.0.tipo'])]
    #[TestWith([['recargos' => [['tipo' => 'ESPERA'], ['tipo' => 'ESPERA']]], 'recargos.0.tipo'])]
    #[TestWith([['recargos' => [['tipo' => 'ESPERA', 'horas' => 0]]], 'recargos.0.horas'])]
    public function el_simulador_rechaza_lo_que_no_es_valido(array $cambio, string $campo): void
    {
        $this->como($this->admin)->simular($cambio)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
    }

    #[Test]
    public function recargos_y_costos_rechazan_lo_que_no_es_valido(): void
    {
        $this->como($this->admin);
        foreach ([[['tipo' => 'ORO'], 'tipo'], [['forma' => 'KILO'], 'forma'], [['precio_centimos' => 0], 'precio_centimos'], [['precio_centimos' => null], 'precio_centimos'], [['forma' => 'PORCENTAJE'], 'porcentaje_centesimos'],
            [['forma' => 'PORCENTAJE', 'porcentaje_centesimos' => 10001], 'porcentaje_centesimos'], [['vigencia_desde' => '2027-03-09'], 'vigencia_desde'], [['vigencia_hasta' => '2027-03-09'], 'vigencia_hasta']] as [$cambio, $campo]) {
            $this->recargo($cambio)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        foreach ([[['unidad' => 'T9S9'], 'unidad'], [['precio_centimos' => 100001], 'precio_centimos'], [['vigencia_desde' => '2027-03-09'], 'vigencia_desde']] as [$cambio, $campo]) {
            $this->costo($cambio)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        }
        // Lo que no corresponde a la forma elegida se ignora.
        $this->recargo(['porcentaje_centesimos' => 500])->assertCreated();
        $this->pedir('GET', '/recargos/ESPERA')->assertJsonPath('data.actual.valor', 6000);
    }

    #[Test]
    public function un_recargo_nuevo_cierra_el_anterior_y_anularlo_lo_devuelve(): void
    {
        $this->como($this->admin);
        $viejo = $this->recargo()->json('data.id');
        $nuevo = ['precio_centimos' => 7000, 'vigencia_desde' => '2027-04-01'];
        $this->pedir('POST', '/recargos/revision', $nuevo + ['tipo' => 'ESPERA', 'forma' => 'HORA'])->assertOk()
            ->assertJsonPath('data', ['ejemplo' => ['cantidad' => 3, 'monto' => 21000], 'reemplaza' => ['forma' => 'HORA', 'valor' => 6000, 'termina' => '2027-03-31'], 'impedimento' => null]);
        $id = $this->recargo($nuevo)->assertCreated()->json('data.id');
        $this->recargo()->assertUnprocessable()->assertJsonPath('error.codigo', 'HAY_POSTERIOR');
        $this->pedir('GET', '/recargos/ESPERA')->assertJsonPath('data.estado', 'VIGENTE')->assertJsonPath('data.actual.valor', 6000)->assertJsonPath('data.proximo_desde', '2027-04-01')
            ->assertJsonPath('data.historial.0.cambio', 16.7)->assertJsonPath('data.historial.0.estado', 'PROGRAMADA');
        $this->pedir('POST', "/recargos/{$id}/anulacion")->assertOk();
        $this->pedir('GET', '/recargos/ESPERA')->assertJsonPath('data.actual.vigencia_hasta', null)->assertJsonPath('data.proximo_desde', null)->assertJsonPath('data.historial.0.estado', 'ANULADA');
        $this->recargo(['vigencia_desde' => '2027-03-20'])->assertUnprocessable()->assertJsonPath('error.codigo', 'YA_RIGE');
        $this->pedir('POST', "/recargos/{$viejo}/cierre", ['vigencia_hasta' => '2027-03-10'])->assertOk();
        $this->travelTo(now()->parse('2027-03-11 08:00:00', 'America/Lima'));
        $this->como($this->admin)->pedir('GET', '/recargos/ESPERA')->assertJsonPath('data.estado', 'CERRADA');
        $this->assertNull($this->pedir('GET', '/simulaciones/recargos')->collect('data')->firstWhere('tipo', 'ESPERA')['valor']);
    }

    #[Test]
    public function las_listas_muestran_lo_que_falta_filtran_y_ordenan(): void
    {
        $this->como($this->admin);
        $this->recargo(['tipo' => 'NOCTURNO', 'forma' => 'FIJO', 'precio_centimos' => 20000]);
        $this->recargo(['vigencia_desde' => '2027-04-01']);
        $this->tarifa(['unidad' => 'C2']); // Tiene tarifa y le falta su costo.
        $this->costo();
        $nombres = fn (string $r) => $this->pedir('GET', $r)->assertOk()->collect('data')->pluck('codigo')->all();
        $this->assertSame(['PELIGROSA', 'SOBREDIMENSIONADA', 'NOCTURNO', 'DIFICIL_ACCESO', 'RETORNO_VACIO', 'ESPERA'], $nombres('/recargos'));
        $this->assertSame(['ESPERA'], $nombres('/recargos?estado=PROGRAMADA'));
        $this->assertCount(4, $nombres('/recargos?estado=SIN_PRECIO'));
        $this->assertSame(['DIFICIL_ACCESO'], $nombres('/recargos?buscar=dificil'));
        $this->assertSame(['ESPERA', 'NOCTURNO'], array_slice($nombres('/recargos?orden=precio'), 0, 2));
        foreach (['desde', 'estado'] as $orden) {
            $this->assertCount(6, $nombres("/recargos?orden={$orden}&direccion=desc"));
        }
        $this->assertSame(['C2', 'T3S3'], $nombres('/costos-km'));
        $this->assertSame(['C2'], $nombres('/costos-km?estado=SIN_PRECIO'));
        $this->pedir('GET', '/recargos?orden=tenant_id')->assertUnprocessable();
        $this->pedir('GET', '/recargos/ORO')->assertNotFound();
        $this->pedir('GET', '/recargos/ESPERA')->assertJsonPath('data.actual.autor', 'Mariela Rojas');

        foreach (['/recargos' => ['Horario nocturno', 'Sin registrar', 'Programado'], '/costos-km' => ['4.38', 'Sin registrar']] as $r => $textos) {
            $lector = new Reader;
            $lector->open($this->pedir('GET', "{$r}/exportacion")->assertOk()->baseResponse->getFile()->getPathname());
            $celdas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $celdas[] = $fila->toArray();
                }
            }
            $lector->close();
            foreach ($textos as $texto) {
                $this->assertStringContainsString($texto, json_encode($celdas, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    #[Test]
    #[TestWith(['recargo'])]
    #[TestWith(['costo_km'])]
    public function la_base_impide_cambiar_borrar_o_cruzar_fechas(string $tabla): void
    {
        $this->como($this->admin);
        $id = ($tabla === 'recargo' ? $this->recargo() : $this->costo())->json('data.id');
        $this->contexto()->durante($this->tenant, function () use ($tabla, $id): void {
            $fila = (array) DB::table($tabla)->find($id);
            foreach ([
                '23P01' => [fn () => DB::table($tabla)->insert(['id' => (string) str()->uuid(), 'vigencia_desde' => '2028-01-01'] + $fila)],
                '42501' => [fn () => DB::table($tabla)->update(['precio_centimos' => 1]), fn () => DB::table($tabla)->delete(), fn () => DB::table('tipo_recargo')->delete()],
            ] as $codigo => $intentos) {
                foreach ($intentos as $intento) {
                    try {
                        DB::transaction($intento);
                        $this->fail('No debió pasar.');
                    } catch (QueryException $e) {
                        $this->assertSame((string) $codigo, $e->getCode());
                    }
                }
            }
        });
        $this->expectException(QueryException::class);
        DB::connection('pgsql_plataforma')->table($tabla)->count();
    }

    #[Test]
    public function queda_en_la_auditoria_y_se_avisa_sin_cifras(): void
    {
        $otro = $this->persona('ADMINISTRADOR', 'Otra Persona');
        $this->como($this->admin);
        $this->tarifa(['ruta_id' => null, 'modelo' => 'KILOMETRO', 'precio_centimos' => 550]);
        $this->recargo(['tipo' => 'PELIGROSA', 'forma' => 'PORCENTAJE', 'porcentaje_centesimos' => 1550]);
        $this->costo();
        $this->costo(['precio_centimos' => 450, 'vigencia_desde' => '2027-04-01']);
        $filas = $this->pedir('GET', '/auditoria?grupo=TARIFAS')->assertOk()->collect('data');
        $this->assertCount(5, $filas);
        $this->assertTrue($filas->every(fn ($f) => $f['critica']));
        $this->assertEqualsCanonicalizing(['Tarifa de cualquier ruta, T3S3', 'Recargo: Carga peligrosa', 'Costo por km de T3S3'], $filas->pluck('sobre')->unique()->all());
        $texto = $filas->flatMap(fn ($f) => [$f['accion'], $f['antes'], $f['despues']])->implode(' ');
        $this->assertStringContainsString('Se cobra: porcentaje del flete. Porcentaje: 15.5 %', $texto);
        $this->assertStringContainsString('Costo por km: S/ 4.38', $texto);
        $this->assertDoesNotMatchRegularExpression('/Otro dato|_/', $texto);

        // Estos nombres se arman al registrar: se comprueba que existan todos.
        foreach (['CREO', 'CERRO', 'ANULO', 'REABRIO'] as $accion) {
            foreach (['TARIFA', 'RECARGO', 'COSTO'] as $de) {
                $this->assertTrue(Accion::conocida("{$accion}_{$de}") && in_array("{$accion}_{$de}", Accion::CRITICAS, true), "{$accion}_{$de}");
            }
        }

        Mail::fake();
        (new AvisarCambioDeTarifas($this->tenant, $this->admin->id, now()->subHour()->toIso8601String()))->handle($this->contexto());
        Mail::assertSent(CambioDeTarifas::class, fn (CambioDeTarifas $c) => $c->hasTo($otro->email) && str_contains($c->render(), 'cambió 1 tarifa, 1 recargo y 1 costo por kilómetro.') && ! str_contains($c->render(), '4.38'));
    }
}
