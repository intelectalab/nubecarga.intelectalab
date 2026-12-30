<?php

namespace Tests\Feature\Modulos;

use App\Modulos\Documentos\Infraestructura\DocumentoAdjunto;
use App\Modulos\Maestros\Infraestructura\Modelos\Conductor;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\CasoConBase;
use Tests\ConEmpresas;

class ConductoresTest extends CasoConBase
{
    use ConEmpresas { setUp as prepararEmpresas; }

    protected function setUp(): void
    {
        $this->prepararEmpresas();
        Storage::fake();
        $this->travelTo('2026-12-29 15:00:00');
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['nombres' => 'Luis', 'apellidos' => 'Paredes Soto', 'tipo_documento' => 'DNI', 'numero_documento' => '08441255', 'telefono' => '987 654 321'];
    }

    private function conductor(array $cambios = []): string
    {
        return $this->pedir('POST', '/conductores', $this->datos($cambios))->assertCreated()->json('data.id');
    }

    private function subir(string $id, string $tipo, ?string $vence, array $cambios = [], string $ruta = 'conductores'): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->post("/api/v1/{$ruta}/{$id}/documentos", $cambios + [
            'tipo' => $tipo, 'numero' => 'q-08441255', 'fecha_emision' => '2024-01-10', 'fecha_vencimiento' => $vence,
            'archivo' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF"),
        ] + ($tipo === 'LICENCIA' ? ['categoria' => 'A-IIIc'] : []), ['X-NubeCarga' => 'archivo', 'Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);
    }

    #[Test]
    public function solo_entran_administrador_y_operaciones(): void
    {
        $id = $this->como($this->admin)->conductor();
        $d = $this->subir($id, 'LICENCIA', '2028-01-10')->assertCreated()->json('data.id');
        $rutas = [['GET', '/conductores'], ['GET', '/conductores/resumen'], ['GET', '/conductores/exportacion'], ['GET', '/conductores/activos'], ['POST', '/conductores/sctr'], ['POST', '/conductores'], ['GET', "/conductores/{$id}"], ['PUT', "/conductores/{$id}"],
            ['POST', "/conductores/{$id}/desactivacion"], ['DELETE', "/conductores/{$id}/desactivacion"], ['GET', "/conductores/{$id}/documentos"], ['POST', "/conductores/{$id}/documentos"],
            ['GET', "/documentos/{$d}/enlace"], ['PUT', "/documentos/{$d}"], ['DELETE', "/documentos/{$d}"]];
        foreach (['TALLER', 'CONTABILIDAD'] as $rol) {
            $this->como($this->persona($rol, $rol));
            foreach ($rutas as [$m, $r]) {
                $this->pedir($m, $r)->assertForbidden();
            }
        }
        // Taller ve la matriz, pero sin nada de los conductores.
        $this->como($this->persona('TALLER', 'Raúl'));
        $this->pedir('GET', '/vencimientos')->assertOk()->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/vencimientos?origen=CONDUCTOR')->assertOk()->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/vencimientos/resumen')->assertJsonPath('data.origenes', ['VEHICULO', 'CARRETA'])->assertJsonCount(4, 'data.tipos');
        $this->como($this->persona('OPERACIONES', 'Carlos'));
        $this->pedir('GET', '/conductores')->assertOk()->assertJsonPath('meta.total', 1);
        $this->pedir('GET', '/vencimientos')->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function conductores_de_otra_empresa_no_existen(): void
    {
        [$ajena, $otro] = $this->empresa();
        $id = $this->como($otro)->conductor(['nombres' => 'Ajeno']);
        $d = $this->subir($id, 'LICENCIA', '2027-01-10')->assertCreated()->json('data.id');
        $this->como($this->admin);
        $this->pedir('GET', '/conductores')->assertJsonPath('meta.total', 0);
        $this->pedir('GET', '/conductores/resumen')->assertJsonPath('data.activos', 0)->assertJsonPath('data.licencias_por_vencer', 0);
        $this->pedir('GET', '/vencimientos')->assertJsonPath('meta.total', 0);
        foreach ([['GET', ''], ['PUT', ''], ['POST', '/desactivacion'], ['DELETE', '/desactivacion'], ['GET', '/documentos']] as [$m, $resto]) {
            $this->pedir($m, "/conductores/{$id}{$resto}", $this->datos())->assertNotFound();
        }
        $this->subir($id, 'SCTR', '2027-01-10')->assertNotFound();
        $this->pedir('GET', "/documentos/{$d}/enlace")->assertNotFound();
        // El mismo DNI puede trabajar en dos empresas, y la respuesta no delata a la otra.
        $this->conductor();
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => DB::table('conductor')->count()));
        $this->expectException(QueryException::class);
        $this->contexto()->durante($this->tenant, fn () => DocumentoAdjunto::create(['entidad' => 'conductor', 'entidad_id' => $id, 'tipo' => 'SCTR', 'numero' => '1', 'nombre_archivo' => 'x.pdf',
            'ruta_s3' => 'x', 'tipo_mime' => 'application/pdf', 'tamano_bytes' => 1, 'huella_sha256' => str_repeat('a', 64), 'subido_por' => $this->admin->id]));
    }

    #[Test]
    #[TestWith([['nombres' => ' '], 'nombres'])]
    #[TestWith([['apellidos' => null], 'apellidos'])]
    #[TestWith([['numero_documento' => '1234567'], 'numero_documento'])]
    #[TestWith([['numero_documento' => '0844125A'], 'numero_documento'])]
    #[TestWith([['tipo_documento' => 'CE', 'numero_documento' => '12-34'], 'numero_documento'])]
    #[TestWith([['tipo_documento' => 'RUC'], 'tipo_documento'])]
    #[TestWith([['telefono' => 'casa'], 'telefono'])]
    public function rechaza_datos_malos(array $malo, string $campo): void
    {
        $r = $this->como($this->admin)->pedir('POST', '/conductores', $this->datos($malo))->assertUnprocessable()->assertJsonPath('error.campo', $campo);
        $this->assertStringNotContainsString('_', $r->json('error.mensaje'));
    }

    #[Test]
    public function el_documento_no_se_repite_ni_estando_inactivo(): void
    {
        $id = $this->como($this->admin)->conductor();
        $this->pedir('POST', '/conductores', $this->datos(['nombres' => 'Otro']))->assertUnprocessable()->assertJsonPath('error.codigo', 'CONDUCTOR_REPETIDO')->assertJsonPath('error.campo', 'numero_documento');
        $this->pedir('POST', "/conductores/{$id}/desactivacion")->assertOk();
        $this->assertStringContainsString('Luis Paredes Soto. Está inactivo', $this->pedir('POST', '/conductores', $this->datos())->assertUnprocessable()->json('error.mensaje'));
        $ce = $this->conductor(['tipo_documento' => 'CE', 'numero_documento' => ' 00 1234 56a ']);
        $this->pedir('GET', "/conductores/{$ce}")->assertJsonPath('data.numero_documento', '00123456A');
        $this->pedir('PUT', "/conductores/{$ce}", $this->datos())->assertUnprocessable()->assertJsonPath('error.codigo', 'CONDUCTOR_REPETIDO');
    }

    #[Test]
    public function la_licencia_lleva_categoria_y_lo_demas_no(): void
    {
        $id = $this->como($this->admin)->conductor();
        $this->subir($id, 'LICENCIA', '2028-01-10', ['categoria' => null])->assertUnprocessable()->assertJsonPath('error.campo', 'categoria');
        $this->subir($id, 'LICENCIA', '2028-01-10', ['categoria' => 'B-IIc'])->assertUnprocessable()->assertJsonPath('error.campo', 'categoria');
        $this->subir($id, 'SCTR', '2027-01-10', ['categoria' => 'A-IIb'])->assertUnprocessable()->assertJsonPath('error.campo', 'categoria');
        $this->subir($id, 'SOAT', '2027-01-10')->assertUnprocessable()->assertJsonPath('error.campo', 'tipo');
        $u = $this->pedir('POST', '/unidades', ['tipo' => 'TRACTO', 'placa' => 'V2J-841', 'propio' => true, 'configuracion' => 'T3'])->assertCreated()->json('data.id');
        $this->subir($u, 'LICENCIA', '2027-01-10', ruta: 'unidades')->assertUnprocessable()->assertJsonPath('error.campo', 'tipo');
        $this->subir($id, 'SOAT', '2027-01-10', ruta: 'unidades')->assertNotFound();
        $this->assertSame([], Storage::disk()->allFiles());

        $d = $this->subir($id, 'LICENCIA', '2028-01-10')->assertCreated()->json('data.id');
        $this->pedir('GET', "/conductores/{$id}/documentos")->assertJsonCount(2, 'data.documentos')->assertJsonPath('data.documentos.0.en_uso.numero', 'Q-08441255')->assertJsonPath('data.documentos.0.en_uso.categoria', 'A-IIIc');
        $this->pedir('PUT', "/documentos/{$d}", ['numero' => 'Q-1', 'fecha_emision' => '2024-01-10', 'fecha_vencimiento' => '2028-01-10'])->assertUnprocessable()->assertJsonPath('error.campo', 'categoria');
        $this->pedir('PUT', "/documentos/{$d}", ['numero' => 'Q-1', 'categoria' => 'A-IIIb', 'fecha_emision' => '2024-01-10', 'fecha_vencimiento' => '2028-01-10'])->assertOk();
        $this->pedir('GET', "/conductores/{$id}")->assertJsonPath('data.licencia.categoria', 'A-IIIb')->assertJsonPath('data.problemas', ['Falta el SCTR']);
    }

    #[Test]
    public function la_habilitacion_sale_de_la_licencia_y_el_sctr_en_uso(): void
    {
        $this->como($this->admin);
        $casos = ['Al Dia' => ['2027-01-28', '2026-12-29'], 'Lic Vencida' => ['2026-12-28', '2027-05-01'], 'Sctr Vencido' => ['2028-01-01', '2026-12-28'], 'Sin Nada' => [null, null], 'De Baja' => ['2028-01-01', '2028-01-01']];
        $ids = [];
        foreach (array_keys($casos) as $i => $nombre) {
            [$n, $a] = explode(' ', $nombre);
            $ids[$nombre] = $id = $this->conductor(['nombres' => $n, 'apellidos' => $a, 'numero_documento' => "4000000{$i}"]);
            foreach (['LICENCIA', 'SCTR'] as $k => $tipo) {
                if ($casos[$nombre][$k] !== null) {
                    $this->subir($id, $tipo, $casos[$nombre][$k])->assertCreated();
                }
            }
        }
        $this->pedir('POST', "/conductores/{$ids['De Baja']}/desactivacion")->assertOk();
        $de = function (string $q): array {
            $n = array_column($this->pedir('GET', "/conductores?{$q}")->assertOk()->json('data'), 'nombre');
            sort($n);

            return $n;
        };
        $this->assertSame(['Al Dia'], $de('estado=HABILITADO'));
        $this->assertSame(['Lic Vencida', 'Sctr Vencido', 'Sin Nada'], $de('estado=NO_HABILITADO'));
        $this->assertSame(['De Baja'], $de('estado=INACTIVO'));
        $this->assertSame(['Sin Nada'], $de('buscar=nada sin'));
        $this->assertCount(4, $de('categoria=A-IIIc'));
        foreach ($this->pedir('GET', '/conductores')->json('data') as $c) {
            if ($c['estado'] === 'ACTIVO') {
                $this->assertSame(in_array($c['nombre'], $de('estado=HABILITADO'), true), $c['problemas'] === [], 'El filtro y la etiqueta dicen lo mismo.');
            }
        }
        $this->pedir('GET', '/conductores/resumen')->assertJson(['data' => ['activos' => 4, 'inactivos' => 1, 'habilitados' => 1, 'con_sctr' => 2, 'licencias_por_vencer' => 1]]);
        foreach (['estado=X', 'categoria=X', 'orden=tenant_id'] as $malo) {
            $this->pedir('GET', "/conductores?{$malo}")->assertUnprocessable();
        }

        // La matriz los suma y deja fuera al inactivo.
        $m = $this->pedir('GET', '/vencimientos?origen=CONDUCTOR&tipo=LICENCIA')->assertJsonPath('meta.total', 3)->json('data');
        $this->assertSame(['Licencia de conducir A-IIIc', 'Lic Vencida', 'Conductor', 'RR. HH.', true], [$m[0]['nombre'], $m[0]['titular'], $m[0]['clase'], $m[0]['responsable'], $m[0]['es_conductor']]);
        $this->pedir('GET', '/vencimientos?buscar=licencia de conducir a-iii')->assertJsonPath('meta.total', 3);
        $this->pedir('GET', '/vencimientos?buscar=al dia')->assertJsonPath('meta.total', 2);
        foreach (['asc', 'desc'] as $dir) {
            $this->pedir('GET', "/vencimientos?orden=placa&direccion={$dir}")->assertOk();
        }

        // Al retirar el SCTR deja de estar habilitado en el acto.
        $sctr = $this->pedir('GET', "/conductores/{$ids['Al Dia']}/documentos")->json('data.documentos.1.en_uso.id');
        $this->pedir('DELETE', "/documentos/{$sctr}")->assertOk();
        $this->assertSame([], $de('estado=HABILITADO'));

        $lector = new Reader;
        $lector->open($this->pedir('GET', '/conductores/exportacion')->assertOk()->baseResponse->getFile()->getPathname());
        $filas = [];
        foreach ($lector->getSheetIterator() as $hoja) {
            foreach ($hoja->getRowIterator() as $fila) {
                $filas[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $fila->toArray());
            }
        }
        $lector->close();
        $this->assertContains(['Vencida', 'Lic', 'DNI', '40000001', '987 654 321', 'Q-08441255', 'A-IIIc', '2026-12-28', '2027-05-01', 'No habilitado', 'Licencia vencida'], $filas);
    }

    /** @param list<string> $ids */
    private function poliza(array $ids, ?string $vence = '2027-01-28', array $cambios = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->post('/api/v1/conductores/sctr', $cambios + [
            'conductores' => $ids, 'numero' => 'SCTR-2026-12', 'fecha_emision' => '2026-12-28', 'fecha_vencimiento' => $vence,
            'archivo' => UploadedFile::fake()->createWithContent('poliza.pdf', "%PDF-1.4\n%%EOF"),
        ], ['X-NubeCarga' => 'archivo', 'Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);
    }

    /** @return list<string> */
    private function cuatro(): array
    {
        return array_map(fn (int $i) => $this->conductor(['nombres' => "N{$i}", 'apellidos' => "Apellido{$i}", 'numero_documento' => "4000000{$i}"]), range(1, 4));
    }

    #[Test]
    public function una_poliza_cubre_a_los_conductores_marcados(): void
    {
        $this->como($this->admin);
        [$a, $b, $c, $d] = $this->cuatro();
        $this->subir($a, 'SCTR', '2026-12-31')->assertCreated();
        $this->poliza([$a, $b, $c])->assertCreated()->assertJsonPath('data.conductores', 3);
        $this->assertCount(2, Storage::disk()->allFiles(), 'La póliza se guarda una sola vez.');
        $this->pedir('GET', '/conductores/resumen')->assertJsonPath('data.con_sctr', 3);
        $activos = $this->pedir('GET', '/conductores/activos')->assertOk()->assertJsonCount(4, 'data')->json('data');
        $this->assertSame(['id' => $a, 'nombre' => 'Apellido1, N1', 'numero_documento' => '40000001', 'sctr' => ['vence' => '2027-01-28', 'dias' => 30]], $activos[0]);
        $this->assertNull($activos[3]['sctr']);
        $doc = fn (string $id) => $this->pedir('GET', "/conductores/{$id}/documentos")->json('data');
        $this->assertSame([3, 'SCTR-2026-12', 1], [$doc($a)['documentos'][1]['en_uso']['cubre'], $doc($a)['documentos'][1]['en_uso']['numero'], count($doc($a)['historial'])]);
        $this->pedir('GET', '/documentos/'.$doc($b)['documentos'][1]['en_uso']['id'].'/enlace')->assertOk();

        // Corregir la póliza la corrige para todos; retirarla, solo para uno.
        $this->pedir('PUT', '/documentos/'.$doc($a)['documentos'][1]['en_uso']['id'], ['numero' => 'SCTR-77', 'fecha_emision' => '2026-12-28', 'fecha_vencimiento' => '2027-01-15'])->assertOk();
        foreach ([$a, $b, $c] as $id) {
            $this->assertSame(['SCTR-77', '2027-01-15'], [$doc($id)['documentos'][1]['en_uso']['numero'], $doc($id)['documentos'][1]['en_uso']['fecha_vencimiento']]);
        }
        $this->assertSame('q-08441255', $doc($a)['historial'][0]['numero'], 'El historial no cambia.');
        $this->pedir('DELETE', '/documentos/'.$doc($b)['documentos'][1]['en_uso']['id'])->assertOk();
        $this->assertNull($doc($b)['documentos'][1]['en_uso']);
        $this->assertSame(2, $doc($c)['documentos'][1]['en_uso']['cubre']);
        $this->assertNull($doc($d)['documentos'][1]['en_uso']);
        $acciones = array_count_values($this->auditoria());
        $this->assertSame([3, 1, 3, 1], [$acciones['SUBIO_DOCUMENTO'], $acciones['RENOVO_DOCUMENTO'], $acciones['MODIFICO'], $acciones['QUITO']]);
    }

    #[Test]
    public function la_poliza_se_guarda_para_todos_o_para_ninguno(): void
    {
        [, $otro] = $this->empresa();
        $ajeno = $this->como($otro)->conductor();
        $this->como($this->admin);
        [$a, $b, $c] = $this->cuatro();
        $this->subir($b, 'SCTR', '2027-06-01')->assertCreated();
        $this->pedir('POST', "/conductores/{$c}/desactivacion")->assertOk();
        $m = $this->poliza([$a, $b])->assertUnprocessable()->assertJsonPath('error.codigo', 'VENCE_ANTES')->assertJsonPath('error.campo', 'conductores')->json('error.mensaje');
        $this->assertStringContainsString('un conductor marcado ya tiene un SCTR que vence después del 28/01/2027: N2 Apellido2.', $m);
        $this->poliza([$a, $c])->assertUnprocessable()->assertJsonPath('error.codigo', 'CONDUCTORES_CAMBIARON');
        $this->poliza([$a, $ajeno])->assertUnprocessable()->assertJsonPath('error.codigo', 'CONDUCTORES_CAMBIARON');
        $this->poliza([])->assertUnprocessable()->assertJsonPath('error.mensaje', 'Marque al menos un conductor.');
        foreach ([[$a, $a], [$a, strtoupper($a)], ['x']] as $malos) {
            $this->assertStringContainsString('no es válida', $this->poliza($malos)->assertUnprocessable()->json('error.mensaje'));
        }
        $this->poliza([$a], '2026-12-01')->assertUnprocessable()->assertJsonPath('error.campo', 'fecha_vencimiento');
        $this->poliza([$a], cambios: ['archivo' => UploadedFile::fake()->createWithContent('a.pdf', 'hola')])->assertUnprocessable()->assertJsonPath('error.campo', 'archivo');
        $this->poliza([$a], cambios: ['categoria' => 'A-IIb'])->assertUnprocessable()->assertJsonPath('error.campo', 'categoria');
        $this->assertCount(1, Storage::disk()->allFiles(), 'No quedan archivos de los intentos fallidos.');
        $this->pedir('GET', '/conductores/resumen')->assertJsonPath('data.con_sctr', 1);
        $this->como($otro);
        $this->pedir('GET', '/conductores/activos')->assertJsonCount(1, 'data')->assertJsonPath('data.0.sctr', null);
    }

    #[Test]
    public function la_auditoria_cuenta_cambios_y_consultas(): void
    {
        $id = $this->como($this->admin)->conductor();
        $this->travel(1)->seconds();
        $this->pedir('PUT', "/conductores/{$id}", $this->datos(['telefono' => '999 111 222']))->assertOk();
        $this->travel(1)->seconds();
        $this->pedir('GET', "/conductores/{$id}")->assertOk();
        $this->pedir('GET', "/conductores/{$id}")->assertOk(); // Recargar no se repite.
        $this->travel(1)->seconds();
        $d = $this->subir($id, 'LICENCIA', '2028-01-10')->assertCreated()->json('data.id');
        $this->travel(1)->seconds();
        $this->pedir('GET', "/documentos/{$d}/enlace")->assertOk();
        $filas = $this->pedir('GET', '/auditoria?grupo=CONDUCTORES&buscar=luis paredes&orden=fecha&direccion=asc')->assertOk()->json('data');
        $this->assertSame(['Creó', 'Modificó', 'Consultó'], array_column($filas, 'accion'));
        $this->assertSame(['Luis Paredes Soto'], array_values(array_unique(array_column($filas, 'sobre'))));
        $this->assertSame('Teléfono: 999 111 222', $filas[1]['despues']);
        $docs = $this->pedir('GET', '/auditoria?grupo=DOCUMENTOS&buscar=paredes&orden=fecha&direccion=asc')->json('data');
        $this->assertSame([['Subió', 'Licencia de conducir de Luis Paredes Soto'], ['Abrió', 'Licencia de conducir de Luis Paredes Soto']], array_map(fn ($f) => [$f['accion'], $f['sobre']], $docs));
        $this->assertStringContainsString('Categoría: A-IIIc', $docs[0]['despues']);
        $this->travel(16)->minutes();
        $this->como($this->admin);
        $this->pedir('GET', "/conductores/{$id}")->assertOk();
        $this->assertCount(2, array_keys($this->auditoria(), 'CONSULTO', true));
        $this->assertSame(1, $this->contexto()->durante($this->tenant, fn () => Conductor::count()));
    }
}
