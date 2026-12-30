<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Maestros\Infraestructura\Modelos\Cliente;
use App\Modulos\Maestros\Infraestructura\Modelos\Ruta;
use App\Modulos\Tarifario\Infraestructura\AvisarCambioDeTarifas;
use App\Modulos\Tarifario\Infraestructura\Correos\CambioDeTarifas;
use App\Modulos\Tarifario\Infraestructura\ListaDeTarifas;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class TarifasTest extends CasoConBase
{
    use ConEmpresas;

    private const MEDIODIA = '2027-03-10 12:00:00'; // hora de Lima

    protected function setUpTraits(): array
    {
        $this->travelTo(now()->parse(self::MEDIODIA, 'America/Lima'));

        return parent::setUpTraits();
    }

    private function ruta(string $nombre = 'Lima a Arequipa', int $km = 1012, ?string $tenant = null): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Ruta::firstOrCreate(['nombre' => $nombre], ['origen_ubigeo' => '150103', 'destino_ubigeo' => '040103', 'km_reales' => $km])->id);
    }

    private function cliente(string $nombre = 'Minera Sur SAC', ?string $tenant = null): string
    {
        return $this->contexto()->durante($tenant ?? $this->tenant, fn () => Cliente::firstOrCreate(['razon_social' => $nombre], ['tipo_documento' => 'DNI', 'numero_documento' => (string) random_int(10000000, 99999999), 'condicion_pago_dias' => 30])->id);
    }

    private function datos(array $cambios = []): array
    {
        // La ruta de siempre solo se crea si no se pide otra.
        return $cambios + (array_key_exists('ruta_id', $cambios) ? [] : ['ruta_id' => $this->ruta()]) + ['cliente_id' => null, 'unidad' => 'T3S3', 'tipo_carga' => null, 'modelo' => 'VIAJE', 'precio_centimos' => 480000, 'vigencia_desde' => '2027-03-10', 'vigencia_hasta' => null];
    }

    private function tarifa(array $cambios = []): string
    {
        return $this->pedir('POST', '/tarifas', $this->datos($cambios))->assertCreated()->json('data.id');
    }

    private function vigencia(string $id): array
    {
        return array_values($this->pedir('GET', "/tarifas/{$id}")->assertOk()->collect('data')->only(['vigencia_desde', 'vigencia_hasta', 'estado'])->sortKeys()->all());
    }

    #[Test]
    public function operaciones_las_ve_y_solo_el_administrador_las_cambia(): void
    {
        $id = $this->como($this->admin)->tarifa();
        $this->cliente();
        $leer = ['/tarifas', '/tarifas/resumen', '/tarifas/opciones', '/tarifas/exportacion', "/tarifas/{$id}"];
        $escribir = ['/tarifas', '/tarifas/revision', "/tarifas/{$id}/cierre", "/tarifas/{$id}/anulacion"];
        foreach (['TALLER' => 403, 'CONTABILIDAD' => 403, 'OPERACIONES' => 200] as $rol => $estado) {
            $this->como($this->persona($rol, $rol));
            foreach ($leer as $r) {
                $this->assertSame($estado, $this->pedir('GET', $r)->getStatusCode(), "{$rol} {$r}");
            }
            foreach ($escribir as $r) {
                $this->pedir('POST', $r, $this->datos(['vigencia_hasta' => '2027-04-01']))->assertForbidden();
            }
        }
        // Quien solo mira no recibe la lista completa de clientes.
        $this->pedir('GET', '/tarifas/opciones')->assertJsonPath('data.clientes', [])->assertJsonPath('data.con_convenio', []);
        $this->assertSame('VIGENTE', $this->vigencia($id)[0]);
    }

    #[Test]
    public function sin_permiso_de_tarifas_la_ruta_no_dice_cuantas_tiene(): void
    {
        $this->como($this->admin)->tarifa();
        $this->pedir('GET', '/rutas')->assertJsonPath('data.0.tarifas', 1);
        $this->como($this->persona('CONTABILIDAD', 'Conta'));
        $this->pedir('GET', '/rutas')->assertOk()->assertJsonMissingPath('data.0.tarifas');
        $this->pedir('GET', '/rutas/'.$this->ruta())->assertOk()->assertJsonMissingPath('data.tarifas');
    }

    #[Test]
    public function las_tarifas_de_otra_empresa_no_existen(): void
    {
        [$otra, $otro] = $this->empresa();
        [$ruta, $cliente] = [$this->ruta('De otra', 500, $otra), $this->cliente('Ajeno SAC', $otra)];
        $id = $this->como($otro)->tarifa(['ruta_id' => $ruta, 'cliente_id' => $cliente]);
        $this->como($this->admin);
        $this->pedir('GET', '/tarifas?estado=TODAS')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', "/tarifas?estado=TODAS&ruta={$ruta}&para={$cliente}")->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/tarifas/resumen')->assertJsonPath('data', ['generales' => 0, 'convenios' => 0, 'vencen' => 0, 'programadas' => 0, 'rutas' => 0, 'rutas_sin_tarifa' => 0]);
        $this->pedir('GET', '/tarifas/opciones')->assertJsonPath('data.rutas', [])->assertJsonPath('data.con_convenio', [])->assertJsonPath('data.clientes', []);
        $this->pedir('GET', "/tarifas/{$id}")->assertNotFound();
        $this->pedir('POST', "/tarifas/{$id}/cierre", ['vigencia_hasta' => '2027-04-01'])->assertNotFound();
        $this->pedir('POST', "/tarifas/{$id}/anulacion")->assertNotFound();
        foreach (['/tarifas', '/tarifas/revision'] as $r) {
            $this->pedir('POST', $r, $this->datos(['ruta_id' => $ruta]))->assertUnprocessable()->assertJsonPath('error.campo', 'ruta_id');
            $this->pedir('POST', $r, $this->datos(['cliente_id' => $cliente]))->assertUnprocessable()->assertJsonPath('error.campo', 'cliente_id');
        }
        $this->tarifa(['tenant_id' => $otra]);
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => DB::table('tarifa')->count()));
    }

    #[Test]
    #[TestWith([['ruta_id' => null], 'ruta_id'])] // Sin ruta solo va por kilómetro.
    #[TestWith([['ruta_id' => 'x'], 'ruta_id'])]
    #[TestWith([['unidad' => 'T9S9'], 'unidad'])]
    #[TestWith([['tipo_carga' => 'ORO'], 'tipo_carga'])]
    #[TestWith([['modelo' => 'KILO'], 'modelo'])]
    #[TestWith([['precio_centimos' => 0], 'precio_centimos'])]
    #[TestWith([['precio_centimos' => -5], 'precio_centimos'])]
    #[TestWith([['precio_centimos' => 10.5], 'precio_centimos'])]
    #[TestWith([['precio_centimos' => 100000001], 'precio_centimos'])]
    #[TestWith([['vigencia_desde' => '2027-03-09'], 'vigencia_desde'])]
    #[TestWith([['vigencia_desde' => '10/03/2027'], 'vigencia_desde'])]
    #[TestWith([['vigencia_hasta' => '2027-03-09'], 'vigencia_hasta'])]
    public function lo_que_no_es_valido_se_rechaza_y_dice_en_que_campo(array $cambio, string $campo): void
    {
        $this->como($this->admin)->pedir('POST', '/tarifas', $this->datos($cambio))->assertUnprocessable()->assertJsonPath('error.campo', $campo);
    }

    #[Test]
    public function hoy_es_el_dia_del_peru(): void
    {
        $this->travelTo(now()->parse('2027-03-10 23:30:00', 'America/Lima')); // En UTC ya es 11.
        $this->assertSame('VIGENTE', $this->vigencia($this->como($this->admin)->tarifa())[0]);
    }

    #[Test]
    public function una_ruta_o_un_cliente_inactivo_no_se_elige(): void
    {
        $this->como($this->admin);
        $datos = $this->datos(['cliente_id' => $this->cliente()]);
        $this->contexto()->durante($this->tenant, fn () => Cliente::query()->update(['estado' => 'INACTIVO']));
        $this->pedir('POST', '/tarifas', $datos)->assertJsonPath('error.campo', 'cliente_id');
        $this->contexto()->durante($this->tenant, fn () => Ruta::query()->update(['estado' => 'INACTIVO']));
        $this->pedir('POST', '/tarifas', $datos)->assertJsonPath('error.campo', 'ruta_id');
    }

    #[Test]
    public function un_precio_nuevo_cierra_el_anterior_el_dia_antes_aunque_se_cobre_distinto(): void
    {
        $vieja = $this->como($this->admin)->tarifa();
        $this->pedir('POST', '/tarifas/revision', $this->datos(['modelo' => 'TONELADA', 'precio_centimos' => 12500, 'vigencia_desde' => '2027-04-01']))->assertOk()
            ->assertJsonPath('data.ejemplo', ['cantidad' => 28, 'flete' => ['centimos' => 350000, 'moneda' => 'PEN']])
            ->assertJsonPath('data.reemplaza', ['modelo' => 'VIAJE', 'precio' => ['centimos' => 480000, 'moneda' => 'PEN'], 'termina' => '2027-03-31']);
        $this->assertSame(['VIGENTE', '2027-03-10', null], $this->vigencia($vieja)); // Revisar no guarda nada.

        $nueva = $this->tarifa(['modelo' => 'TONELADA', 'precio_centimos' => 12500, 'vigencia_desde' => '2027-04-01']);
        $this->assertSame(['VIGENTE', '2027-03-10', '2027-03-31'], $this->vigencia($vieja));
        $this->assertSame(['PROGRAMADA', '2027-04-01', null], $this->vigencia($nueva));

        $this->travelTo(now()->parse('2027-04-01 00:01:00', 'America/Lima'));
        $this->como($this->admin);
        $this->assertSame('CERRADA', $this->vigencia($vieja)[0]);
        $this->assertSame('VIGENTE', $this->vigencia($nueva)[0]);
        $this->pedir('GET', "/tarifas/{$nueva}")->assertJsonPath('data.historial.0.cambio', null)->assertJsonPath('data.historial.1.precio.centimos', 480000)->assertJsonPath('data.historial.0.autor', 'Mariela Rojas');
    }

    #[Test]
    public function no_se_registra_dos_veces_lo_mismo_ni_encima_de_una_programada(): void
    {
        $this->como($this->admin)->tarifa();
        $this->pedir('POST', '/tarifas', $this->datos(['vigencia_desde' => '2027-03-20']))->assertUnprocessable()->assertJsonPath('error.codigo', 'YA_RIGE');
        $this->pedir('POST', '/tarifas', $this->datos(['precio_centimos' => 500000]))->assertUnprocessable()->assertJsonPath('error.codigo', 'HAY_POSTERIOR');
        $this->tarifa(['precio_centimos' => 500000, 'vigencia_desde' => '2027-04-01']);
        $this->pedir('POST', '/tarifas', $this->datos(['precio_centimos' => 510000, 'vigencia_desde' => '2027-03-20']))->assertUnprocessable()->assertJsonPath('error.codigo', 'HAY_POSTERIOR');
        $this->pedir('POST', '/tarifas/revision', $this->datos(['precio_centimos' => 510000, 'vigencia_desde' => '2027-03-20']))->assertOk()->assertJsonPath('data.impedimento', fn (?string $m) => str_contains((string) $m, '01/04/2027'));
        // Una que termina antes de que empiece la programada sí entra.
        $this->tarifa(['precio_centimos' => 510000, 'vigencia_desde' => '2027-03-20', 'vigencia_hasta' => '2027-03-31']);
    }

    #[Test]
    public function otra_unidad_otra_carga_u_otro_cliente_son_tarifas_aparte(): void
    {
        $id = $this->como($this->admin)->tarifa();
        $this->tarifa(['unidad' => 'C2']);
        $this->tarifa(['tipo_carga' => 'REFRIGERADA']);
        $this->tarifa(['cliente_id' => $this->cliente()]);
        $this->tarifa(['cliente_id' => $this->cliente('Agro Norte SAC')]);
        $this->assertSame(['VIGENTE', '2027-03-10', null], $this->vigencia($id));
        $r = $this->pedir('GET', "/tarifas/{$id}");
        $this->assertSame([null, 'Agro Norte SAC', 'Minera Sur SAC'], $r->collect('data.otras')->pluck('cliente.nombre')->all());
        $this->pedir('GET', '/tarifas/resumen')->assertJsonPath('data.generales', 3)->assertJsonPath('data.convenios', 2)->assertJsonPath('data.rutas', 1)->assertJsonPath('data.rutas_sin_tarifa', 0);
    }

    #[Test]
    public function se_cobra_primero_el_convenio_y_la_carga_especifica_antes_que_cualquiera(): void
    {
        $this->como($this->admin);
        $cliente = $this->cliente();
        $cobra = fn (string $carga, ?string $c = null, string $dia = '2027-03-10') => $this->contexto()->durante($this->tenant, fn () => app(ListaDeTarifas::class)->queSeCobra($this->ruta(), 'T3S3', $carga, $c, $dia)?->precio_centimos);
        $this->assertNull($cobra('GENERAL', $cliente));
        $this->tarifa(['precio_centimos' => 100]);
        $this->tarifa(['precio_centimos' => 200, 'tipo_carga' => 'REFRIGERADA']);
        $this->assertSame([100, 200, 200], [$cobra('GENERAL', $cliente), $cobra('REFRIGERADA'), $cobra('REFRIGERADA', $cliente)]);
        $this->tarifa(['precio_centimos' => 300, 'cliente_id' => $cliente]);
        $this->assertSame([300, 300, 200], [$cobra('GENERAL', $cliente), $cobra('REFRIGERADA', $cliente), $cobra('REFRIGERADA', $this->cliente('Otro SAC'))]);
        $this->tarifa(['precio_centimos' => 400, 'cliente_id' => $cliente, 'tipo_carga' => 'REFRIGERADA', 'vigencia_desde' => '2027-04-01']);
        $this->assertSame([300, 400], [$cobra('REFRIGERADA', $cliente), $cobra('REFRIGERADA', $cliente, '2027-04-01')]);
    }

    #[Test]
    public function cerrar_pide_un_dia_de_hoy_en_adelante_y_anterior_al_que_ya_tiene(): void
    {
        $id = $this->como($this->admin)->tarifa();
        $cerrar = fn (?string $dia) => $this->pedir('POST', "/tarifas/{$id}/cierre", ['vigencia_hasta' => $dia]);
        $cerrar(null)->assertUnprocessable()->assertJsonPath('error.campo', 'vigencia_hasta');
        $cerrar('2027-03-09')->assertUnprocessable();
        $cerrar('2027-03-31')->assertOk();
        $cerrar('2027-04-15')->assertUnprocessable()->assertJsonPath('error.codigo', 'YA_TERMINA_ANTES');
        $cerrar('2027-03-10')->assertOk();
        $this->travelTo(now()->parse('2027-03-11 08:00:00', 'America/Lima'));
        $this->como($this->admin);
        $cerrar('2027-03-11')->assertConflict()->assertJsonPath('error.codigo', 'YA_CERRADO');
        $this->pedir('POST', "/tarifas/{$id}/anulacion")->assertConflict();
    }

    #[Test]
    public function anular_la_que_no_empezo_devuelve_la_vigencia_a_la_anterior(): void
    {
        $vieja = $this->como($this->admin)->tarifa(['vigencia_hasta' => '2027-12-31']);
        $nueva = $this->tarifa(['precio_centimos' => 500000, 'vigencia_desde' => '2027-04-01']);
        $this->pedir('POST', "/tarifas/{$nueva}/anulacion")->assertOk();
        $this->assertSame(['VIGENTE', '2027-03-10', '2027-12-31'], $this->vigencia($vieja));
        $this->pedir('GET', "/tarifas/{$vieja}")->assertJsonPath('data.historial.0.estado', 'ANULADA')->assertJsonPath('data.historial.0.cambio', null);
        $this->pedir('POST', "/tarifas/{$nueva}/anulacion")->assertConflict()->assertJsonPath('error.codigo', 'YA_ANULADO');
        // Si después se cerró antes por decisión propia, esa fecha se respeta.
        $otra = $this->tarifa(['precio_centimos' => 510000, 'vigencia_desde' => '2027-04-01']);
        $this->pedir('POST', "/tarifas/{$vieja}/cierre", ['vigencia_hasta' => '2027-03-20'])->assertOk();
        $this->pedir('POST', "/tarifas/{$otra}/anulacion")->assertOk();
        $this->assertSame('2027-03-20', $this->vigencia($vieja)[2]);
    }

    #[Test]
    public function la_que_ya_rigio_un_dia_no_se_anula_y_las_programadas_se_anulan_en_orden(): void
    {
        $primera = $this->como($this->admin)->tarifa();
        $segunda = $this->tarifa(['precio_centimos' => 500000, 'vigencia_desde' => '2027-04-01']);
        $this->pedir('POST', "/tarifas/{$primera}/anulacion")->assertConflict()->assertJsonPath('error.codigo', 'HAY_POSTERIOR');
        $this->pedir('GET', "/tarifas/{$segunda}")->assertJsonPath('data.se_puede_anular', true);
        $this->travelTo(now()->parse('2027-03-11 08:00:00', 'America/Lima'));
        $this->como($this->admin)->pedir('POST', "/tarifas/{$primera}/anulacion")->assertConflict()->assertJsonPath('error.codigo', 'YA_USADO');
        $this->pedir('GET', "/tarifas/{$primera}")->assertJsonPath('data.se_puede_anular', false);
    }

    #[Test]
    public function la_base_impide_dos_a_la_vez_y_cambiar_un_precio(): void
    {
        $id = $this->como($this->admin)->tarifa();
        $this->contexto()->durante($this->tenant, function () use ($id): void {
            $fila = (array) DB::table('tarifa')->find($id);
            foreach ([
                fn () => DB::table('tarifa')->insert(['id' => (string) str()->uuid(), 'precio_centimos' => 1, 'vigencia_desde' => '2028-01-01'] + $fila),
                fn () => DB::table('tarifa')->where('id', $id)->update(['precio_centimos' => 1]),
                fn () => DB::table('tarifa')->where('id', $id)->update(['vigencia_desde' => '2020-01-01']),
                fn () => DB::table('tarifa')->delete(),
                fn () => DB::table('tipo_carga')->insert(['codigo' => 'ORO', 'nombre' => 'Oro', 'orden' => 9]),
            ] as $i => $intento) {
                try {
                    DB::transaction($intento);
                    $this->fail("El intento {$i} no debió pasar.");
                } catch (QueryException $e) {
                    $this->assertContains($e->getCode(), ['23P01', '42501'], $e->getMessage());
                }
            }
        });
        $this->expectException(QueryException::class);
        DB::connection('pgsql_plataforma')->table('tarifa')->count();
    }

    #[Test]
    public function la_lista_filtra_busca_y_ordena(): void
    {
        $this->como($this->admin);
        $puno = $this->ruta('Lima a Puno', 1300);
        $this->ruta('Lima a Tacna');
        $minera = $this->cliente();
        $this->tarifa(['vigencia_hasta' => '2027-04-09']); // vence en 30 días
        $this->tarifa(['ruta_id' => $puno, 'unidad' => 'C2', 'modelo' => 'KILOMETRO', 'precio_centimos' => 450]);
        $this->tarifa(['cliente_id' => $minera, 'precio_centimos' => 460000, 'vigencia_hasta' => '2027-04-10']); // 31 días
        $this->tarifa(['ruta_id' => $puno, 'unidad' => 'C2', 'modelo' => 'KILOMETRO', 'precio_centimos' => 500, 'vigencia_desde' => '2027-03-25']);
        $precios = fn (string $q) => $this->pedir('GET', "/tarifas?{$q}")->assertOk()->collect('data')->pluck('precio.centimos')->all();

        $this->assertEqualsCanonicalizing([480000, 460000, 450, 500], $precios(''));
        $this->assertEqualsCanonicalizing([480000, 460000, 450], $precios('estado=VIGENTE'));
        $this->assertSame([500], $precios('estado=PROGRAMADA'));
        $this->assertSame([460000], $precios('para=CONVENIO'));
        $this->assertSame([460000], $precios("para={$minera}"));
        $this->assertEqualsCanonicalizing([480000, 450, 500], $precios('para=GENERAL'));
        $this->assertSame([450, 500], $precios("ruta={$puno}&orden=precio"));
        $this->assertSame([480000, 460000], $precios('unidad=T3S3&orden=precio&direccion=desc'));
        $this->assertSame([460000], $precios('buscar=MINERA'));
        $this->assertSame([500], $precios('buscar=puno&fecha=2027-03-25'));
        $this->assertSame([], $precios('fecha=2027-03-09'));
        foreach (['ruta', 'modelo', 'unidad', 'desde', 'cliente', 'estado'] as $orden) {
            $this->assertCount(4, $precios("orden={$orden}"), $orden);
        }
        $this->pedir('GET', '/tarifas?para=x')->assertUnprocessable();
        $this->pedir('GET', '/tarifas?orden=tenant_id')->assertUnprocessable();
        // Vence una: la de Puno tiene otra que sigue y el convenio vence en 31 días.
        $this->pedir('GET', '/tarifas/resumen')->assertJsonPath('data', ['generales' => 2, 'convenios' => 1, 'vencen' => 1, 'programadas' => 1, 'rutas' => 3, 'rutas_sin_tarifa' => 1]);
        $this->assertSame([30, null, null, null], $this->pedir('GET', '/tarifas')->collect('data')->pluck('vence_en')->sortDesc()->values()->all());
    }

    #[Test]
    public function el_excel_trae_lo_filtrado_y_queda_en_la_auditoria(): void
    {
        $this->como($this->admin)->tarifa(['cliente_id' => $this->cliente(), 'precio_centimos' => 480050]);
        $this->tarifa(['unidad' => 'C2']);
        $r = $this->pedir('GET', '/tarifas/exportacion?para=CONVENIO')->assertOk();
        $lector = new Reader;
        $lector->open($r->baseResponse->getFile()->getPathname());
        $celdas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $celdas[] = $fila->toArray();
            }
        }
        $lector->close();
        $texto = json_encode($celdas, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Minera Sur SAC', $texto);
        $this->assertStringContainsString('4800.5', $texto);
        $this->assertStringContainsString('Cualquier carga', $texto);
        $this->assertStringNotContainsString('"C2"', $texto);
        $this->assertContains('EXPORTO', $this->auditoria());
    }

    #[Test]
    public function la_auditoria_cuenta_el_cambio_en_palabras(): void
    {
        $this->como($this->admin)->tarifa();
        $nueva = $this->tarifa(['precio_centimos' => 500050, 'vigencia_desde' => '2027-04-01']);
        $this->pedir('POST', "/tarifas/{$nueva}/anulacion")->assertOk();
        // Con el reloj detenido todas tienen la misma hora: importa cuáles son, no su orden.
        $this->assertEqualsCanonicalizing(['CREO_TARIFA', 'CERRO_TARIFA', 'CREO_TARIFA', 'ANULO_TARIFA', 'REABRIO_TARIFA'], array_values(array_filter($this->auditoria(), fn ($a) => str_ends_with($a, '_TARIFA'))));
        $filas = $this->pedir('GET', '/auditoria?grupo=TARIFAS')->assertOk()->collect('data');
        $this->assertCount(5, $filas);
        $cierre = $filas->firstWhere('accion', 'Cerró la vigencia');
        $this->assertSame(['Tarifa de Lima a Arequipa, T3S3', 'Hasta: sin fecha final', 'Hasta: 31/03/2027', true], [$cierre['sobre'], $cierre['antes'], $cierre['despues'], $cierre['critica']]);
        $alta = $filas->first(fn ($f) => $f['accion'] === 'Registró un precio' && str_contains($f['despues'], '5,000.50'));
        $this->assertStringContainsString('Para: todos los clientes. Carga: cualquier carga. Se cobra: por viaje completo. Precio sin IGV: S/ 5,000.50. Desde: 01/04/2027', $alta['despues']);
        $this->assertDoesNotMatchRegularExpression('/Otro dato|_/', implode(' ', $filas->flatMap(fn ($f) => [$f['antes'], $f['despues'], $f['sobre']])->all()));
    }

    #[Test]
    public function el_aviso_llega_a_los_demas_administradores_sin_decir_precios(): void
    {
        $otro = $this->persona('ADMINISTRADOR', 'Otra Persona');
        $this->persona('OPERACIONES', 'Operaciones');
        $this->como($this->admin)->tarifa();
        $this->tarifa(['precio_centimos' => 510000, 'vigencia_desde' => '2027-04-01']);
        $this->tarifa(['unidad' => 'C2']);
        Mail::fake();
        (new AvisarCambioDeTarifas($this->tenant, $this->admin->id, now()->subHour()->toIso8601String()))->handle($this->contexto());
        Mail::assertSentCount(1);
        Mail::assertSent(CambioDeTarifas::class, fn (CambioDeTarifas $c) => $c->hasTo($otro->email) && $c->cuantos === ['tarifa' => 2] && str_contains($c->render(), 'cambió 2 tarifas') && ! str_contains($c->render(), '5,100'));
    }
}
