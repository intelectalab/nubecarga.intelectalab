<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class DocumentosTest extends CasoConBase
{
    use ConEmpresas { setUp as prepararEmpresas; }

    protected function setUp(): void
    {
        $this->prepararEmpresas();
        Storage::fake();
        $this->travelTo('2026-12-29 15:00:00'); // 10:00 en Lima
    }

    private function unidad(string $placa = 'V2J-841', string $tipo = 'TRACTO'): string
    {
        $datos = ['tipo' => $tipo, 'placa' => $placa, 'propio' => true] + ($tipo === 'CARRETA' ? ['configuracion' => 'S3', 'carroceria' => 'TOLVA', 'carga_util_kg' => 30000] : ['configuracion' => 'T3']);

        return $this->pedir('POST', '/unidades', $datos)->assertCreated()->json('data.id');
    }

    private function pdf(string $nombre = 'soat.pdf', string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\n{$extra}\n%%EOF");
    }

    private function subir(string $unidad, array $cambios = [], array $cabeceras = ['X-NubeCarga' => 'archivo']): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->post("/api/v1/unidades/{$unidad}/documentos", $cambios + [
            'tipo' => 'SOAT', 'numero' => '1884120-4', 'fecha_emision' => '2026-01-10', 'fecha_vencimiento' => '2027-01-10', 'archivo' => $this->pdf(),
        ], $cabeceras + ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);
    }

    private function archivos(): array
    {
        return Storage::disk()->allFiles();
    }

    #[Test]
    public function taller_mira_pero_no_sube_y_contabilidad_no_entra(): void
    {
        $u = $this->como($this->admin)->unidad();
        $d = $this->subir($u)->assertCreated()->json('data.id');
        $leer = ["/unidades/{$u}/documentos", "/documentos/{$d}/enlace", '/vencimientos', '/vencimientos/resumen', '/vencimientos/exportacion'];
        $this->como($this->persona('TALLER', 'Raúl'));
        foreach ($leer as $r) {
            $this->pedir('GET', $r)->assertOk();
        }
        $this->subir($u)->assertForbidden();
        $this->pedir('PUT', "/documentos/{$d}", [])->assertForbidden();
        $this->pedir('DELETE', "/documentos/{$d}")->assertForbidden();
        $this->como($this->persona('CONTABILIDAD', 'Carla'));
        foreach ($leer as $r) {
            $this->pedir('GET', $r)->assertForbidden();
        }
        $this->assertCount(1, $this->archivos());
    }

    #[Test]
    public function documentos_de_otra_empresa_no_existen(): void
    {
        [$ajena, $otro] = $this->empresa();
        $u = $this->como($otro)->unidad();
        $d = $this->subir($u)->assertCreated()->json('data.id');
        $this->como($this->admin);
        $this->pedir('GET', "/unidades/{$u}/documentos")->assertNotFound();
        $this->subir($u)->assertNotFound();
        $this->pedir('GET', "/documentos/{$d}/enlace")->assertNotFound();
        $this->pedir('PUT', "/documentos/{$d}", ['numero' => 'x', 'fecha_emision' => '2026-01-01', 'fecha_vencimiento' => '2027-01-01'])->assertNotFound();
        $this->pedir('DELETE', "/documentos/{$d}")->assertNotFound();
        $this->pedir('GET', '/vencimientos')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/vencimientos/resumen')->assertJsonPath('data.en_30_dias', 0);
        $this->assertCount(1, $this->archivos());
        $this->assertStringStartsWith("{$ajena}/documentos/", $this->archivos()[0]);

        // La segunda barrera: la base no deja ver ni colgar un documento de la unidad de otra empresa.
        $this->assertSame(0, $this->contexto()->durante($this->tenant, fn () => DB::table('documento_adjunto')->count()));
        $this->expectException(QueryException::class);
        $this->contexto()->durante($this->tenant, fn () => DocumentoAdjunto::create(['entidad' => 'vehiculo', 'entidad_id' => $u, 'tipo' => 'SOAT', 'numero' => '1', 'nombre_archivo' => 'x.pdf',
            'ruta_s3' => 'x', 'tipo_mime' => 'application/pdf', 'tamano_bytes' => 1, 'huella_sha256' => str_repeat('a', 64), 'subido_por' => $this->admin->id]));
    }

    #[Test]
    public function otra_pagina_no_puede_subir_archivos_con_la_sesion_abierta(): void
    {
        $u = $this->como($this->admin)->unidad();
        $this->subir($u, [], [])->assertForbidden();
        $this->subir($u, [], ['X-NubeCarga' => 'archivo', 'Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
        $this->assertSame([], $this->archivos());
        $this->subir($u, [], ['X-NubeCarga' => 'archivo', 'Sec-Fetch-Site' => 'same-origin'])->assertCreated();
    }

    #[Test]
    public function solo_entran_pdf_e_imagenes_de_verdad(): void
    {
        $u = $this->como($this->admin)->unidad();
        $falla = function (mixed $archivo, string $mensaje) use ($u): void {
            $r = $this->subir($u, ['archivo' => $archivo])->assertUnprocessable()->assertJsonPath('error.campo', 'archivo');
            $this->assertStringContainsString($mensaje, $r->json('error.mensaje'));
        };
        $falla(UploadedFile::fake()->createWithContent('soat.pdf', '<?php echo 1;'), 'Solo se aceptan');
        $falla(UploadedFile::fake()->createWithContent('foto.png', '<html><script>alert(1)</script></html>'), 'Solo se aceptan');
        $falla(UploadedFile::fake()->createWithContent('dibujo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'Solo se aceptan');
        $falla(UploadedFile::fake()->createWithContent('rota.png', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR"), 'dañada');
        $falla($this->pdf('grande.pdf', str_repeat('x', 10 * 1024 * 1024)), 'pesa 10.0 MB y el máximo es 10 MB');
        $falla(null, 'Falta el archivo');
        $falla('texto', 'Elija el archivo');
        $this->assertSame([], $this->archivos());

        // El nombre que trae el archivo no decide dónde ni cómo se guarda.
        $this->subir($u, ['archivo' => UploadedFile::fake()->image('..\\..\\malo.php', 20, 20)])->assertCreated();
        $this->assertMatchesRegularExpression('#^[0-9a-f-]{36}/documentos/[0-9A-Z]{26}\.(png|jpg)$#', $this->archivos()[0]);
        $d = $this->pedir('GET', "/unidades/{$u}/documentos")->json('data.documentos.0.en_uso');
        $this->assertStringNotContainsString('\\', $d['archivo']);
        $this->assertArrayNotHasKey('ruta_s3', $d);
        $url = $this->pedir('GET', "/documentos/{$d['id']}/enlace")->assertOk()->json('data.url');
        $this->assertStringContainsString('expiration='.now()->addMinutes(2)->timestamp, $url);
    }

    #[Test]
    #[TestWith([['tipo' => 'BREVETE'], 'tipo'])]
    #[TestWith([['tipo' => ['SOAT']], 'tipo'])]
    #[TestWith([['numero' => '  '], 'numero'])]
    #[TestWith([['fecha_emision' => '2026-12-30'], 'fecha_emision'])]
    #[TestWith([['fecha_emision' => '10/01/2026'], 'fecha_emision'])]
    #[TestWith([['fecha_emision' => '0202-01-01'], 'fecha_emision'])]
    #[TestWith([['fecha_vencimiento' => null], 'fecha_vencimiento'])]
    #[TestWith([['fecha_vencimiento' => '2026-01-10'], 'fecha_vencimiento'])]
    #[TestWith([['fecha_vencimiento' => '2027-02-30'], 'fecha_vencimiento'])]
    #[TestWith([['tipo' => 'TARJETA_PROPIEDAD'], 'fecha_vencimiento'])]
    public function rechaza_datos_malos_sin_guardar_el_archivo(array $malo, string $campo): void
    {
        $u = $this->como($this->admin)->unidad();
        $r = $this->subir($u, $malo)->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertDoesNotMatchRegularExpression('/_|Y-m-d/', $r->json('error.mensaje'));
        $this->assertSame([], $this->archivos());
    }

    #[Test]
    public function renovar_archiva_el_anterior_y_conserva_su_archivo(): void
    {
        $u = $this->como($this->admin)->unidad();
        $viejo = $this->subir($u)->assertCreated()->json('data.id');
        $this->subir($u, ['fecha_vencimiento' => '2026-12-31'])->assertUnprocessable()->assertJsonPath('error.codigo', 'VENCE_ANTES')->assertJsonPath('error.campo', 'fecha_vencimiento');
        $this->assertCount(1, $this->archivos(), 'El archivo que no se registró se descarta.');
        $this->travel(1)->seconds();
        $nuevo = $this->subir($u, ['numero' => '99-1', 'fecha_emision' => '2026-12-29', 'fecha_vencimiento' => '2028-01-10'])->assertCreated()->json('data.id');

        $r = $this->pedir('GET', "/unidades/{$u}/documentos")->assertJsonPath('data.documentos.0.en_uso.id', $nuevo)->assertJsonCount(5, 'data.documentos')->assertJsonPath('data.documentos.1.en_uso', null);
        $r->assertJsonCount(1, 'data.historial')->assertJsonPath('data.historial.0.id', $viejo)->assertJsonPath('data.historial.0.motivo', 'RENOVADO');
        $this->assertCount(2, $this->archivos());
        $this->pedir('GET', "/documentos/{$viejo}/enlace")->assertOk();
        $this->pedir('PUT', "/documentos/{$viejo}", ['numero' => 'x', 'fecha_emision' => '2026-01-01', 'fecha_vencimiento' => '2027-01-01'])->assertConflict();
        $this->pedir('DELETE', "/documentos/{$viejo}")->assertConflict();
        $this->pedir('GET', '/vencimientos')->assertJsonPath('meta.total', 1);

        $this->pedir('DELETE', "/documentos/{$nuevo}")->assertOk();
        $this->pedir('GET', "/unidades/{$u}/documentos")->assertJsonPath('data.documentos.0.en_uso', null)->assertJsonCount(2, 'data.historial');
        $this->assertCount(2, $this->archivos());
    }

    #[Test]
    public function la_carreta_pide_lo_suyo_y_la_tarjeta_no_vence(): void
    {
        $u = $this->como($this->admin)->unidad('R1A-882', 'CARRETA');
        $this->subir($u)->assertUnprocessable()->assertJsonPath('error.campo', 'tipo');
        $this->subir($u, ['tipo' => 'TARJETA_PROPIEDAD', 'fecha_emision' => null, 'fecha_vencimiento' => null])->assertCreated();
        $this->pedir('GET', "/unidades/{$u}/documentos")->assertJsonCount(3, 'data.documentos')->assertJsonPath('data.documentos.2.en_uso.estado', 'VIGENTE')->assertJsonPath('data.documentos.2.en_uso.dias', null);
        $this->pedir('GET', '/vencimientos')->assertJsonPath('meta.total', 0);
        $this->subir($u, ['tipo' => 'CITV'])->assertCreated();
        $this->pedir('GET', '/vencimientos')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.clase', 'Carreta')->assertJsonPath('data.0.titular_id', $u);
    }

    #[Test]
    public function la_matriz_cuenta_con_el_dia_de_lima_filtra_y_exporta(): void
    {
        $this->como($this->admin);
        $ids = [];
        foreach (['A1A-001' => '2026-12-28', 'A1A-002' => '2026-12-29', 'A1A-003' => '2027-01-05', 'A1A-004' => '2027-01-06', 'A1A-005' => '2027-01-28', 'A1A-006' => '2027-01-29', 'A1A-007' => '2027-06-01'] as $placa => $vence) {
            $this->subir($ids[$placa] = $this->unidad($placa), ['fecha_vencimiento' => $vence, 'numero' => "N-{$placa}"])->assertCreated();
        }
        $de = fn (string $q) => array_column($this->pedir('GET', "/vencimientos?{$q}")->assertOk()->json('data'), 'dias', 'titular');
        $this->assertSame(['A1A-001' => -1, 'A1A-002' => 0, 'A1A-003' => 7, 'A1A-004' => 8, 'A1A-005' => 30, 'A1A-006' => 31, 'A1A-007' => 154], $de(''));
        $this->assertSame(['A1A-001'], array_keys($de('estado=VENCIDO')));
        $this->assertSame(['A1A-002', 'A1A-003'], array_keys($de('estado=CRITICO')));
        $this->assertSame(['A1A-004', 'A1A-005'], array_keys($de('estado=PROXIMO')));
        $this->assertSame(['A1A-006', 'A1A-007'], array_keys($de('estado=VIGENTE')));
        $this->assertCount(4, $de('plazo=30'));
        $this->assertSame(['A1A-007', 'A1A-006'], array_slice(array_keys($de('orden=vence&direccion=desc')), 0, 2));
        $this->assertSame(['A1A-003'], array_keys($de('buscar=a1a-003')));
        $this->assertCount(7, $de('buscar=soat&origen=VEHICULO&tipo=SOAT'));
        $this->assertCount(0, $de('origen=CARRETA'));
        foreach (['plazo=15', 'estado=X', 'tipo=X', 'origen=X', 'orden=tenant_id'] as $malo) {
            $this->pedir('GET', "/vencimientos?{$malo}")->assertUnprocessable();
        }
        $this->pedir('GET', '/vencimientos/resumen')->assertJsonPath('data.vencidos', 1)->assertJsonPath('data.en_7_dias', 2)->assertJsonPath('data.en_30_dias', 4)->assertJsonCount(6, 'data.tipos');

        // Son las 23:30 del 29 en Lima, aunque en UTC ya sea 30.
        $this->travelTo('2026-12-30 04:30:00');
        $this->como($this->admin);
        $this->assertSame(0, $de('')['A1A-002']);
        $this->assertSame(['A1A-002', 'A1A-003'], array_keys($de('estado=CRITICO')));

        $this->pedir('POST', "/unidades/{$ids['A1A-001']}/desactivacion")->assertOk();
        $this->pedir('GET', '/vencimientos/resumen')->assertJsonPath('data.vencidos', 0);

        $lector = new Reader;
        $lector->open($this->pedir('GET', '/vencimientos/exportacion?estado=CRITICO')->assertOk()->baseResponse->getFile()->getPathname());
        $filas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i') : $v, $fila->toArray());
            }
        }
        $lector->close();
        $this->assertContains(['SOAT', 'A1A-002', 'Tracto', 'N-A1A-002', '2026-01-10 00:00', '2026-12-29 00:00', 0, 'Administración', 'Crítico'], $filas);
        $this->assertStringNotContainsString('A1A-004', json_encode($filas));
    }

    #[Test]
    public function todo_queda_en_la_auditoria_en_palabras(): void
    {
        $u = $this->como($this->admin)->unidad();
        $this->travel(1)->seconds();
        $d = $this->subir($u, ['archivo' => $this->pdf('mi soat.pdf')])->assertCreated()->json('data.id');
        $this->travel(1)->seconds();
        $datos = ['numero' => '1884120-4', 'fecha_emision' => '2026-01-10', 'fecha_vencimiento' => '2027-01-10'];
        $this->pedir('PUT', "/documentos/{$d}", $datos)->assertOk(); // Sin cambios no se registra nada.
        $this->pedir('PUT', "/documentos/{$d}", ['fecha_vencimiento' => '2027-01-15'] + $datos)->assertOk();
        $this->travel(1)->seconds();
        $n = $this->subir($u, ['fecha_vencimiento' => '2028-01-10'])->assertCreated()->json('data.id');
        $this->travel(1)->seconds();
        $this->pedir('DELETE', "/documentos/{$n}")->assertOk();
        $filas = $this->pedir('GET', '/auditoria?grupo=DOCUMENTOS&buscar=v2j-841&orden=fecha&direccion=asc')->assertOk()->json('data');
        $this->assertSame(['Subió', 'Modificó', 'Renovó', 'Quitó'], array_column($filas, 'accion'));
        $this->assertSame(['SOAT de V2J-841'], array_values(array_unique(array_column($filas, 'sobre'))));
        $this->assertSame(['Vence: 10/01/2027', 'Vence: 15/01/2027'], [$filas[1]['antes'], $filas[1]['despues']]);
        $this->assertStringContainsString('Archivo: mi soat.pdf', $filas[0]['despues']);
        $this->assertStringNotContainsString('/documentos/', json_encode($filas, JSON_UNESCAPED_SLASHES));
    }

    #[Test]
    public function si_el_almacen_falla_no_se_registra_nada(): void
    {
        $u = $this->como($this->admin)->unidad();
        Storage::shouldReceive('disk')->andReturnSelf();
        Storage::shouldReceive('put')->andReturn(false);
        $this->subir($u)->assertStatus(503)->assertJsonPath('error.codigo', 'ARCHIVO_NO_GUARDADO');
        $this->assertSame(0, $this->contexto()->durante($this->tenant, fn () => DocumentoAdjunto::count()));
        $this->pedir('GET', '/documentos/'.Str::uuid().'/enlace')->assertNotFound();
    }
}
